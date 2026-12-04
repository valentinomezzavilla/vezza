<?php
declare(strict_types=1);

/*
 * Un escritor de PDF mínimo, sin dependencias: una página, texto en Helvetica (regular y negrita, sin incrustar: todos los lectores la
 * traen), rectángulos redondeados, líneas, círculos y texto girado. Alcanza para un comprobante; no es una librería general.
 * Las coordenadas son en puntos, con el origen arriba a la izquierda y el eje Y hacia abajo (como una pantalla).
 * El texto entra en UTF-8 y sale en WinAnsi (Windows-1252): lo que no existe ahí se escribe como '?'.
 */

/** Ancho de cada carácter (milésimas de punto por punto de cuerpo) de Helvetica, de los códigos 32 a 255 de WinAnsi. Salen de las AFM de Adobe. */
const PDF_ANCHOS = [
    'r' => [278,278,355,556,556,889,667,191,333,333,389,584,278,333,278,278,556,556,556,556,556,556,556,556,556,556,278,278,584,584,584,556,1015,667,667,722,722,667,611,778,722,278,500,667,556,833,722,778,667,778,722,667,611,722,667,944,667,667,611,278,278,278,469,556,333,556,556,500,556,556,278,556,556,222,222,500,222,833,556,556,556,556,333,500,278,556,500,722,500,500,500,334,260,334,584,556,556,556,222,556,333,1000,556,556,333,1000,667,333,1000,556,611,556,556,222,222,333,333,350,556,1000,333,1000,500,333,944,556,500,667,278,333,556,556,556,556,260,556,333,737,370,556,584,556,737,333,400,584,333,333,333,556,537,278,333,333,365,556,834,834,834,611,667,667,667,667,667,667,1000,722,667,667,667,667,278,278,278,278,722,722,778,778,778,778,778,584,778,722,722,722,722,667,667,611,556,556,556,556,556,556,889,500,556,556,556,556,278,278,278,278,556,556,556,556,556,556,556,584,611,556,556,556,556,500,556,500],
    'b' => [278,333,474,556,556,889,722,238,333,333,389,584,278,333,278,278,556,556,556,556,556,556,556,556,556,556,333,333,584,584,584,611,975,722,722,722,722,667,611,778,722,278,556,722,611,833,722,778,667,778,722,667,611,722,667,944,667,667,611,333,278,333,584,556,333,556,611,556,611,556,333,611,611,278,278,556,278,889,611,611,611,611,389,556,333,611,556,778,556,556,500,389,280,389,584,556,556,556,278,556,500,1000,556,556,333,1000,667,333,1000,556,611,556,556,278,278,500,500,350,556,1000,333,1000,556,333,944,556,500,667,278,333,556,556,556,556,280,556,333,737,370,556,584,556,737,333,400,584,333,333,333,611,556,278,333,333,365,556,834,834,834,611,722,722,722,722,722,722,1000,722,667,667,667,667,278,278,278,278,722,722,778,778,778,778,778,584,778,722,722,722,722,667,667,611,556,556,556,556,556,556,889,556,556,556,556,556,278,278,278,278,611,611,611,611,611,611,611,584,611,611,611,611,611,556,611,556],
];

final class Pdf
{
    private string $c = '';

    public function __construct(public readonly float $ancho = 595.28, public readonly float $alto = 841.89)
    {
    }

    /** '#3D2FE0' → '0.239 0.184 0.878'. */
    private static function rgb(string $hex): string
    {
        $h = ltrim($hex, '#');
        return implode(' ', array_map(fn(string $p): string => self::n(hexdec($p) / 255), str_split($h, 2)));
    }

    private static function n(float $v): string
    {
        return rtrim(rtrim(number_format($v, 3, '.', ''), '0'), '.') ?: '0';
    }

    private static function latin(string $s): string
    {
        return mb_convert_encoding($s, 'Windows-1252', 'UTF-8');
    }

    private function y(float $y): float
    {
        return $this->alto - $y;
    }

    public function anchoTexto(string $texto, float $cuerpo, bool $negrita = false, float $espaciado = 0.0): float
    {
        $suma = 0;
        $bytes = self::latin($texto);
        for ($i = 0, $n = strlen($bytes); $i < $n; $i++) {
            $suma += PDF_ANCHOS[$negrita ? 'b' : 'r'][max(0, ord($bytes[$i]) - 32)] ?? 556;
        }
        return $suma * $cuerpo / 1000 + $espaciado * max(0, $n - 1);
    }

    /** Parte un texto en renglones que no pasen de $maximo puntos de ancho. */
    public function renglones(string $texto, float $cuerpo, float $maximo, bool $negrita = false): array
    {
        $renglones = [];
        $actual = '';
        foreach (preg_split('/\s+/u', trim($texto), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $palabra) {
            $prueba = $actual === '' ? $palabra : $actual . ' ' . $palabra;
            if ($actual !== '' && $this->anchoTexto($prueba, $cuerpo, $negrita) > $maximo) {
                $renglones[] = $actual;
                $prueba = $palabra;
            }
            $actual = $prueba;
        }
        return $renglones === [] && $actual === '' ? [''] : [...$renglones, $actual];
    }

    /** Texto con la línea base en $y. $alinear: 'i' (x es el borde izquierdo), 'd' (x es el borde derecho) o 'c' (x es el centro). */
    public function texto(float $x, float $y, string $texto, float $cuerpo, string $color, bool $negrita = false, string $alinear = 'i', float $espaciado = 0.0): void
    {
        $ancho = $this->anchoTexto($texto, $cuerpo, $negrita, $espaciado);
        $x -= $alinear === 'd' ? $ancho : ($alinear === 'c' ? $ancho / 2 : 0);
        $escapado = strtr(self::latin($texto), ['\\' => '\\\\', '(' => '\\(', ')' => '\\)', "\r" => '', "\n" => ' ']);
        $this->c .= sprintf("BT /%s %s Tf %s Tc %s rg %s %s Td (%s) Tj ET\n", $negrita ? 'F2' : 'F1', self::n($cuerpo), self::n($espaciado),
            self::rgb($color), self::n($x), self::n($this->y($y)), $escapado);
    }

    /** Texto girado $grados (antihorario) alrededor de su centro (x, y). Para sellos en diagonal. */
    public function textoGirado(float $x, float $y, string $texto, float $cuerpo, string $color, float $grados, bool $negrita = true, float $espaciado = 0.0): void
    {
        $a = deg2rad($grados);
        $ancho = $this->anchoTexto($texto, $cuerpo, $negrita, $espaciado);
        $escapado = strtr(self::latin($texto), ['\\' => '\\\\', '(' => '\\(', ')' => '\\)']);
        $this->c .= sprintf("q %s %s %s %s %s %s cm BT /%s %s Tf %s Tc %s rg %s %s Td (%s) Tj ET Q\n",
            self::n(cos($a)), self::n(sin($a)), self::n(-sin($a)), self::n(cos($a)), self::n($x), self::n($this->y($y)),
            $negrita ? 'F2' : 'F1', self::n($cuerpo), self::n($espaciado), self::rgb($color), self::n(-$ancho / 2), self::n(-$cuerpo * 0.35), $escapado);
    }

    /** Rectángulo con esquinas redondeadas ($radio) y relleno y/o borde. */
    public function rect(float $x, float $y, float $ancho, float $alto, ?string $relleno, ?string $borde = null, float $radio = 0.0, float $grosor = 0.75): void
    {
        $this->figura($this->camino($x, $y, $ancho, $alto, min($radio, $ancho / 2, $alto / 2)), $relleno, $borde, $grosor);
    }

    public function circulo(float $cx, float $cy, float $r, ?string $relleno, ?string $borde = null, float $grosor = 0.75): void
    {
        $this->figura($this->camino($cx - $r, $cy - $r, 2 * $r, 2 * $r, $r), $relleno, $borde, $grosor);
    }

    private function figura(string $camino, ?string $relleno, ?string $borde, float $grosor): void
    {
        $op = $relleno !== null && $borde !== null ? 'B' : ($relleno !== null ? 'f' : 'S');
        $this->c .= "q\n" . ($relleno !== null ? self::rgb($relleno) . " rg\n" : '')
            . ($borde !== null ? self::rgb($borde) . ' RG ' . self::n($grosor) . " w\n" : '') . $camino . $op . "\nQ\n";
    }

    public function linea(float $x1, float $y1, float $x2, float $y2, string $color, float $grosor = 0.5): void
    {
        $this->c .= sprintf("%s RG %s w %s %s m %s %s l S\n", self::rgb($color), self::n($grosor), self::n($x1), self::n($this->y($y1)), self::n($x2), self::n($this->y($y2)));
    }

    /** Una tilde (✓) hecha con líneas de puntas redondas, dentro de un cuadro de lado $lado con esquina (x, y). */
    public function tilde(float $x, float $y, float $lado, string $color, float $grosor = 2.0): void
    {
        $this->c .= sprintf("1 J 1 j %s RG %s w %s %s m %s %s l %s %s l S 0 J 0 j\n", self::rgb($color), self::n($grosor),
            self::n($x + $lado * 0.12), self::n($this->y($y + $lado * 0.55)), self::n($x + $lado * 0.40), self::n($this->y($y + $lado * 0.82)),
            self::n($x + $lado * 0.88), self::n($this->y($y + $lado * 0.22)));
    }

    private function camino(float $x, float $y, float $w, float $h, float $r): string
    {
        $y0 = $this->y($y + $h);
        if ($r <= 0) {
            return sprintf("%s %s %s %s re\n", self::n($x), self::n($y0), self::n($w), self::n($h));
        }
        $k = $r * 0.5523;
        [$x1, $y1] = [$x + $w, $y0 + $h];
        $p = fn(float ...$v): string => implode(' ', array_map(self::n(...), $v));
        return $p($x + $r, $y0) . " m\n" . $p($x1 - $r, $y0) . " l\n"
            . $p($x1 - $r + $k, $y0, $x1, $y0 + $r - $k, $x1, $y0 + $r) . " c\n" . $p($x1, $y1 - $r) . " l\n"
            . $p($x1, $y1 - $r + $k, $x1 - $r + $k, $y1, $x1 - $r, $y1) . " c\n" . $p($x + $r, $y1) . " l\n"
            . $p($x + $r - $k, $y1, $x, $y1 - $r + $k, $x, $y1 - $r) . " c\n" . $p($x, $y0 + $r) . " l\n"
            . $p($x, $y0 + $r - $k, $x + $r - $k, $y0, $x + $r, $y0) . " c\nh\n";
    }

    /** El documento terminado. $meta: title, author, creator, fecha (Y-m-d H:i:s: queda fija para que el mismo comprobante dé siempre el mismo archivo). */
    public function salida(array $meta = []): string
    {
        $info = '';
        foreach (['title' => 'Title', 'author' => 'Author', 'creator' => 'Creator'] as $k => $clave) {
            if (!empty($meta[$k])) {
                $info .= "/$clave " . self::cadena((string)$meta[$k]) . ' ';
            }
        }
        if (!empty($meta['fecha'])) {
            $info .= '/CreationDate (D:' . preg_replace('/\D/', '', (string)$meta['fecha']) . ') ';
        }
        $objetos = [
            1 => '<< /Type /Catalog /Pages 2 0 R >>',
            2 => '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            3 => sprintf('<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %s %s] /Resources << /Font << /F1 5 0 R /F2 6 0 R >> >> /Contents 4 0 R >>', self::n($this->ancho), self::n($this->alto)),
            4 => '<< /Length ' . strlen($this->c) . " >>\nstream\n" . $this->c . 'endstream',
            5 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
            6 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>',
            7 => '<< ' . $info . '>>',
        ];
        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $posiciones = [];
        foreach ($objetos as $n => $cuerpo) {
            $posiciones[$n] = strlen($pdf);
            $pdf .= "$n 0 obj\n$cuerpo\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= "xref\n0 " . (count($objetos) + 1) . "\n0000000000 65535 f \n";
        foreach ($posiciones as $p) {
            $pdf .= sprintf("%010d 00000 n \n", $p);
        }
        return $pdf . 'trailer << /Size ' . (count($objetos) + 1) . ' /Root 1 0 R /Info 7 0 R >>' . "\nstartxref\n$xref\n%%EOF\n";
    }

    /** Un texto como cadena de documento: UTF-16BE con marca, que cualquier lector entiende (las propiedades no se limitan a WinAnsi). */
    private static function cadena(string $s): string
    {
        return '<FEFF' . strtoupper(bin2hex(mb_convert_encoding($s, 'UTF-16BE', 'UTF-8'))) . '>';
    }
}
