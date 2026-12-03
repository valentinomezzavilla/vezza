<?php
declare(strict_types=1);

/*
 * Acceso automático del sistema de un cliente al portal (spec 2026-12-03-acceso-desde-el-sistema-design). El servidor del sistema
 * pide un link con su token (POST /api/sistema-acceso) y manda al navegador a /clientes/entrar, que lo gasta y abre la sesión del
 * portal del cliente dueño del sistema, sin pedirle una contraseña propia. Cada link sirve una sola vez y vence a los 10 minutos.
 * Del token se guarda solo el hash.
 */

const ACCESO_SISTEMA_MINUTOS = 10;
/** Pedidos de links que puede hacer un sistema por minuto. */
const ACCESO_SISTEMA_MAX_POR_MINUTO = 10;
/** Cuánto se guardan los accesos como rastro. */
const ACCESO_SISTEMA_DIAS_RASTRO = 30;

/** El acceso del cliente al portal se puede cortar a mano (Desactivar acceso en su ficha): ahí el sistema tampoco lo deja entrar. */
function acceso_sistema_desactivado(int $clienteId): bool
{
    return (int)q_val('SELECT COUNT(*) FROM usuarios_cliente WHERE cliente_id = ? AND activo = 0', [$clienteId]) > 0;
}

/**
 * A dónde manda el sistema al navegador del cliente: un link de un solo uso a /clientes/entrar. El cliente no necesita cuenta del
 * portal: ya se identificó en su sistema. Si su acceso está desactivado, el portal común (ve el login) y no se crea nada.
 */
function acceso_sistema_pedir(array $sistema): string
{
    if (acceso_sistema_desactivado((int)$sistema['cliente_id'])) {
        return portal_url('/clientes');
    }
    $pedidos = (int)q_val(
        'SELECT COUNT(*) FROM accesos_sistema WHERE sistema_id = ? AND creado_en > (NOW() - INTERVAL 1 MINUTE)',
        [(int)$sistema['id']]
    );
    if ($pedidos >= ACCESO_SISTEMA_MAX_POR_MINUTO) {
        throw new HttpError(429, 'Demasiados pedidos, probá en un minuto');
    }
    db()->exec('DELETE FROM accesos_sistema WHERE creado_en < (NOW() - INTERVAL ' . ACCESO_SISTEMA_DIAS_RASTRO . ' DAY)');
    $token = bin2hex(random_bytes(32));
    db()->prepare('INSERT INTO accesos_sistema (sistema_id, token_hash, expira_en) VALUES (?, ?, NOW() + INTERVAL ' . ACCESO_SISTEMA_MINUTOS . ' MINUTE)')
        ->execute([(int)$sistema['id'], hash('sha256', $token)]);
    return portal_url('/clientes/entrar?t=' . $token);
}

/**
 * Gasta el link y devuelve el sistema que lo pidió (`sistema_id` y `token_hash`, lo que hace falta para abrir la sesión), o null si
 * el link no sirve (mal formado, inventado, vencido o ya usado) o si el acceso del cliente se desactivó mientras tanto. Quien
 * llama abre la sesión con cliente_sesion_abrir_desde_sistema().
 */
function acceso_sistema_consumir(string $token, string $ip): ?array
{
    if (!preg_match('/^[0-9a-f]{64}$/', $token)) {
        return null;
    }
    $hash = hash('sha256', $token);
    // El UPDATE condicionado hace atómico el "un solo uso": dos pedidos a la vez no ganan los dos.
    $st = db()->prepare('UPDATE accesos_sistema SET usado_en = NOW(), ip_uso = ? WHERE token_hash = ? AND usado_en IS NULL AND expira_en > NOW()');
    $st->execute([mb_substr($ip, 0, 45), $hash]);
    if ($st->rowCount() !== 1) {
        return null;
    }
    $sistema = q_one(
        'SELECT s.id AS sistema_id, s.cliente_id, s.token_hash FROM accesos_sistema a JOIN sistemas s ON s.id = a.sistema_id
         WHERE a.token_hash = ? AND s.token_hash IS NOT NULL',
        [$hash]
    );
    return $sistema === null || acceso_sistema_desactivado((int)$sistema['cliente_id']) ? null : $sistema;
}
