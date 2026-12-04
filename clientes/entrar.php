<?php
declare(strict_types=1);

require __DIR__ . '/../admin/includes/bootstrap.php';

// Destino del link que VEZZA le da al sistema de un cliente (POST /api/sistema-acceso): abre la sesión del portal y sigue a /clientes.
// Sigue con `Refresh` y no con un 303: la cookie del portal es SameSite=Strict y un redireccionamiento que empezó en el sistema
// puede considerarse ajeno y no llevarla. Con `Refresh`, el pedido a /clientes nace en esta misma página.
session_boot_cliente();
$token = is_string($_GET['t'] ?? null) ? $_GET['t'] : '';
$acceso = acceso_sistema_consumir($token, client_ip());
header('Referrer-Policy: no-referrer');
if ($acceso !== null) {
    cliente_sesion_abrir_desde_sistema($acceso);
    header('Refresh: 0; url=/clientes');
} else {
    http_response_code(410);
}

portal_inicio($acceso !== null ? 'Ingresando' : 'Acceso vencido', 'portal-auth');
?>
<main id="main" class="portal-auth-card card" tabindex="-1">
  <?php if ($acceso !== null): ?>
    <div class="auth-icono"><?= portal_icono('escudo', 26) ?></div>
    <h1>Entrando a tu portal…</h1>
    <p>Si no pasa nada, <a href="/clientes">continuá acá</a>.</p>
  <?php else: ?>
    <div class="auth-icono auth-icono-alerta"><?= portal_icono('alerta', 26) ?></div>
    <h1>Este acceso venció</h1>
    <p>El link ya se usó o pasaron más de <?= ACCESO_SISTEMA_MINUTOS ?> minutos. Volvé a tu sistema y tocá <strong>Pagar en el portal de VEZZA</strong> otra vez.</p>
    <a class="btn" href="/clientes/login">Tengo una cuenta del portal</a>
  <?php endif; ?>
</main>
<?php
portal_fin();
