<?php
declare(strict_types=1);

require __DIR__ . '/includes/bootstrap.php';
require_admin();

// Comprobante de pago: /admin/comprobante?n=0001-00000042 (con &formato=pdf, el PDF)
$n = is_string($_GET['n'] ?? null) ? $_GET['n'] : '';
try {
    $c = comprobante_pago_por_numero($n);
} catch (HttpError) {
    pagina_no_encontrada('Ese comprobante no existe.', '/admin/clientes', 'Volver a clientes', 'clientes');
}
if (($_GET['formato'] ?? null) === 'pdf') {
    comprobante_pago_pdf_enviar($c);
}
comprobante_pago_pagina($c, '/admin/clientes/' . $c['cliente_id'], 'Volver a la ficha', '/admin/comprobante?n=' . $c['numero'] . '&formato=pdf');
