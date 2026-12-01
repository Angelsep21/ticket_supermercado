<?php
// PDF del dashboard: cifras, gráficas y tablas del periodo.
// ?todo=1&completo=1 = reporte de toda la base de datos, con el listado de todos los productos, clientes y tickets.
require_once 'model/sesion.php';
requiereAdmin();
require_once 'model/conexion.php';
require_once 'model/estadisticas.php';
require_once 'model/reporte_pdf.php';

list($desde, $hasta, $etiquetaPeriodo) = periodoDesdeURL();
$completo = isset($_GET['completo']);

$k = kpisGenerales($bd, $desde, $hasta);
$dias = ventasPorDia($bd, $desde, $hasta);
$categorias = ventasPorCategoria($bd, $desde, $hasta);
$top = topProductos($bd, $desde, $hasta);
$metodos = ventasPorMetodo($bd, $desde, $hasta);
$horas = ventasPorHora($bd, $desde, $hasta);
$atendio = ventasPorAtendio($bd, $desde, $hasta);
$clientes = topClientes($bd, $desde, $hasta);
$ofertas = usoOfertas($bd, $desde, $hasta);

$pdf = nuevoReporte($completo ? 'Reporte de la base de datos' : 'Dashboard de ventas', $etiquetaPeriodo);

$pdf->seccion('Estadísticos generales');
$pdf->cifras(array(
    array('Venta total', dinero($k->venta), true), array('Tickets', (string)(int)$k->tickets),
    array('Ticket promedio', dinero($k->promedio)), array('Artículos vendidos', (string)(int)$k->articulos),
    array('Ahorro por ofertas', dinero($k->descuento)), array('Clientes registrados', (string)$k->clientes),
    array('Ofertas vigentes', (string)$k->ofertas), array('Productos con stock bajo', (string)$k->stock_bajo),
));

$pdf->seccion('Gráficas');
// con muchos días se agrupa por semana para que las columnas se lean
$etqDias = array_map(function ($d) { return date('d/m', strtotime($d->dia)); }, $dias);
$valDias = array_map(function ($d) { return $d->venta; }, $dias);
if (count($dias) > 62) {
    $etqDias = array(); $valDias = array();
    foreach (array_chunk($dias, 7) as $semana) {
        $etqDias[] = date('d/m/y', strtotime($semana[0]->dia));
        $valDias[] = array_sum(array_map(function ($d) { return $d->venta; }, $semana));
    }
    $pdf->columnas('Venta por semana', $etqDias, $valDias);
} else {
    $pdf->columnas('Venta por día', $etqDias, $valDias);
}
$pdf->barras('Venta por categoría', array_map(function ($c) { return $c->categoria; }, $categorias), array_map(function ($c) { return $c->venta; }, $categorias));
$pdf->barras('Top 10 productos por venta', array_map(function ($t) { return $t->nombre; }, $top), array_map(function ($t) { return $t->venta; }, $top));
$pdf->barras('Venta por método de pago', array_map(function ($m) { return ucfirst($m->etiqueta) . ' (' . $m->tickets . ')'; }, $metodos), array_map(function ($m) { return $m->venta; }, $metodos));
$pdf->columnas('Tickets por hora del día', array_map(function ($h) { return substr($h->hora, 0, 2); }, $horas), array_map(function ($h) { return $h->tickets; }, $horas), 'numero', 36);

$pdf->seccion('Tablas');
$pdf->tabla(array(array('Producto', 5), array('Unidades', 1.4, 'R'), array('Tickets', 1.4, 'R'), array('Venta', 1.8, 'R')),
    array_map(function ($t) { return array($t->nombre, $t->unidades, $t->tickets, dinero($t->venta)); }, $top), 'Sin ventas en el periodo.');
$pdf->tabla(array(array('Mejores clientes', 5), array('Tickets', 1.4, 'R'), array('Ahorro', 1.6, 'R'), array('Compras', 1.8, 'R')),
    array_map(function ($c) { return array($c->nombre, $c->tickets, dinero($c->ahorro), dinero($c->venta)); }, $clientes), 'Sin compras de clientes registrados.');
$pdf->tabla(array(array('Oferta aplicada', 5), array('Usos', 1.4, 'R'), array('Ahorro dado', 1.8, 'R')),
    array_map(function ($o) { return array($o->etiqueta, $o->usos, dinero($o->ahorro)); }, $ofertas), 'No se aplicaron ofertas.');
$pdf->tabla(array(array('Atendió', 5), array('Tickets', 1.4, 'R'), array('Venta', 1.8, 'R')),
    array_map(function ($a) { return array($a->etiqueta, $a->tickets, dinero($a->venta)); }, $atendio));

if ($completo) {
    $pdf->AddPage();
    $pdf->seccion('Todos los productos');
    $productos = $bd->query("SELECT p.*, COALESCE((SELECT SUM(d.cantidad) FROM venta_detalle d WHERE d.id_producto = p.id),0) AS vendidos,
                                    COALESCE((SELECT SUM(d.importe - d.descuento) FROM venta_detalle d WHERE d.id_producto = p.id),0) AS venta
                             FROM productos p ORDER BY p.categoria, p.nombre")->fetchAll();
    $pdf->tabla(array(array('Código', 2.2), array('Producto', 4), array('Categoría', 2.2), array('Precio', 1.4, 'R'), array('Stock', 1, 'R'), array('Vendidos', 1.3, 'R'), array('Venta', 1.6, 'R')),
        array_map(function ($p) { return array($p->codigo_barras, $p->nombre, $p->categoria, dinero($p->precio), $p->stock, $p->vendidos, dinero($p->venta)); }, $productos));

    $pdf->seccion('Todos los clientes');
    $lista = $bd->query("SELECT u.*, COUNT(v.id) AS tickets, COALESCE(SUM(v.total),0) AS venta FROM usuarios u
                         LEFT JOIN ventas v ON v.id_cliente = u.id WHERE u.rol = 'cliente' GROUP BY u.id ORDER BY u.nombre")->fetchAll();
    $pdf->tabla(array(array('Cliente', 3.5), array('Correo', 3.5), array('Teléfono', 2), array('Tickets', 1.2, 'R'), array('Compras', 1.8, 'R')),
        array_map(function ($c) { return array($c->nombre, $c->correo, $c->telefono, $c->tickets, dinero($c->venta)); }, $lista));

    $pdf->seccion('Todas las ofertas');
    $todas = $bd->query('SELECT o.*, p.nombre AS producto FROM ofertas o LEFT JOIN productos p ON p.id = o.id_producto ORDER BY o.id')->fetchAll();
    $pdf->tabla(array(array('Oferta', 3.5), array('Tipo', 2.5), array('Aplica a', 3), array('Vigencia', 2.6), array('Activa', 1)),
        array_map(function ($o) { return array($o->nombre, textoOferta($o), $o->producto ?: 'Categoría ' . $o->categoria,
            date('d/m/y', strtotime($o->fecha_inicio)) . ' - ' . date('d/m/y', strtotime($o->fecha_fin)), $o->activo ? 'Sí' : 'No'); }, $todas));

    $pdf->seccion('Todos los tickets');
    $tickets = $bd->query("SELECT v.*, u.nombre AS cajero, u.rol AS rol_atendio, cl.nombre AS cliente_nombre FROM ventas v
                           JOIN usuarios u ON u.id = v.id_usuario LEFT JOIN usuarios cl ON cl.id = v.id_cliente ORDER BY v.id")->fetchAll();
    $pdf->tabla(array(array('Folio', 1.6), array('Fecha', 2.2), array('Atendió', 2.2), array('Cliente', 2.4), array('Pago', 1.4), array('Art.', 0.8, 'R'), array('Desc.', 1.3, 'R'), array('Total', 1.5, 'R')),
        array_map(function ($v) { return array(folio($v->id), date('d/m/y H:i', strtotime($v->fecha)), nombreAtendio($v), $v->cliente_nombre ?: '-',
            ucfirst($v->metodo_pago), $v->articulos, dinero($v->descuento), dinero($v->total)); }, $tickets));
}

$nombre = $completo ? 'reporte_base_de_datos_' . date('Ymd') : 'dashboard_' . ($desde ?? 'todo') . '_' . ($hasta ?? date('Y-m-d'));
$pdf->Output(isset($_GET['descargar']) ? 'D' : 'I', $nombre . '.pdf');
