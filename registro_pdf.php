<?php
// PDF de un registro (producto o cliente) con su información, QR, gráficas y tickets.
// ?tipo=producto|cliente&todos=1 genera el PDF de todos los registros de ese tipo.
require_once 'model/sesion.php';
requiereAdmin();
require_once 'model/conexion.php';
require_once 'model/estadisticas.php';
require_once 'model/reporte_pdf.php';

$tipo = $_GET['tipo'] ?? '';
if (!in_array($tipo, array('producto', 'cliente'), true)) {
    http_response_code(404);
    exit('Tipo de registro inválido.');
}

if (isset($_GET['todos'])) {
    $ids = $tipo === 'producto'
        ? $bd->query('SELECT id FROM productos ORDER BY categoria, nombre')->fetchAll(PDO::FETCH_COLUMN)
        : $bd->query("SELECT id FROM usuarios WHERE rol = 'cliente' ORDER BY nombre")->fetchAll(PDO::FETCH_COLUMN);
    $pdf = nuevoReporte($tipo === 'producto' ? 'Fichas de productos' : 'Fichas de clientes', count($ids) . ' registros');
} else {
    $ids = ctype_digit((string)($_GET['id'] ?? '')) ? array((int)$_GET['id']) : array();
    $pdf = null;
}

$hechos = 0;
foreach ($ids as $i => $id) {
    $r = $tipo === 'producto' ? obtenerProducto($bd, (int)$id) : obtenerCliente($bd, (int)$id);
    if (!$r) continue;
    if (!$pdf) {
        $pdf = nuevoReporte($tipo === 'producto' ? 'Ficha de producto' : 'Ficha de cliente', $r->nombre);
    } elseif ($hechos > 0) {
        $pdf->AddPage();
    }
    $hechos++;

    // Encabezado de la ficha con su QR (info básica en el celular; en "Buscar QR" abre la ficha)
    $y = $pdf->GetY();
    $lado = 34;
    $pdf->qr($tipo === 'producto' ? textoQRProducto($r) : textoQRFichaCliente($r), $pdf->GetPageWidth() - 12 - $lado, $y, $lado);
    $pdf->SetFont('Helvetica', '', 9);
    $pdf->SetTextColor(79, 97, 87);
    $pdf->Cell(150, 5, pdfTexto(($tipo === 'producto' ? 'Producto' : 'Cliente') . ' #' . $r->id), 0, 1);
    $pdf->SetFont('Helvetica', 'B', 18);
    $pdf->SetTextColor(13, 81, 55);
    $pdf->MultiCell(150, 8, pdfTexto($r->nombre), 0, 'L');
    $pdf->SetTextColor(19, 36, 27);
    $pdf->SetFont('Helvetica', '', 9.5);
    if ($tipo === 'producto') {
        $s = statsProducto($bd, $r);
        $info = array('Código de barras' => $r->codigo_barras, 'Categoría' => $r->categoria, 'Precio (IVA incl.)' => dinero($r->precio),
                      'Stock' => (string)$r->stock, 'Ofertas vigentes' => $s['ofertas'] ? implode(', ', array_map(function ($o) { return $o->nombre . ' (' . textoOferta($o) . ')'; }, $s['ofertas'])) : 'Ninguna');
    } else {
        $s = statsCliente($bd, $r);
        $info = array('Correo' => $r->correo ?: '-','Teléfono' => $r->telefono ?: '-', 'Cliente desde' => date('d/m/Y', strtotime($r->creado)),
                      'Última compra' => $s['kpi']->ultima ? date('d/m/Y H:i', strtotime($s['kpi']->ultima)) : '-');
    }
    foreach ($info as $etq => $valor) {
        $pdf->SetFont('Helvetica', 'B', 9);
        $pdf->Cell(36, 5.5, pdfTexto($etq . ':'), 0, 0);
        $pdf->SetFont('Helvetica', '', 9);
        $pdf->MultiCell(112, 5.5, pdfTexto($valor), 0, 'L');
    }
    $pdf->SetFont('Helvetica', '', 7);
    $pdf->SetTextColor(79, 97, 87);
    $pdf->SetXY($pdf->GetPageWidth() - 12 - $lado, $y + $lado + 1);
    $pdf->Cell($lado, 4, pdfTexto('Escanea para abrir la ficha'), 0, 0, 'C');
    $pdf->SetTextColor(19, 36, 27);
    $pdf->SetY(max($pdf->GetY() + 6, $y + $lado + 8));

    $k = $s['kpi'];
    if ($tipo === 'producto') {
        $pdf->cifras(array(array('Venta acumulada', dinero($k->venta), true), array('Unidades vendidas', (string)(int)$k->unidades),
                           array('Tickets', (string)(int)$k->tickets), array('Descuento dado', dinero($k->descuento))));
        $pdf->columnas('Unidades vendidas · últimos 30 días', array_map(function ($d) { return date('d/m', strtotime($d->dia)); }, $s['dias']),
                       array_map(function ($d) { return $d->unidades; }, $s['dias']), 'numero', 36);
        $pdf->barras('Venta por mes', array_map(function ($m) { return nombreMes($m->mes); }, $s['meses']), array_map(function ($m) { return $m->venta; }, $s['meses']));
        $pdf->tabla(array(array('Folio', 1.5), array('Fecha', 2), array('Cant.', 1, 'R'), array('Oferta', 4), array('Venta', 1.5, 'R')),
            array_map(function ($t) { return array(folio($t->id), date('d/m/y H:i', strtotime($t->fecha)), $t->cantidad, $t->oferta ?: '-', dinero($t->venta)); }, $s['tickets']),
            'Este producto aún no se ha vendido.');
    } else {
        $pdf->cifras(array(array('Total comprado', dinero($k->venta), true), array('Tickets', (string)(int)$k->tickets),
                           array('Ticket promedio', dinero($k->promedio)), array('Ahorro en ofertas', dinero($k->ahorro))));
        $pdf->barras('Compras por mes', array_map(function ($m) { return nombreMes($m->mes); }, $s['meses']), array_map(function ($m) { return $m->venta; }, $s['meses']));
        $pdf->barras('Compras por categoría', array_map(function ($c) { return $c->categoria; }, $s['categorias']), array_map(function ($c) { return $c->venta; }, $s['categorias']));
        $pdf->tabla(array(array('Producto favorito', 5), array('Unidades', 1.4, 'R'), array('Gastado', 1.6, 'R')),
            array_map(function ($p) { return array($p->nombre, $p->unidades, dinero($p->venta)); }, $s['productos']), 'Sin compras.');
        $pdf->tabla(array(array('Folio', 1.5), array('Fecha', 2.2), array('Art.', 1, 'R'), array('Ahorro', 1.5, 'R'), array('Total', 1.6, 'R')),
            array_map(function ($t) { return array(folio($t->id), date('d/m/y H:i', strtotime($t->fecha)), $t->articulos, dinero($t->descuento), dinero($t->total)); }, $s['tickets']),
            'El cliente aún no tiene compras.');
    }
}

if (!$pdf || !$hechos) {
    http_response_code(404);
    exit('No existe el registro solicitado.');
}
$pdf->Output(isset($_GET['descargar']) ? 'D' : 'I', ($tipo === 'producto' ? 'producto' : 'cliente') . (isset($_GET['todos']) ? 's_todos' : '_' . $ids[0]) . '.pdf');
