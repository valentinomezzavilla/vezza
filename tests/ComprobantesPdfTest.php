<?php
declare(strict_types=1);

final class ComprobantesPdfTest extends DbTestCase
{
    private function comprobante(array $cambios = [], array $datos = []): array
    {
        return array_replace_recursive([
            'id' => 42, 'numero' => '0001-00000042', 'cliente_id' => 1, 'cobro_id' => 9, 'emitido_en' => '2026-12-05 10:15:00',
            'destino' => null, 'enviado_en' => null, 'error' => null, 'anulado' => false, 'anulado_en' => null, 'motivo_anulacion' => null,
            'actualizado_en' => '2026-12-05 10:15:00',
            'datos' => array_replace([
                'numero' => '0001-00000042', 'fecha' => '2026-12-05',
                'emisor' => ['nombre' => 'VEZZA', 'cuit' => null, 'contacto' => 'info@vezzadev.com · vezzadev.com'],
                'cliente' => ['nombre' => 'Pescadería Valle Viejo'], 'concepto' => 'Mantenimiento mensual',
                'periodo' => ['desde' => '2026-12-05', 'hasta' => '2027-01-04'], 'medio' => 'Mercado Pago · tarjeta de crédito',
                'monto' => '45000.00', 'moneda' => 'ARS', 'cobro_id' => 9, 'leyenda' => COMPROBANTE_LEYENDA,
            ], $datos),
        ], $cambios);
    }

    public function test_es_un_pdf_bien_formado_con_su_tabla_de_referencias(): void
    {
        $pdf = comprobante_pago_pdf($this->comprobante());
        $this->assertStringStartsWith('%PDF-1.4', $pdf);
        $this->assertStringEndsWith("%%EOF\n", $pdf);

        // startxref apunta a la tabla y cada entrada de la tabla apunta al comienzo de su objeto.
        $this->assertSame(1, preg_match('/startxref\n(\d+)\n%%EOF/', $pdf, $m));
        $this->assertSame('xref', substr($pdf, (int)$m[1], 4));
        preg_match_all('/^(\d{10}) 00000 n $/m', $pdf, $entradas);
        $this->assertCount(7, $entradas[1]);
        foreach ($entradas[1] as $i => $posicion) {
            $this->assertStringStartsWith(($i + 1) . ' 0 obj', substr($pdf, (int)$posicion, 12), 'Objeto ' . ($i + 1));
        }
        // El largo declarado del contenido es el real.
        $this->assertSame(1, preg_match('/<< \/Length (\d+) >>\nstream\n/', $pdf, $l, PREG_OFFSET_CAPTURE));
        $inicio = $l[0][1] + strlen($l[0][0]);
        $this->assertSame('endstream', substr($pdf, $inicio + (int)$l[1][0], 9));
    }

    public function test_el_texto_sale_en_winansi_con_los_acentos(): void
    {
        $pdf = comprobante_pago_pdf($this->comprobante());
        $this->assertStringContainsString("(Pescader\xEDa Valle Viejo)", $pdf);
        $this->assertStringContainsString("(N\xB0 0001-00000042)", $pdf);
        $this->assertStringContainsString("(Per\xEDodo cubierto)", $pdf);
        $this->assertStringContainsString('($45.000)', $pdf);
        $this->assertStringContainsString('(5 de diciembre de 2026)', $pdf);
        $this->assertStringContainsString('(5/12/2026 al 4/1/2027)', $pdf);
        $this->assertStringContainsString('/Encoding /WinAnsiEncoding', $pdf);
    }

    public function test_dice_que_no_es_una_factura(): void
    {
        $pdf = comprobante_pago_pdf($this->comprobante());
        $this->assertStringContainsString("(COMPROBANTE NO V\xC1LIDO COMO FACTURA)", $pdf);
        $this->assertStringContainsString('(No es una factura ni tiene validez fiscal.)', $pdf);
    }

    public function test_el_mismo_comprobante_da_siempre_el_mismo_archivo(): void
    {
        $this->assertSame(comprobante_pago_pdf($this->comprobante()), comprobante_pago_pdf($this->comprobante()));
        $this->assertStringContainsString('/CreationDate (D:20261205101500)', comprobante_pago_pdf($this->comprobante()));
    }

    public function test_escapa_parentesis_y_barras_del_concepto(): void
    {
        $pdf = comprobante_pago_pdf($this->comprobante([], ['concepto' => 'Plan (anual) \\ especial']));
        $this->assertStringContainsString('(Plan \\(anual\\) \\\\ especial)', $pdf);
    }

    public function test_un_caracter_que_no_existe_en_winansi_sale_como_signo_de_pregunta(): void
    {
        $pdf = comprobante_pago_pdf($this->comprobante([], ['concepto' => 'Pago 日本']));
        $this->assertStringContainsString('(Pago ??)', $pdf);
    }

    public function test_un_concepto_largo_se_parte_en_renglones(): void
    {
        $largo = str_repeat('Mantenimiento mensual del sistema de gestión ', 6);
        $pdf = comprobante_pago_pdf($this->comprobante([], ['concepto' => trim($largo)]));
        $this->assertStringNotContainsString(trim($largo), $pdf, 'No entra en un solo renglón');
        $this->assertStringContainsString('(Mantenimiento mensual del sistema', $pdf);
        // Ningún renglón se pasa del margen: el escritor los mide con las métricas de Helvetica.
        $p = new Pdf();
        foreach ($p->renglones(trim($largo), 11.5, 360, true) as $r) {
            $this->assertLessThanOrEqual(360, $p->anchoTexto($r, 11.5, true), $r);
        }
    }

    public function test_un_pago_vigente_y_uno_anulado_no_se_confunden(): void
    {
        $vigente = comprobante_pago_pdf($this->comprobante());
        $this->assertStringContainsString('(PAGO RECIBIDO)', $vigente);
        $this->assertStringNotContainsString('ANULADO', $vigente);

        $anulado = comprobante_pago_pdf($this->comprobante(['anulado' => true, 'anulado_en' => '2026-12-09 09:00:00', 'motivo_anulacion' => 'Se corrigió el pago']));
        $this->assertStringContainsString('(PAGO ANULADO)', $anulado);
        $this->assertStringContainsString('(ANULADO)', $anulado);
        $this->assertStringContainsString("(ANULADO el 9/12/2026 \xB7 Se corrigi\xF3 el pago)", $anulado);
        $this->assertStringNotContainsString('PAGO RECIBIDO', $anulado);
    }

    public function test_el_monto_en_otra_moneda_lleva_su_codigo(): void
    {
        $pdf = comprobante_pago_pdf($this->comprobante([], ['monto' => '1250.50', 'moneda' => 'USD']));
        $this->assertStringContainsString('(USD 1.250,50)', $pdf);
    }

    public function test_los_anchos_son_los_de_helvetica(): void
    {
        $p = new Pdf();
        $this->assertEqualsWithDelta(5.56, $p->anchoTexto('0', 10), 0.001);        // cifras: 556
        $this->assertEqualsWithDelta(2.78, $p->anchoTexto(' ', 10), 0.001);        // espacio: 278
        $this->assertEqualsWithDelta(2.78, $p->anchoTexto('í', 10), 0.001);        // í: 278 (no 222 como la i)
        $this->assertEqualsWithDelta(6.11, $p->anchoTexto('b', 10, true), 0.001);  // b en negrita: 611
        $this->assertEqualsWithDelta(11.12 + 2.0, $p->anchoTexto('ab', 10, false, 2.0), 0.001); // a + b + un espaciado entre las dos
    }

    public function test_el_comprobante_real_de_un_pago_se_convierte_a_pdf(): void
    {
        clock_set('2026-12-03');
        $cliente = clientes_create(['nombre' => 'Pescadería Valle Viejo', 'email' => 'pesca@sol.com'])['id'];
        $plan = planes_create(['nombre' => 'Mantenimiento', 'monto' => '45000', 'moneda' => 'ARS', 'frecuencia' => 'mensual']);
        $s = suscripciones_cliente_create(['cliente_id' => $cliente, 'plan_id' => $plan['id'], 'fecha_proximo_cobro' => '2026-12-05']);
        suscripcion_pago_manual($s['id'], []);

        $c = comprobantes_pago_de_cliente($cliente)[0];
        $pdf = comprobante_pago_pdf($c);
        $this->assertStringContainsString('(N' . "\xB0" . ' ' . $c['numero'] . ')', $pdf);
        $this->assertStringContainsString('($45.000)', $pdf);
        $this->assertStringContainsString("(Pescader\xEDa Valle Viejo)", $pdf);
    }
}
