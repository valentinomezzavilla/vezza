<?php
declare(strict_types=1);

/*
 * La cuenta del cliente tal como la ve en su portal (/clientes): sus suscripciones con el próximo vencimiento, lo pendiente de pago
 * y sus pagos con su comprobante. Todo filtrado por el cliente de la sesión: el $clienteId sale siempre de require_cliente(),
 * nunca del request. Solo lee.
 */

/** Las suscripciones del cliente con lo que el portal necesita para mostrarlas y ofrecer pagar. */
function portal_suscripciones(int $clienteId): array
{
    return array_map(function (array $s): array {
        $estado = $s['estado'] === 'cancelada' ? 'cancelada' : ((int)$s['pausada'] ? 'pausada' : 'activa');
        $e = suscripcion_estado_cobro($s['fecha_proximo_cobro']);
        return [
            'id' => (int)$s['id'],
            'plan' => $s['plan_nombre'],
            'descripcion' => $s['plan_descripcion'],
            'monto' => $s['monto'],
            'moneda' => $s['moneda'],
            'frecuencia' => $s['frecuencia'],
            'modalidad' => $s['modalidad'],
            'debito_activo' => $s['modalidad'] === 'debito' && $s['mp_preapproval_estado'] === 'autorizada',
            // El link de alta del débito pedido y todavía no autorizado: es del propio cliente, para que lo termine.
            'debito_pendiente_link' => $s['mp_preapproval_estado'] === 'pendiente' ? $s['mp_init_point'] : null,
            'estado' => $estado,
            'dia_vencimiento' => (int)$s['dia_vencimiento'],
            'proximo_vencimiento' => $s['fecha_proximo_cobro'],
            'cobro_estado' => $estado === 'activa' ? $e['estado'] : null,
            'cobro_dias' => $estado === 'activa' ? $e['dias'] : null,
            // La última transferencia que informó y todavía no se confirmó (o null).
            'transferencia_pendiente' => q_val("SELECT fecha FROM pagos_informados WHERE suscripcion_cliente_id = ? AND estado = 'pendiente' ORDER BY id DESC LIMIT 1", [(int)$s['id']]),
        ];
    }, q_all(
        "SELECT sc.*, p.nombre AS plan_nombre, p.descripcion AS plan_descripcion, p.frecuencia
         FROM suscripciones_cliente sc JOIN planes p ON p.id = sc.plan_id
         WHERE sc.cliente_id = ?
         ORDER BY sc.estado = 'cancelada', sc.fecha_proximo_cobro, sc.id",
        [$clienteId]
    ));
}

/** Una suscripción del cliente de la sesión, o 404 (también si es de otro cliente: no se distingue). */
function portal_suscripcion(int $clienteId, int $suscripcionId): array
{
    foreach (portal_suscripciones($clienteId) as $s) {
        if ($s['id'] === $suscripcionId) {
            return $s;
        }
    }
    throw new HttpError(404, 'No encontrado');
}

function portal_cuenta(int $clienteId): array
{
    $cliente = crud_find('clientes', $clienteId);
    $pagos = q_all(
        "SELECT c.fecha_pago AS fecha, c.concepto, c.monto, c.moneda, c.metodo_pago AS medio, cp.id AS comprobante_id
         FROM cobros c LEFT JOIN comprobantes_pago cp ON cp.cobro_id = c.id AND cp.anulado_en IS NULL
         WHERE c.cliente_id = ? AND c.estado = 'pagado'
         ORDER BY c.fecha_pago DESC, c.id DESC LIMIT 24",
        [$clienteId]
    );
    return [
        'nombre' => $cliente['nombre'],
        'suscripciones' => portal_suscripciones($clienteId),
        'pendientes' => q_all(
            "SELECT concepto, monto, moneda, fecha_vencimiento AS vencimiento FROM cobros
             WHERE cliente_id = ? AND estado = 'pendiente' AND suscripcion_cliente_id IS NULL ORDER BY fecha_vencimiento, id",
            [$clienteId]
        ),
        'pagos' => array_map(function (array $p): array {
            $p['comprobante'] = $p['comprobante_id'] === null ? null : comprobante_pago_numero((int)$p['comprobante_id']);
            unset($p['comprobante_id']);
            return $p;
        }, $pagos),
    ];
}

/**
 * Los comprobantes vigentes del cliente (los anulados no se muestran: los reemplaza uno nuevo), del más nuevo al más viejo y ya
 * con el formato del portal. Salen de la foto congelada de cada comprobante.
 */
function portal_comprobantes(int $clienteId): array
{
    $lista = [];
    foreach (comprobantes_pago_de_cliente($clienteId) as $c) {
        if ($c['anulado']) {
            continue;
        }
        $d = $c['datos'];
        $periodo = $d['periodo'] ?? null;
        $lista[] = [
            'numero' => $c['numero'],
            'fecha' => (string)$d['fecha'],
            'concepto' => (string)($d['concepto'] ?? 'Pago'),
            'periodo' => is_array($periodo) ? fecha_corta_ar($periodo['desde']) . ' al ' . fecha_corta_ar($periodo['hasta']) : '',
            'medio' => (string)($d['medio'] ?? ''),
            'monto' => comprobante_monto_texto((string)$d['monto'], (string)$d['moneda']),
        ];
    }
    return $lista;
}

// ---- vista ----

const PORTAL_ESTADO_COBRO = [
    'al_dia' => ['Al día', 'ok'],
    'por_vencer' => ['Por vencer', 'warn'],
    'vencido' => ['Vencido', 'danger'],
    'sin_fecha' => ['Sin fecha de vencimiento', ''],
];
const PORTAL_MESES_BREVES = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];

/** '2026-12-05' → '5 dic 2026'. */
function portal_fecha_breve(string $fecha): string
{
    [$anio, $mes, $dia] = array_map('intval', explode('-', substr($fecha, 0, 10)));
    return "$dia " . (PORTAL_MESES_BREVES[$mes - 1] ?? '') . " $anio";
}

/** Una etiqueta de estado (Al día, Por vencer, Pausada…). */
function portal_badge(string $texto, string $variante = ''): string
{
    return '<span class="chip' . ($variante !== '' ? ' chip-' . e($variante) : '') . '">' . e($texto) . '</span>';
}

function portal_dias_texto(?int $dias): string
{
    if ($dias === null) {
        return '';
    }
    if ($dias < 0) {
        return 'venció hace ' . -$dias . ($dias === -1 ? ' día' : ' días');
    }
    return $dias === 0 ? 'vence hoy' : 'faltan ' . $dias . ($dias === 1 ? ' día' : ' días');
}

function portal_dato(string $etiqueta, string $valor, string $icono = ''): string
{
    return '<div><dt>' . e($etiqueta) . '</dt><dd>' . ($icono !== '' ? portal_icono($icono, 16) : '') . e($valor) . '</dd></div>';
}

/**
 * Una suscripción como tarjeta del portal: arriba lo que el cliente viene a mirar (el plan, el monto y cuánto falta para el
 * vencimiento) y abajo el detalle con los botones de pago. $acciones es el HTML de esos botones (lo arma portal_acciones_pago) y ya
 * viene escapado.
 */
function portal_suscripcion_html(array $s, string $acciones = ''): string
{
    $estado = match ($s['estado']) {
        'cancelada' => portal_badge('Dada de baja'),
        'pausada' => portal_badge('Pausada'),
        default => portal_badge(...PORTAL_ESTADO_COBRO[$s['cobro_estado']] ?? PORTAL_ESTADO_COBRO['sin_fecha']),
    };
    $forma = $s['debito_activo'] ? 'Débito automático' : ($s['debito_pendiente_link'] !== null ? 'Débito automático (falta autorizarlo)' : 'Transferencia o Mercado Pago');
    $monto = comprobante_monto_texto((string)$s['monto'], (string)$s['moneda']);
    $activa = $s['estado'] === 'activa';

    $venc = '';
    if ($activa && $s['proximo_vencimiento'] !== null) {
        // Cuánto del período ya pasó: el mes (o el año) se "llena" hasta el vencimiento.
        $ciclo = $s['frecuencia'] === 'anual' ? 365 : 30;
        $avance = max(0, min(100, (int)round(100 * (1 - ($s['cobro_dias'] ?? 0) / $ciclo))));
        $venc = '<div class="sus-venc"><div class="sus-venc-txt"><span>Próximo vencimiento</span>'
            . '<b>' . e(fecha_corta_ar($s['proximo_vencimiento'])) . '</b><em>' . e(portal_dias_texto($s['cobro_dias'])) . '</em></div>'
            . '<progress class="sus-barra sus-barra-' . e((string)($s['cobro_estado'] ?? 'al_dia')) . '" max="100" value="' . $avance . '" '
            . 'aria-label="Tiempo transcurrido hasta el próximo vencimiento">' . $avance . '%</progress></div>';
    } elseif ($activa) {
        $venc = '<p class="sus-nota">Sin fecha de vencimiento cargada.</p>';
    } else {
        $venc = '<p class="sus-nota">' . ($s['estado'] === 'pausada' ? 'El cobro está pausado: no tenés nada para pagar por ahora.' : 'Esta suscripción está dada de baja.') . '</p>';
    }

    $datos = '';
    if ($activa) {
        $datos .= portal_dato('Vence', 'El ' . $s['dia_vencimiento'] . ' de cada mes', 'calendario');
    }
    $datos .= portal_dato('Forma de pago', $forma, $s['debito_activo'] || $s['debito_pendiente_link'] !== null ? 'repetir' : 'tarjeta');

    return '<article class="sus"><div class="sus-top">'
        . '<div class="sus-fila"><div><p class="eyebrow">Mi suscripción</p><h2>' . e((string)$s['plan']) . '</h2>'
        . ($s['descripcion'] ? '<p class="sus-desc">' . e((string)$s['descripcion']) . '</p>' : '') . '</div>' . $estado . '</div>'
        . '<p class="sus-monto"><strong>' . e($monto) . '</strong><span>' . ($s['frecuencia'] === 'anual' ? 'por año' : 'por mes') . '</span></p>'
        . $venc . '</div>'
        . '<div class="sus-body"><dl class="sus-datos">' . $datos . '</dl>'
        . ($acciones !== '' ? '<div class="acciones">' . $acciones . '</div>' : '') . '</div></article>';
}

/**
 * Los botones de pago de una suscripción en el portal (HTML ya escapado). Solo una suscripción activa y no pausada se puede
 * pagar. Cada medio suma su botón si está configurado.
 */
function portal_acciones_pago(array $s): string
{
    if ($s['estado'] !== 'activa') {
        return '';
    }
    if ($s['debito_activo']) {
        return '<p class="nota nota-ok">' . portal_icono('repetir', 18) . '<span>Se cobra solo, con débito automático.</span></p>';
    }
    $html = '';
    if ($s['debito_pendiente_link'] !== null) {
        $html .= '<a class="btn btn-primario" href="' . e($s['debito_pendiente_link']) . '">' . portal_icono('repetir', 18) . 'Terminar de autorizar el débito</a>';
    }
    $csrf = '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">'
        . '<input type="hidden" name="suscripcion_id" value="' . (int)$s['id'] . '">';
    if ($s['transferencia_pendiente'] !== null) {
        $html .= '<p class="nota nota-warn">' . portal_icono('reloj', 18) . '<span>Transferencia del ' . e(fecha_corta_ar((string)$s['transferencia_pendiente'])) . ' informada: la estoy revisando.</span></p>';
    }
    if (portal_pago_mp_motivo($s) === null) {
        $html .= '<form method="post" action="/clientes/pagar">' . $csrf
            . '<button class="btn btn-primario" type="submit">' . portal_icono('tarjeta', 18) . 'Pagar ' . e(comprobante_monto_texto((string)$s['monto'], (string)$s['moneda']))
            . ' con Mercado Pago</button></form>';
    }
    $otros = '';
    if (portal_transferencia_motivo($s) === null) {
        $otros .= '<a class="btn" href="/clientes/transferencia?s=' . (int)$s['id'] . '">' . portal_icono('banco', 18) . 'Pagar por transferencia</a>';
    }
    if (portal_debito_motivo($s) === null) {
        $otros .= '<form method="post" action="/clientes/debito">' . $csrf
            . '<button class="btn" type="submit">' . portal_icono('repetir', 18) . 'Activar débito automático</button></form>';
    }
    return $html . ($otros !== '' ? '<div class="acciones-otros">' . $otros . '</div>' : '');
}

/** Una fila de lista del portal: ícono, título con detalle y, a la derecha, el monto (y lo que se quiera debajo). */
function portal_fila(string $icono, string $tono, string $titulo, string $detalle, string $monto, string $extra = ''): string
{
    return '<li class="fila"><span class="fila-ico fila-ico-' . e($tono) . '">' . portal_icono($icono, 20) . '</span>'
        . '<div class="fila-txt"><p class="fila-titulo">' . e($titulo) . '</p><p class="fila-sub">' . $detalle . '</p></div>'
        . '<div class="fila-der"><span class="fila-monto">' . e($monto) . '</span>' . $extra . '</div></li>';
}

/** Lo pendiente (cobros sueltos) y los últimos pagos, como listas del portal. Todos los comprobantes están en su pestaña. */
function portal_pagos_html(array $cuenta): string
{
    $html = '';
    if ($cuenta['pendientes']) {
        $filas = '';
        foreach ($cuenta['pendientes'] as $p) {
            $filas .= portal_fila('reloj', 'warn', (string)($p['concepto'] ?: 'Pendiente'), 'Vence el ' . e(portal_fecha_breve((string)$p['vencimiento'])),
                comprobante_monto_texto((string)$p['monto'], (string)$p['moneda']));
        }
        $html .= '<section class="panel"><h2 class="panel-titulo">Pendiente de pago</h2><ul class="filas">' . $filas . '</ul></section>';
    }
    $filas = '';
    foreach (array_slice($cuenta['pagos'], 0, 3) as $p) {
        $pdf = $p['comprobante'] !== null
            ? '<a class="fila-pdf" href="/clientes/comprobante?n=' . e($p['comprobante']) . '&amp;formato=pdf" download>' . portal_icono('descargar', 15) . 'PDF<span class="solo-lector"> del comprobante N° ' . e($p['comprobante']) . '</span></a>'
            : '';
        $filas .= portal_fila('ok', 'ok', (string)($p['concepto'] ?: 'Pago'),
            e(portal_fecha_breve((string)$p['fecha']) . ($p['medio'] ? ' · ' . $p['medio'] : '')),
            comprobante_monto_texto((string)$p['monto'], (string)$p['moneda']), $pdf);
    }
    $html .= '<section class="panel"><div class="panel-cab"><h2 class="panel-titulo">Últimos pagos</h2>'
        . ($filas !== '' ? '<a class="enlace-flecha" href="/clientes/comprobantes">Ver comprobantes' . portal_icono('flecha', 16) . '</a>' : '') . '</div>'
        . ($filas !== '' ? '<ul class="filas">' . $filas . '</ul>'
            : '<p class="vacio-txt">Todavía no hay pagos registrados. Cuando pagues, lo vas a ver acá con su comprobante.</p>')
        . '</section>';
    return $html;
}

/** La pestaña Comprobantes: cada pago con su PDF, agrupados por año. */
function portal_comprobantes_html(array $lista): string
{
    if ($lista === []) {
        return '<section class="vacio">' . portal_icono('vacio', 34) . '<h2>Todavía no tenés comprobantes</h2>'
            . '<p>Cada vez que pagues, el comprobante en PDF aparece acá y también te llega por mail.</p>'
            . '<a class="btn btn-primario" href="/clientes">Ir a mi cuenta</a></section>';
    }
    $html = '';
    $anio = null;
    foreach ($lista as $c) {
        $y = substr($c['fecha'], 0, 4);
        if ($y !== $anio) {
            $html .= ($anio !== null ? '</ul></section>' : '') . '<section class="grupo"><h2 class="grupo-anio">' . e($y) . '</h2><ul class="comprobantes">';
            $anio = $y;
        }
        $n = e($c['numero']);
        $html .= '<li class="cprob"><span class="cprob-ico">' . portal_icono('archivo', 22) . '</span>'
            . '<div class="cprob-info"><h3>' . e($c['concepto']) . '</h3>'
            . '<p>' . e(portal_fecha_breve($c['fecha']) . ($c['medio'] !== '' ? ' · ' . $c['medio'] : '')) . '</p>'
            . ($c['periodo'] !== '' ? '<p>Período: ' . e($c['periodo']) . '</p>' : '')
            . '<p class="cprob-num">N° ' . $n . '</p></div>'
            . '<div class="cprob-monto">' . e($c['monto']) . '</div>'
            . '<div class="cprob-acc">'
            . '<a class="btn btn-primario btn-chico" href="/clientes/comprobante?n=' . $n . '&amp;formato=pdf" download>' . portal_icono('descargar', 16) . 'Descargar PDF<span class="solo-lector"> del comprobante N° ' . $n . '</span></a>'
            . '<a class="btn btn-chico" href="/clientes/comprobante?n=' . $n . '">' . portal_icono('ver', 16) . 'Ver<span class="solo-lector"> comprobante N° ' . $n . '</span></a>'
            . '</div></li>';
    }
    return $html . '</ul></section>';
}
