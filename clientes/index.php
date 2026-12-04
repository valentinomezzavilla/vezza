<?php
declare(strict_types=1);

require __DIR__ . '/../admin/includes/bootstrap.php';

$clienteId = require_cliente();
$cuenta = portal_cuenta($clienteId);

// Lo que vuelve de un pago o de un aviso (?aviso=...): solo textos fijos, nunca lo que venga en la URL.
$avisos = [
    'aprobado' => ['ok', 'Listo: Mercado Pago aprobó tu pago. En unos minutos se acredita y te llega el comprobante por mail.'],
    'pendiente' => ['warn', 'Tu pago quedó pendiente de acreditación (por ejemplo, si pagaste en efectivo). Cuando se acredite te llega el comprobante por mail.'],
    'rechazado' => ['danger', 'Mercado Pago no aprobó el pago. Podés probar de nuevo con otro medio.'],
    'transferencia' => ['ok', 'Recibí el aviso de tu transferencia. Cuando la confirme te llega el comprobante por mail.'],
    'debito' => ['ok', 'Listo: cuando Mercado Pago confirme el débito automático lo vas a ver acá.'],
    'no_mp' => ['danger', 'No pudimos iniciar el pago con Mercado Pago. Probá de nuevo en un rato o pagá por transferencia.'],
    'muchos' => ['warn', 'Iniciaste muchos pagos seguidos. Esperá un rato y probá de nuevo.'],
    'no_debito' => ['danger', 'No pudimos activar el débito automático. Probá de nuevo en un rato.'],
    'sin_mail_debito' => ['warn', 'Para activar el débito automático necesito un mail tuyo cargado. Escribime y lo cargo.'],
];
$aviso = $avisos[is_string($_GET['aviso'] ?? null) ? $_GET['aviso'] : ''] ?? null;
$iconoAviso = ['ok' => 'ok', 'warn' => 'reloj', 'danger' => 'alerta'];

portal_inicio('Mi cuenta');
portal_cabecera($cuenta['nombre'], 'cuenta', count(portal_comprobantes($clienteId)));
?>
<main id="main" class="p-main" tabindex="-1">
  <div class="p-intro">
    <p class="eyebrow">Mi cuenta</p>
    <h1>Hola, <?= e($cuenta['nombre']) ?></h1>
    <p>Acá ves tu suscripción, pagás y descargás tus comprobantes.</p>
  </div>
  <?php if ($aviso !== null): ?>
    <div class="aviso aviso-<?= e($aviso[0]) ?>" role="status"><?= portal_icono($iconoAviso[$aviso[0]] ?? 'ok', 20) ?><span><?= e($aviso[1]) ?></span></div>
  <?php endif; ?>
  <?php if ($cuenta['suscripciones']): ?>
    <?php foreach ($cuenta['suscripciones'] as $s): ?>
      <?= portal_suscripcion_html($s, portal_acciones_pago($s)) ?>
    <?php endforeach; ?>
  <?php else: ?>
    <section class="vacio"><?= portal_icono('calendario', 34) ?><h2>Todavía no tenés un plan contratado</h2><p>Cuando contrates uno, lo vas a ver acá y vas a poder pagarlo desde este portal.</p></section>
  <?php endif; ?>
  <?= portal_pagos_html($cuenta) ?>
</main>
<?php
portal_pie();
portal_fin();
