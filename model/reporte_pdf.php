<?php
// Reportes en PDF (carta) con FPDF: encabezado, cifras clave, tablas, gráficas de barras y QR
require_once __DIR__ . '/../fpdf/fpdf/fpdf.php';

// FPDF trabaja en Windows-1252: convierte acentos y ñ desde UTF-8
function pdfTexto($texto) {
    $c = @iconv('UTF-8', 'windows-1252//TRANSLIT', (string)$texto);
    return $c === false ? (string)$texto : $c;
}

class ReportePDF extends FPDF
{
    public $tituloReporte = '';
    public $subtitulo = '';
    const VERDE = array(13, 81, 55);
    const AMARILLO = array(255, 212, 59);
    const TINTA = array(19, 36, 27);
    const TINTA2 = array(79, 97, 87);
    const LINEA = array(205, 215, 208);

    function Header()
    {
        $this->SetFillColor(...self::VERDE);
        $this->Rect(0, 0, $this->GetPageWidth(), 22, 'F');
        $this->SetFillColor(...self::AMARILLO);
        $this->Rect(12, 6, 15, 10, 'F');
        $this->SetTextColor(...self::TINTA);
        $this->SetFont('Helvetica', 'B', 11);
        $this->SetXY(12, 6);
        $this->Cell(15, 10, 'LC', 0, 0, 'C');
        $this->SetTextColor(255, 255, 255);
        $this->SetFont('Helvetica', 'B', 13);
        $this->SetXY(31, 5);
        $this->Cell(120, 7, pdfTexto(TIENDA_NOMBRE), 0, 2);
        $this->SetFont('Helvetica', '', 8.5);
        $this->Cell(120, 5, pdfTexto('RFC ' . TIENDA_RFC . ' · ' . TIENDA_DIRECCION . ', ' . TIENDA_CIUDAD), 0, 0);
        $this->SetXY($this->GetPageWidth() - 72, 5);
        $this->Cell(60, 7, pdfTexto($this->tituloReporte), 0, 2, 'R');
        $this->Cell(60, 5, pdfTexto($this->subtitulo), 0, 0, 'R');
        $this->SetTextColor(...self::TINTA);
        $this->SetY(30);
    }

    function Footer()
    {
        $this->SetY(-12);
        $this->SetFont('Helvetica', '', 8);
        $this->SetTextColor(...self::TINTA2);
        $this->Cell(0, 5, pdfTexto('Generado el ' . date('d/m/Y H:i') . ' · Página ' . $this->PageNo() . ' de {nb}'), 0, 0, 'C');
    }

    function anchoUtil() { return $this->GetPageWidth() - $this->lMargin - $this->rMargin; }

    function asegurarEspacio($alto)
    {
        if ($this->GetY() + $alto > $this->GetPageHeight() - 18) {
            $this->AddPage();
        }
    }

    function seccion($texto)
    {
        $this->asegurarEspacio(18);
        $this->Ln(3);
        $this->SetFont('Helvetica', 'B', 12.5);
        $this->SetTextColor(...self::VERDE);
        $this->Cell(0, 7, pdfTexto($texto), 0, 1);
        $this->SetDrawColor(...self::LINEA);
        $this->Line($this->lMargin, $this->GetY(), $this->lMargin + $this->anchoUtil(), $this->GetY());
        $this->Ln(2.5);
        $this->SetTextColor(...self::TINTA);
    }

    // $kpis: [[etiqueta, valor], ...]; el primero va resaltado en amarillo
    function cifras(array $kpis, $porFila = 4)
    {
        $gap = 3;
        $w = ($this->anchoUtil() - $gap * ($porFila - 1)) / $porFila;
        $h = 17;
        foreach (array_chunk($kpis, $porFila) as $fila) {
            $this->asegurarEspacio($h + 3);
            $y = $this->GetY();
            foreach ($fila as $i => $k) {
                $x = $this->lMargin + $i * ($w + $gap);
                $destacado = !empty($k[2]);   // tercer elemento = cifra principal
                $this->SetFillColor(...($destacado ? self::AMARILLO : array(243, 246, 244)));
                $this->Rect($x, $y, $w, $h, 'F');
                $this->SetXY($x + 3, $y + 2);
                $this->SetFont('Helvetica', '', 8);
                $this->SetTextColor(...self::TINTA2);
                $this->Cell($w - 6, 4.5, pdfTexto($k[0]), 0, 2);
                $this->SetFont('Helvetica', 'B', 13);
                $this->SetTextColor(...self::TINTA);
                $this->Cell($w - 6, 8, pdfTexto($k[1]), 0, 0);
            }
            $this->SetXY($this->lMargin, $y + $h + $gap);
        }
    }

    // $columnas: [[titulo, ancho_relativo, 'L'|'R'], ...]; $filas: arreglos de textos
    function tabla(array $columnas, array $filas, $vacio = 'Sin registros.')
    {
        $total = array_sum(array_map(function ($c) { return $c[1]; }, $columnas));
        $anchos = array_map(function ($c) use ($total) { return $this->anchoUtil() * $c[1] / $total; }, $columnas);
        $encabezado = function () use ($columnas, $anchos) {
            $this->SetFont('Helvetica', 'B', 8.5);
            $this->SetFillColor(243, 246, 244);
            $this->SetTextColor(...self::TINTA2);
            foreach ($columnas as $i => $c) {
                $this->Cell($anchos[$i], 6.5, pdfTexto($c[0]), 0, 0, $c[2] ?? 'L', true);
            }
            $this->Ln();
            $this->SetTextColor(...self::TINTA);
        };
        $this->asegurarEspacio(14);
        $encabezado();
        $this->SetFont('Helvetica', '', 8.5);
        if (!$filas) {
            $this->SetTextColor(...self::TINTA2);
            $this->Cell($this->anchoUtil(), 7, pdfTexto($vacio), 0, 1, 'C');
            $this->SetTextColor(...self::TINTA);
        }
        $this->SetDrawColor(227, 233, 229);
        foreach ($filas as $f) {
            if ($this->GetY() + 6 > $this->GetPageHeight() - 18) {
                $this->AddPage();
                $encabezado();
                $this->SetFont('Helvetica', '', 8.5);
            }
            foreach ($columnas as $i => $c) {
                $texto = pdfTexto($f[$i] ?? '');
                while ($this->GetStringWidth($texto) > $anchos[$i] - 2 && strlen($texto) > 3) {
                    $texto = substr($texto, 0, -4) . '...';
                }
                $this->Cell($anchos[$i], 6, $texto, 'B', 0, $c[2] ?? 'L');
            }
            $this->Ln();
        }
        $this->Ln(2);
    }

    // Barras horizontales: una serie, valores con su etiqueta al final de cada barra
    function barras($titulo, array $etiquetas, array $valores, $formato = 'dinero', $ancho = null)
    {
        $n = count($valores);
        $altoBarra = 5;
        $sep = 2;
        $alto = 9 + max(1, $n) * ($altoBarra + $sep);
        $this->asegurarEspacio($alto);
        $x0 = $this->GetX();
        $y = $this->GetY();
        $ancho = $ancho ?: $this->anchoUtil();
        $this->SetFont('Helvetica', 'B', 9.5);
        $this->Cell($ancho, 6, pdfTexto($titulo), 0, 1);
        $this->SetX($x0);
        $y += 8;
        if (!$n || max(array_map('floatval', $valores)) <= 0) {
            $this->SetFont('Helvetica', '', 8.5);
            $this->SetTextColor(...self::TINTA2);
            $this->Cell($ancho, 6, pdfTexto('Sin datos.'), 0, 1);
            $this->SetTextColor(...self::TINTA);
            return;
        }
        $maximo = max(array_map('floatval', $valores));
        $anchoEtq = $ancho * 0.32;
        $anchoVal = 24;
        $anchoMax = $ancho - $anchoEtq - $anchoVal - 2;
        $this->SetFont('Helvetica', '', 8);
        foreach ($valores as $i => $v) {
            $yy = $y + $i * ($altoBarra + $sep);
            $this->SetXY($x0, $yy);
            $etq = pdfTexto($etiquetas[$i]);
            while ($this->GetStringWidth($etq) > $anchoEtq - 2 && strlen($etq) > 3) $etq = substr($etq, 0, -4) . '...';
            $this->SetTextColor(...self::TINTA2);
            $this->Cell($anchoEtq, $altoBarra, $etq, 0, 0, 'R');
            $w = max(0.6, $anchoMax * (float)$v / $maximo);
            $this->SetFillColor(...self::VERDE);
            $this->Rect($x0 + $anchoEtq + 1, $yy + 0.5, $w, $altoBarra - 1, 'F');
            $this->SetXY($x0 + $anchoEtq + 2 + $w, $yy);
            $this->SetTextColor(...self::TINTA);
            $this->Cell($anchoVal, $altoBarra, $formato === 'dinero' ? dinero($v) : number_format((float)$v), 0, 0, 'L');
        }
        $this->SetXY($x0, $y + $n * ($altoBarra + $sep) + 3);
    }

    // Columnas verticales (serie de tiempo)
    function columnas($titulo, array $etiquetas, array $valores, $formato = 'dinero', $alto = 48)
    {
        $this->asegurarEspacio($alto + 20);
        $this->SetFont('Helvetica', 'B', 9.5);
        $this->Cell(0, 6, pdfTexto($titulo), 0, 1);
        $n = count($valores);
        $maximo = $n ? max(array_map('floatval', $valores)) : 0;
        if ($maximo <= 0) {
            $this->SetFont('Helvetica', '', 8.5);
            $this->SetTextColor(...self::TINTA2);
            $this->Cell(0, 6, pdfTexto('Sin datos.'), 0, 1);
            $this->SetTextColor(...self::TINTA);
            return;
        }
        $x0 = $this->lMargin + 16;
        $ancho = $this->anchoUtil() - 16;
        $y0 = $this->GetY() + 2;
        $base = $y0 + $alto;
        // rejilla y escala
        $this->SetDrawColor(227, 233, 229);
        $this->SetFont('Helvetica', '', 7);
        $this->SetTextColor(...self::TINTA2);
        for ($g = 0; $g <= 4; $g++) {
            $yy = $base - $alto * $g / 4;
            $this->Line($x0, $yy, $x0 + $ancho, $yy);
            $val = $maximo * $g / 4;
            $this->SetXY($this->lMargin, $yy - 2);
            $this->Cell(15, 4, $formato === 'dinero' ? '$' . number_format($val, 0) : number_format($val, 0), 0, 0, 'R');
        }
        $paso = $ancho / $n;
        $wBarra = max(0.8, min(9, $paso * 0.7));
        $cadaCuanto = max(1, (int)ceil($n / 10));
        $this->SetFillColor(...self::VERDE);
        foreach ($valores as $i => $v) {
            $h = $alto * (float)$v / $maximo;
            $x = $x0 + $i * $paso + ($paso - $wBarra) / 2;
            if ($h > 0) $this->Rect($x, $base - $h, $wBarra, $h, 'F');
            if ($i % $cadaCuanto === 0) {
                $this->SetXY($x0 + $i * $paso - 4, $base + 1);
                $this->Cell($paso + 8, 4, pdfTexto($etiquetas[$i]), 0, 0, 'C');
            }
        }
        $this->SetTextColor(...self::TINTA);
        $this->SetXY($this->lMargin, $base + 7);
    }

    function qr($texto, $x, $y, $lado)
    {
        $m = matrizQR($texto);
        $tam = $lado / count($m);
        $this->SetFillColor(255, 255, 255);
        $this->Rect($x - 1, $y - 1, $lado + 2, $lado + 2, 'F');
        $this->SetFillColor(0, 0, 0);
        foreach ($m as $fila => $linea) {
            for ($col = 0; $col < strlen($linea); $col++) {
                if ($linea[$col] === '1') {
                    $this->Rect($x + $col * $tam, $y + $fila * $tam, $tam, $tam, 'F');
                }
            }
        }
    }
}

function nuevoReporte($titulo, $subtitulo) {
    $pdf = new ReportePDF('P', 'mm', 'Letter');
    $pdf->tituloReporte = $titulo;
    $pdf->subtitulo = $subtitulo;
    $pdf->AliasNbPages();
    $pdf->SetMargins(12, 30, 12);
    $pdf->SetAutoPageBreak(true, 18);
    $pdf->SetTitle(pdfTexto($titulo . ' - ' . $subtitulo), false);
    $pdf->AddPage();
    return $pdf;
}
