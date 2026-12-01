<?php
// Dashboard del administrador: estadísticos generales en gráficas y tablas, con exportación a PDF
require_once 'model/sesion.php';
requiereAdmin();
require_once 'model/conexion.php';
require_once 'model/estadisticas.php';

list($desde, $hasta, $etiquetaPeriodo) = periodoDesdeURL();
$k = kpisGenerales($bd, $desde, $hasta);
$dias = ventasPorDia($bd, $desde, $hasta);
$categorias = ventasPorCategoria($bd, $desde, $hasta);
$top = topProductos($bd, $desde, $hasta);
$metodos = ventasPorMetodo($bd, $desde, $hasta);
$horas = ventasPorHora($bd, $desde, $hasta);
$atendio = ventasPorAtendio($bd, $desde, $hasta);
$clientes = topClientes($bd, $desde, $hasta);
$ofertas = usoOfertas($bd, $desde, $hasta);
$bajo = stockBajo($bd);

$qs = $desde === null ? 'todo=1' : 'desde=' . $desde . '&hasta=' . $hasta;

function grafica(array $cfg) {
    return e(json_encode($cfg, JSON_UNESCAPED_UNICODE));
}
// el color sigue a la entidad, no al orden: efectivo azul, tarjeta naranja
function colorMetodo($metodo) {
    return $metodo === 'efectivo' ? '#2a78d6' : '#eb6834';
}
function col(array $filas, $campo, $tipo = 'float') {
    return array_map(function ($f) use ($campo, $tipo) { return $tipo === 'float' ? round((float)$f->$campo, 2) : $f->$campo; }, $filas);
}

$titulo = 'Dashboard';
$pagina = 'dashboard';
$librerias = array('graficas');
include 'template/header.php';
?>
<div class="encabezado">
    <div>
        <span class="etiqueta"><?= e($etiquetaPeriodo) ?></span>
        <h1>Dashboard</h1>
        <p>Estadísticos generales de ventas, productos, clientes y ofertas.</p>
    </div>
    <div class="botones-linea">
        <a class="btn btn-primario" href="dashboard_pdf.php?<?= $qs ?>" target="_blank">PDF del periodo</a>
        <a class="btn btn-fantasma" href="dashboard_pdf.php?todo=1&completo=1" target="_blank">PDF de toda la BD</a>
    </div>
</div>

<form class="filtros-linea barra-filtros" method="get">
    <label>Desde <input type="date" name="desde" value="<?= e($desde ?? '') ?>"></label>
    <label>Hasta <input type="date" name="hasta" value="<?= e($hasta ?? '') ?>"></label>
    <button class="btn btn-sm" type="submit">Aplicar</button>
    <a class="btn btn-sm btn-fantasma" href="dashboard.php?desde=<?= date('Y-m-d') ?>&hasta=<?= date('Y-m-d') ?>">Hoy</a>
    <a class="btn btn-sm btn-fantasma" href="dashboard.php">Últimos 30 días</a>
    <a class="btn btn-sm <?= $desde === null ? 'btn-primario' : 'btn-fantasma' ?>" href="dashboard.php?todo=1">Toda la BD</a>
</form>

<div class="resumen">
    <div class="tarjeta destacado"><span class="etiqueta">Venta total</span><div class="valor"><?= dinero($k->venta) ?></div></div>
    <div class="tarjeta"><span class="etiqueta">Tickets</span><div class="valor"><?= (int)$k->tickets ?></div></div>
    <div class="tarjeta"><span class="etiqueta">Ticket promedio</span><div class="valor"><?= dinero($k->promedio) ?></div></div>
    <div class="tarjeta"><span class="etiqueta">Artículos vendidos</span><div class="valor"><?= (int)$k->articulos ?></div></div>
    <div class="tarjeta"><span class="etiqueta">Ahorro por ofertas</span><div class="valor"><?= dinero($k->descuento) ?></div></div>
    <div class="tarjeta"><span class="etiqueta">Clientes registrados</span><div class="valor"><?= (int)$k->clientes ?></div></div>
    <div class="tarjeta"><span class="etiqueta">Ofertas vigentes</span><div class="valor"><?= (int)$k->ofertas ?></div></div>
    <div class="tarjeta"><span class="etiqueta">Productos con stock bajo</span><div class="valor <?= $k->stock_bajo ? 'texto-mal' : '' ?>"><?= (int)$k->stock_bajo ?></div></div>
</div>

<div class="rejilla-graficas">
    <section class="tarjeta panel-grafica ancho">
        <h2>Venta por día</h2>
        <div class="lienzo"><canvas aria-label="Venta por día" role="img" data-grafica="<?= grafica(array('tipo' => count($dias) > 45 ? 'linea' : 'barras', 'nombre' => 'Venta',
            'etiquetas' => array_map(function ($d) { return date('d/m', strtotime($d->dia)); }, $dias), 'valores' => col($dias, 'venta'), 'formato' => 'dinero')) ?>"></canvas></div>
    </section>
    <section class="tarjeta panel-grafica">
        <h2>Venta por categoría</h2>
        <div class="lienzo"><canvas aria-label="Venta por categoría" role="img" data-grafica="<?= grafica(array('tipo' => 'barras', 'horizontal' => true, 'nombre' => 'Venta',
            'etiquetas' => col($categorias, 'categoria', 'txt'), 'valores' => col($categorias, 'venta'), 'formato' => 'dinero')) ?>"></canvas></div>
    </section>
    <section class="tarjeta panel-grafica">
        <h2>Top 10 productos (venta)</h2>
        <div class="lienzo"><canvas aria-label="Top 10 productos" role="img" data-grafica="<?= grafica(array('tipo' => 'barras', 'horizontal' => true, 'nombre' => 'Venta',
            'etiquetas' => col($top, 'nombre', 'txt'), 'valores' => col($top, 'venta'), 'formato' => 'dinero')) ?>"></canvas></div>
    </section>
    <section class="tarjeta panel-grafica">
        <h2>Tickets por hora del día</h2>
        <div class="lienzo"><canvas aria-label="Tickets por hora" role="img" data-grafica="<?= grafica(array('tipo' => 'barras', 'nombre' => 'Tickets',
            'etiquetas' => col($horas, 'hora', 'txt'), 'valores' => col($horas, 'tickets', 'txt'), 'formato' => 'numero')) ?>"></canvas></div>
    </section>
    <section class="tarjeta panel-grafica">
        <h2>Venta por método de pago</h2>
        <div class="lienzo bajo"><canvas aria-label="Venta por método de pago" role="img" data-grafica="<?= grafica(array('tipo' => 'barras', 'horizontal' => true, 'colores' => array_map(function ($m) { return colorMetodo($m->etiqueta); }, $metodos), 'nombre' => 'Venta',
            'etiquetas' => array_map('ucfirst', col($metodos, 'etiqueta', 'txt')), 'valores' => col($metodos, 'venta'), 'formato' => 'dinero')) ?>"></canvas></div>
        <ul class="leyenda">
            <?php foreach ($metodos as $m) { ?>
            <li><span style="background:<?= colorMetodo($m->etiqueta) ?>"></span><?= e(ucfirst($m->etiqueta)) ?> · <?= (int)$m->tickets ?> tickets · <?= dinero($m->venta) ?></li>
            <?php } ?>
        </ul>
    </section>
</div>

<div class="rejilla-tablas">
    <section class="tarjeta tabla-envoltura">
        <h2 class="titulo-tabla">Productos más vendidos</h2>
        <table>
            <thead><tr><th>Producto</th><th class="num">Unid.</th><th class="num">Tickets</th><th class="num">Venta</th></tr></thead>
            <tbody>
            <?php if (!$top) { ?><tr><td colspan="4" class="vacio-tabla">Sin ventas en el periodo.</td></tr><?php } ?>
            <?php foreach ($top as $t) { ?>
                <tr>
                    <td><?= $t->id_producto ? '<a href="registro.php?tipo=producto&id=' . (int)$t->id_producto . '">' . e($t->nombre) . '</a>' : e($t->nombre) ?></td>
                    <td class="num"><?= (int)$t->unidades ?></td><td class="num"><?= (int)$t->tickets ?></td><td class="num"><?= dinero($t->venta) ?></td>
                </tr>
            <?php } ?>
            </tbody>
        </table>
    </section>
    <section class="tarjeta tabla-envoltura">
        <h2 class="titulo-tabla">Mejores clientes</h2>
        <table>
            <thead><tr><th>Cliente</th><th class="num">Tickets</th><th class="num">Ahorro</th><th class="num">Compras</th></tr></thead>
            <tbody>
            <?php if (!$clientes) { ?><tr><td colspan="4" class="vacio-tabla">Sin compras de clientes registrados.</td></tr><?php } ?>
            <?php foreach ($clientes as $c) { ?>
                <tr><td><a href="registro.php?tipo=cliente&id=<?= (int)$c->id ?>"><?= e($c->nombre) ?></a></td>
                    <td class="num"><?= (int)$c->tickets ?></td><td class="num"><?= dinero($c->ahorro) ?></td><td class="num"><?= dinero($c->venta) ?></td></tr>
            <?php } ?>
            </tbody>
        </table>
    </section>
    <section class="tarjeta tabla-envoltura">
        <h2 class="titulo-tabla">Ofertas aplicadas</h2>
        <table>
            <thead><tr><th>Oferta</th><th class="num">Usos</th><th class="num">Ahorro dado</th></tr></thead>
            <tbody>
            <?php if (!$ofertas) { ?><tr><td colspan="3" class="vacio-tabla">No se aplicaron ofertas.</td></tr><?php } ?>
            <?php foreach ($ofertas as $o) { ?>
                <tr><td><?= e($o->etiqueta) ?></td><td class="num"><?= (int)$o->usos ?></td><td class="num"><?= dinero($o->ahorro) ?></td></tr>
            <?php } ?>
            </tbody>
        </table>
    </section>
    <section class="tarjeta tabla-envoltura">
        <h2 class="titulo-tabla">Venta por cajero / canal</h2>
        <table>
            <thead><tr><th>Atendió</th><th class="num">Tickets</th><th class="num">Venta</th></tr></thead>
            <tbody>
            <?php if (!$atendio) { ?><tr><td colspan="3" class="vacio-tabla">Sin ventas en el periodo.</td></tr><?php } ?>
            <?php foreach ($atendio as $a) { ?>
                <tr><td><?= e($a->etiqueta) ?></td><td class="num"><?= (int)$a->tickets ?></td><td class="num"><?= dinero($a->venta) ?></td></tr>
            <?php } ?>
            </tbody>
        </table>
    </section>
    <section class="tarjeta tabla-envoltura">
        <h2 class="titulo-tabla">Stock bajo (menos de 10)</h2>
        <table>
            <thead><tr><th>Producto</th><th>Categoría</th><th class="num">Stock</th></tr></thead>
            <tbody>
            <?php if (!$bajo) { ?><tr><td colspan="3" class="vacio-tabla">Todo el inventario está surtido.</td></tr><?php } ?>
            <?php foreach ($bajo as $b) { ?>
                <tr><td><a href="registro.php?tipo=producto&id=<?= (int)$b->id ?>"><?= e($b->nombre) ?></a></td><td><?= e($b->categoria) ?></td><td class="num stock-bajo"><?= (int)$b->stock ?></td></tr>
            <?php } ?>
            </tbody>
        </table>
    </section>
    <section class="tarjeta tabla-envoltura">
        <h2 class="titulo-tabla">Venta por categoría</h2>
        <table>
            <thead><tr><th>Categoría</th><th class="num">Unid.</th><th class="num">Venta</th></tr></thead>
            <tbody>
            <?php if (!$categorias) { ?><tr><td colspan="3" class="vacio-tabla">Sin ventas en el periodo.</td></tr><?php } ?>
            <?php foreach ($categorias as $c) { ?>
                <tr><td><?= e($c->categoria) ?></td><td class="num"><?= (int)$c->unidades ?></td><td class="num"><?= dinero($c->venta) ?></td></tr>
            <?php } ?>
            </tbody>
        </table>
    </section>
</div>
<?php include 'template/footer.php'; ?>
