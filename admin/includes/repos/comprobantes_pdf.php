<?php
declare(strict_types=1);

/*
 * El comprobante de pago como PDF (A4, una página). Sale siempre de la foto que se congeló al emitirlo (`datos`), así que el mismo
 * comprobante da siempre el mismo archivo y no hay nada que guardar en disco: se arma al pedirlo. Lo bajan el portal del cliente
 * (pestaña Comprobantes) y el admin. No es una factura: lo dice en el cuerpo y al pie.
 */

const PDF_COLOR = [
    'tinta' => '#15131C', 'suave' => '#5E5A6B', 'linea' => '#E1DDD2', 'papel' => '#F5F3EE',
    'acento' => '#3D2FE0', 'acento_suave' => '#E9E6FC', 'ok' => '#1F7A4D', 'ok_suave' => '#E3F3EA',
    'peligro' => '#B42318', 'peligro_suave' => '#FBE4E1', 'sello' => '#EFC9C5',
];
const PDF_MESES = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];

/** '2026-12-05' → '5 de diciembre de 2026'. */
function fecha_larga_ar(string $fecha): string
{
    [$anio, $mes, $dia] = array_map('intval', explode('-', substr($fecha, 0, 10)));
    return "$dia de " . (PDF_MESES[$mes - 1] ?? '') . " de $anio";
}

/** El comprobante (como lo devuelve comprobante_pago_get) en bytes de PDF. */
function comprobante_pago_pdf(array $c): string
{
    $col = PDF_COLOR;
    $d = $c['datos'];
    $m = comprobante_pago_mail_datos($c);
    $emisor = $d['emisor'] ?? [];
    $nombreEmisor = (string)($emisor['nombre'] ?? 'VEZZA');
    $contacto = trim(implode(' · ', array_filter([!empty($emisor['cuit']) ? 'CUIT ' . $emisor['cuit'] : '', (string)($emisor['contacto'] ?? '')])));
    $pdf = new Pdf();
    $W = $pdf->ancho;
    $H = $pdf->alto;
    $izq = 52.0;
    $der = $W - 52.0;

    if ($c['anulado']) {
        $pdf->textoGirado($W / 2, $H * 0.56, 'ANULADO', 80, $col['sello'], 30, true, 6);
    }
    $pdf->rect(0, 0, $W, 8, $col['acento']);

    // Cabecera: la marca a la izquierda; qué documento es y su número a la derecha.
    $pdf->texto($izq, 86, mb_strtoupper($nombreEmisor), 24, $col['tinta'], true, 'i', 4);
    if ($contacto !== '') {
        $pdf->texto($izq, 104, $contacto, 9, $col['suave']);
    }
    $pdf->texto($der, 70, 'COMPROBANTE DE PAGO', 8, $col['suave'], true, 'd', 1.6);
    $pdf->texto($der, 92, 'N° ' . $c['numero'], 17, $col['tinta'], true, 'd');
    $pdf->texto($der, 108, 'Emitido el ' . $m['fecha'], 9, $col['suave'], false, 'd');
    $pdf->linea($izq, 128, $der, 128, $col['linea'], 0.75);

    $y = 150.0;
    if ($c['anulado']) {
        $pdf->rect($izq, $y, $der - $izq, 30, $col['peligro_suave'], null, 8);
        $pdf->texto($izq + 14, $y + 19, 'ANULADO el ' . fecha_corta_ar((string)$c['anulado_en'])
            . ($c['motivo_anulacion'] ? ' · ' . $c['motivo_anulacion'] : ''), 9.5, $col['peligro'], true);
        $y += 46;
    }

    // El monto, que es lo que el cliente viene a buscar.
    $alto = 128.0;
    $pdf->rect($izq, $y, $der - $izq, $alto, $col['papel'], null, 16);
    $pdf->circulo($izq + 36, $y + 33, 12.5, $c['anulado'] ? $col['peligro_suave'] : $col['ok_suave']);
    if (!$c['anulado']) {
        $pdf->tilde($izq + 36 - 7, $y + 33 - 7, 14, $col['ok'], 1.9);
    }
    $pdf->texto($izq + 58, $y + 37, $c['anulado'] ? 'PAGO ANULADO' : 'PAGO RECIBIDO', 8.5, $c['anulado'] ? $col['peligro'] : $col['ok'], true, 'i', 1.6);
    $pdf->texto($izq + 24, $y + 88, $m['monto'], 40, $col['tinta'], true, 'i', -0.6);
    $pdf->texto($izq + 24, $y + 111, fecha_larga_ar((string)$d['fecha']), 11, $col['suave']);
    $y += $alto + 36;

    // El detalle: una fila por dato, con su línea fina.
    $pdf->texto($izq, $y, 'DETALLE', 8, $col['suave'], true, 'i', 1.6);
    $y += 14;
    $filas = array_filter([
        'Cliente' => $m['nombre'],
        'Concepto' => $m['concepto'],
        'Período cubierto' => $m['periodo'],
        'Medio de pago' => $m['medio'],
        'Fecha de pago' => fecha_corta_ar((string)$d['fecha']),
    ], fn(string $v): bool => $v !== '');
    $xValor = $izq + 150;
    foreach ($filas as $etiqueta => $valor) {
        $renglones = $pdf->renglones($valor, 11.5, $der - $xValor, true);
        $pdf->linea($izq, $y, $der, $y, $col['linea'], 0.6);
        $pdf->texto($izq, $y + 22, $etiqueta, 10, $col['suave']);
        foreach ($renglones as $i => $r) {
            $pdf->texto($xValor, $y + 22 + $i * 15, $r, 11.5, $col['tinta'], true);
        }
        $y += 14 + 15 * count($renglones) + 12;
    }
    $pdf->linea($izq, $y, $der, $y, $col['tinta'], 1.2);
    $pdf->texto($izq, $y + 30, 'Total pagado', 12, $col['tinta'], true);
    $pdf->texto($der, $y + 31, $m['monto'], 19, $col['tinta'], true, 'd', -0.2);
    $y += 58;

    // Aclaración: lo que este papel es y lo que no.
    $pdf->rect($izq, $y, $der - $izq, 46, $col['acento_suave'], null, 10);
    $pdf->rect($izq, $y + 10, 3, 26, $col['acento'], null, 1.5);
    $pdf->texto($izq + 18, $y + 21, 'Este comprobante acredita el pago registrado en ' . $nombreEmisor . '.', 9.5, $col['tinta'], true);
    $pdf->texto($izq + 18, $y + 35, 'No es una factura ni tiene validez fiscal.', 9.5, $col['suave']);

    // Pie.
    $pdf->linea($izq, $H - 72, $der, $H - 72, $col['linea'], 0.75);
    $pdf->texto($izq, $H - 52, mb_strtoupper(COMPROBANTE_LEYENDA), 7.5, $col['tinta'], true, 'i', 1.2);
    $pdf->texto($izq, $H - 38, $nombreEmisor . ($contacto !== '' ? ' · ' . $contacto : ''), 8.5, $col['suave']);
    $pdf->texto($der, $H - 38, 'N° ' . $c['numero'], 8.5, $col['suave'], false, 'd');

    return $pdf->salida([
        'title' => 'Comprobante de pago N° ' . $c['numero'],
        'author' => $nombreEmisor,
        'creator' => 'VEZZA',
        'fecha' => (string)$c['emitido_en'],
    ]);
}

/** Responde el PDF del comprobante y corta. Sin el CSP del panel: el visor de PDF del navegador no lo necesita y puede trabarlo. */
function comprobante_pago_pdf_enviar(array $c): never
{
    $pdf = comprobante_pago_pdf($c);
    header_remove('Content-Security-Policy');
    header('Content-Type: application/pdf');
    header('Content-Length: ' . strlen($pdf));
    header('Content-Disposition: inline; filename="Comprobante-' . $c['numero'] . '.pdf"');
    header('X-Content-Type-Options: nosniff');
    echo $pdf;
    exit;
}
