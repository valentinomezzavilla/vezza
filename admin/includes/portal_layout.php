<?php
declare(strict_types=1);

const PORTAL_ASSET_V = '6';

/** Íconos del portal (trazo, 24×24; los de Lucide). Se piden por nombre con portal_icono(). */
const PORTAL_ICONOS = [
    'archivo' => '<path d="M14.5 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7.5L14.5 2z"/><path d="M14 2v6h6"/><path d="M16 13H8M16 17H8M10 9H8"/>',
    'descargar' => '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><path d="m7 10 5 5 5-5"/><path d="M12 15V3"/>',
    'ver' => '<path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>',
    'tarjeta' => '<rect width="20" height="14" x="2" y="5" rx="2"/><path d="M2 10h20"/>',
    'banco' => '<path d="M3 22h18M6 18v-7M10 18v-7M14 18v-7M18 18v-7M12 2l8 5H4z"/>',
    'repetir' => '<path d="m17 2 4 4-4 4"/><path d="M3 11v-1a4 4 0 0 1 4-4h14"/><path d="m7 22-4-4 4-4"/><path d="M21 13v1a4 4 0 0 1-4 4H3"/>',
    'ok' => '<circle cx="12" cy="12" r="10"/><path d="m9 12 2 2 4-4"/>',
    'alerta' => '<circle cx="12" cy="12" r="10"/><path d="M12 8v4M12 16h.01"/>',
    'reloj' => '<circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/>',
    'calendario' => '<rect width="18" height="18" x="3" y="4" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/>',
    'flecha' => '<path d="M5 12h14M12 5l7 7-7 7"/>',
    'volver' => '<path d="M19 12H5M12 19l-7-7 7-7"/>',
    'salir' => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="m16 17 5-5-5-5M21 12H9"/>',
    'escudo' => '<path d="M20 13c0 5-3.5 7.5-7.66 8.95a1 1 0 0 1-.67-.01C7.5 20.5 4 18 4 13V6a1 1 0 0 1 1-1c2 0 4.5-1.2 6.24-2.72a1.17 1.17 0 0 1 1.52 0C14.51 3.81 17 5 19 5a1 1 0 0 1 1 1z"/><path d="m9 12 2 2 4-4"/>',
    'vacio' => '<path d="M22 12h-6l-2 3h-4l-2-3H2"/><path d="M5.45 5.11 2 12v6a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-6l-3.45-6.89A2 2 0 0 0 16.76 4H7.24a2 2 0 0 0-1.79 1.11z"/>',
];

/** Un ícono del portal como SVG en línea, decorativo (el texto de al lado dice lo mismo). */
function portal_icono(string $nombre, int $px = 20): string
{
    return '<svg class="ico" width="' . $px . '" height="' . $px . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" '
        . 'stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . (PORTAL_ICONOS[$nombre] ?? '') . '</svg>';
}

/** Imprime el <head> y abre el <body>. La sesión del portal ya tiene que estar arrancada. */
function portal_inicio(string $titulo, string $claseBody = ''): void
{
    send_panel_headers();
    header('Content-Type: text/html; charset=utf-8');
    $v = PORTAL_ASSET_V;
    ?>
<!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex, nofollow">
<meta name="theme-color" content="#F5F3EE">
<meta name="color-scheme" content="light">
<meta name="csrf-token" content="<?= e(csrf_token()) ?>">
<title><?= e($titulo) ?> · VEZZA</title>
<link rel="icon" href="/assets/icons/favicon.svg" type="image/svg+xml">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Manrope:wght@400;500;600;700&family=Sora:wght@600;700&display=swap">
<link rel="stylesheet" href="/clientes/assets/portal.css?v=<?= $v ?>">
<script src="/clientes/assets/portal.js?v=<?= $v ?>" defer></script>
</head>
<body class="<?= e($claseBody) ?>">
<a class="skip" href="#main">Saltar al contenido</a>
    <?php
    if (str_contains($claseBody, 'portal-auth')) {
        echo '<a class="auth-marca" href="/clientes" aria-label="VEZZA, tu portal">VEZZA</a>' . "\n";
    }
}

/**
 * La cabecera de las pantallas del cliente: la marca, quién es, Salir y las pestañas (Mi cuenta y Comprobantes).
 * $activa: 'cuenta' o 'comprobantes'. $cantidad: cuántos comprobantes tiene, para mostrarlo en la pestaña.
 */
function portal_cabecera(string $nombre, string $activa, int $cantidad = 0): void
{
    $iniciales = '';
    foreach (array_slice(preg_split('/\s+/u', trim($nombre), -1, PREG_SPLIT_NO_EMPTY) ?: [], 0, 2) as $palabra) {
        $iniciales .= mb_strtoupper(mb_substr($palabra, 0, 1));
    }
    $tab = fn(string $clave, string $href, string $texto, string $extra = ''): string => '<a href="' . $href . '"' . ($activa === $clave ? ' aria-current="page"' : '') . '>' . $texto . $extra . '</a>';
    ?>
<header class="p-top">
  <div class="p-top-in">
    <a class="p-marca" href="/clientes" aria-label="VEZZA, mi portal">VEZZA<span>portal</span></a>
    <div class="p-user">
      <span class="p-avatar" aria-hidden="true"><?= e($iniciales !== '' ? $iniciales : '·') ?></span>
      <span class="p-nombre"><?= e($nombre) ?></span>
      <form method="post" action="/clientes/logout">
        <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
        <button class="p-salir" type="submit"><?= portal_icono('salir', 18) ?><span>Salir</span></button>
      </form>
    </div>
  </div>
  <nav class="p-tabs" aria-label="Secciones del portal">
    <?= $tab('cuenta', '/clientes', 'Mi cuenta') ?>
    <?= $tab('comprobantes', '/clientes/comprobantes', 'Comprobantes', $cantidad > 0 ? '<span class="p-tab-n">' . $cantidad . '</span>' : '') ?>
  </nav>
</header>
    <?php
}

function portal_fin(): void
{
    echo "</body>\n</html>\n";
}

/** El pie de las pantallas del cliente: a quién escribirle si algo no cierra. Sin contacto cargado, no muestra nada. */
function portal_pie(): void
{
    $contacto = trim((string)env('COMPROBANTE_EMISOR_CONTACTO', ''));
    if ($contacto !== '') {
        echo '<footer class="p-pie"><p>¿Alguna duda con un pago? Escribinos: ' . e($contacto) . '</p></footer>' . "\n";
    }
}

/**
 * Lleva el navegador a un sitio de afuera (Mercado Pago) desde un formulario del portal. Con una página de paso y `Refresh`, no con un
 * 303: el CSP del portal tiene form-action 'self', y Chrome lo aplica también a la redirección que sigue a un formulario, así que el
 * botón no hacía nada. El pedido a la página de paso es el del formulario; el salto que sigue ya es una navegación común.
 */
function portal_ir_a(string $url): never
{
    if (!str_starts_with($url, 'https://')) {
        throw new RuntimeException('Destino de pago que no es https');
    }
    header('Refresh: 0; url=' . $url);
    portal_inicio('Mercado Pago', 'portal-auth');
    ?>
<main id="main" class="portal-auth-card card" tabindex="-1">
  <div class="auth-icono"><?= portal_icono('escudo', 26) ?></div>
  <h1>Te llevamos a Mercado Pago…</h1>
  <p>Vas a pagar en el sitio seguro de Mercado Pago. Si no pasa nada, <a href="<?= e($url) ?>">continuá acá</a>.</p>
</main>
    <?php
    portal_fin();
    exit;
}

/**
 * Pantalla para elegir contraseña con un token (activar la cuenta o recuperarla).
 * Un token ausente, malformado o que no es texto se trata como inválido: muestra "link vencido", nunca un error.
 */
function portal_pagina_clave(string $tipo, string $titulo, string $intro, string $textoBoton): void
{
    session_boot_cliente();
    $crudo = $_POST['token'] ?? $_GET['token'] ?? '';
    $token = is_string($crudo) ? $crudo : '';
    $error = null;
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        try {
            csrf_check(is_string($_POST['csrf'] ?? null) ? $_POST['csrf'] : null);
            $clave = is_string($_POST['clave'] ?? null) ? $_POST['clave'] : '';
            $repetir = is_string($_POST['repetir'] ?? null) ? $_POST['repetir'] : '';
            if (cliente_token_valido($token, $tipo) && $clave !== $repetir) {
                throw new HttpError(422, 'Las contraseñas no coinciden.');
            }
            cliente_token_consumir($token, $tipo, $clave);
            header('Location: /clientes/login?aviso=' . ($tipo === 'invitacion' ? 'activada' : 'cambiada'), true, 303);
            exit;
        } catch (HttpError $e) {
            $error = $e->campos['clave'] ?? $e->getMessage();
            http_response_code($e->status);
        }
    }
    $valido = cliente_token_valido($token, $tipo);
    portal_inicio($titulo, 'portal-auth');
    ?>
<main id="main" class="portal-auth-card card" tabindex="-1">
  <h1><?= e($titulo) ?></h1>
  <?php if (!$valido): ?>
    <p>Este link venció o ya se usó. Pedinos uno nuevo y te lo mandamos.</p>
    <a class="btn" href="/clientes/login">Ir a ingresar</a>
  <?php else: ?>
    <p><?= e($intro) ?></p>
    <?php if ($error !== null): ?>
      <div class="form-error" role="alert"><?= e($error) ?></div>
    <?php endif; ?>
    <form method="post">
      <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
      <input type="hidden" name="token" value="<?= e($token) ?>">
      <div class="campo">
        <label for="clave">Contraseña nueva</label>
        <div class="fila-clave">
          <input id="clave" name="clave" type="password" autocomplete="new-password" minlength="<?= CLIENTE_CLAVE_MIN ?>" required autofocus>
          <button type="button" class="btn" data-ver-clave="clave" aria-controls="clave" aria-pressed="false">Mostrar</button>
        </div>
        <small class="item-sub">Al menos <?= CLIENTE_CLAVE_MIN ?> caracteres.</small>
      </div>
      <div class="campo">
        <label for="repetir">Repetila</label>
        <input id="repetir" name="repetir" type="password" autocomplete="new-password" minlength="<?= CLIENTE_CLAVE_MIN ?>" required>
      </div>
      <button class="btn btn-primario" type="submit"><?= e($textoBoton) ?></button>
    </form>
  <?php endif; ?>
</main>
    <?php
    portal_fin();
}
