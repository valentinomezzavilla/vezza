<?php
declare(strict_types=1);

require __DIR__ . '/../admin/includes/bootstrap.php';

// Pestaña "Comprobantes" del portal: cada pago del cliente con su comprobante en PDF (no válido como factura).
$clienteId = require_cliente();
$lista = portal_comprobantes($clienteId);

portal_inicio('Comprobantes');
portal_cabecera((string)crud_find('clientes', $clienteId)['nombre'], 'comprobantes', count($lista));
?>
<main id="main" class="p-main" tabindex="-1">
  <div class="p-intro">
    <p class="eyebrow">Comprobantes</p>
    <h1>Tus comprobantes de pago</h1>
    <p>Cada pago que registramos genera un comprobante en PDF. Los podés bajar cuando quieras. <strong>No son válidos como factura.</strong></p>
  </div>
  <?= portal_comprobantes_html($lista) ?>
</main>
<?php
portal_pie();
portal_fin();
