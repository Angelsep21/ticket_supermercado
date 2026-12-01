<?php
// Ticket en PDF con formato de impresora térmica de 80 mm (FPDF)
require_once 'model/acceso_ticket.php';
require_once 'fpdf/fpdf/fpdf.php';

// FPDF trabaja en Windows-1252: convierte acentos y ñ desde UTF-8
function t($texto) {
    $c = @iconv('UTF-8', 'windows-1252//TRANSLIT', (string)$texto);
    return $c === false ? (string)$texto : $c;
}

if (!$venta) {
    http_response_code(404);
    exit('No existe el ticket solicitado.');
}

class TicketPDF extends FPDF
{
    public $ancho = 72; // área imprimible de un rollo de 80 mm

    function fila($izq, $der, $alto = 4.5, $estilo = '', $tam = 8.5)
    {
        $this->SetFont('Courier', $estilo, $tam);
        $this->Cell($this->ancho * 0.62, $alto, t($izq), 0, 0, 'L');
        $this->Cell($this->ancho * 0.38, $alto, t($der), 0, 1, 'R');
    }

    function centrado($texto, $alto = 4.2, $estilo = '', $tam = 8.5)
    {
        $this->SetFont('Courier', $estilo, $tam);
        $this->MultiCell($this->ancho, $alto, t($texto), 0, 'C');
    }

    function separador()
    {
        $this->SetFont('Courier', '', 8.5);
        $this->Cell($this->ancho, 4, str_repeat('-', 42), 0, 1, 'C');
    }

    function dibujarQR($texto, $x, $y, $lado)
    {
        $m = matrizQR($texto);
        $tam = $lado / count($m);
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

// Alto de la página según el número de artículos (rollo continuo)
$conOferta = count(array_filter($venta->detalle, function ($d) { return $d->descuento > 0; }));
$alto = 175 + count($venta->detalle) * 9 + $conOferta * 4.5 + ($venta->descuento > 0 ? 14 : 0);
$pdf = new TicketPDF('P', 'mm', array(80, $alto));
$pdf->SetMargins(4, 6, 4);
$pdf->SetAutoPageBreak(false);
$pdf->SetTitle(t('Ticket ' . folio($venta->id)), false);
$pdf->AddPage();

$pdf->centrado(TIENDA_NOMBRE, 5, 'B', 11);
$pdf->centrado('RFC: ' . TIENDA_RFC);
$pdf->centrado(TIENDA_DIRECCION);
$pdf->centrado(TIENDA_CIUDAD);
$pdf->centrado(TIENDA_TELEFONO);
$pdf->separador();
$pdf->fila('Folio:', folio($venta->id));
$pdf->fila('Fecha:', date('d/m/Y H:i:s', strtotime($venta->fecha)));
$pdf->fila('Atendió:', nombreAtendio($venta));
if ($venta->id_cliente) {
    $pdf->fila('Cliente:', $venta->cliente_nombre);
}
$pdf->separador();
$pdf->fila('DESCRIPCIÓN', 'IMPORTE', 4.5, 'B');
foreach ($venta->detalle as $d) {
    $pdf->SetFont('Courier', '', 8.5);
    $pdf->MultiCell($pdf->ancho, 4, t($d->nombre), 0, 'L');
    $pdf->fila('  ' . $d->cantidad . ' x ' . dinero($d->precio), dinero($d->importe), 4.2);
    if ($d->descuento > 0) {
        $pdf->fila('  * ' . mb_strimwidth($d->oferta, 0, 26, '…'), '-' . dinero($d->descuento), 4.2, '', 7.5);
    }
}
$pdf->separador();
$pdf->fila('No. de artículos:', (string)$venta->articulos);
if ($venta->descuento > 0) {
    $pdf->fila('Importe:', dinero(importeBruto($venta)));
    $pdf->fila('Descuentos:', '-' . dinero($venta->descuento));
}
$pdf->fila('Subtotal:', dinero($venta->subtotal));
$pdf->fila('IVA 16%:', dinero($venta->iva));
$pdf->fila('TOTAL:', dinero($venta->total), 7, 'B', 12);
$pdf->separador();
$pdf->fila('Pago (' . $venta->metodo_pago . '):', dinero($venta->pago_con));
$pdf->fila('Cambio:', dinero($venta->cambio));
if ($venta->descuento > 0) {
    $pdf->Ln(1);
    $pdf->centrado('USTED AHORRÓ ' . dinero($venta->descuento), 5, 'B', 9.5);
}
$pdf->Ln(3);

$lado = 32;
$pdf->dibujarQR(textoQRTicket($venta), (80 - $lado) / 2, $pdf->GetY(), $lado);
$pdf->SetY($pdf->GetY() + $lado + 3);
$pdf->centrado('UUID: ' . $venta->uuid, 3.4, '', 6.5);
$pdf->centrado('Sello: ' . substr((string)$venta->sello, 0, 32) . '...', 3.4, '', 6.5);
$pdf->Ln(1);
$pdf->centrado('¡GRACIAS POR SU COMPRA!', 5, 'B', 9.5);
$pdf->centrado('Escanee el QR para ver los datos del ticket o validarlo en la tienda.', 3.6, '', 7.5);

$pdf->Output(isset($_GET['descargar']) ? 'D' : 'I', 'ticket_' . folio($venta->id) . '.pdf');
