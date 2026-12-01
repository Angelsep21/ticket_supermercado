<?php
// Historial de tickets (personal): por fecha, por folio o todos, con estado del sello
require_once 'model/sesion.php';
requierePersonal();
require_once 'model/conexion.php';

$modo = $_GET['modo'] ?? 'fecha';
$fecha = $_GET['fecha'] ?? date('Y-m-d');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha)) {
    $fecha = date('Y-m-d');
}
$folioBuscado = trim($_GET['folio'] ?? '');

$sql = "SELECT v.*, u.nombre AS cajero, u.rol AS rol_atendio, cl.nombre AS cliente_nombre
        FROM ventas v JOIN usuarios u ON u.id = v.id_usuario LEFT JOIN usuarios cl ON cl.id = v.id_cliente";
if ($folioBuscado !== '') {
    $modo = 'folio';
    $c = $bd->prepare("$sql WHERE v.id = ? ORDER BY v.id DESC");
    $c->execute(array(idDesdeFolio($folioBuscado) ?? 0));
    $etiquetaPeriodo = 'Folio ' . $folioBuscado;
} elseif ($modo === 'todos') {
    $c = $bd->query("$sql ORDER BY v.id DESC");
    $etiquetaPeriodo = 'Todos los tickets';
} else {
    $modo = 'fecha';
    $c = $bd->prepare("$sql WHERE DATE(v.fecha) = ? ORDER BY v.id DESC");
    $c->execute(array($fecha));
    $etiquetaPeriodo = 'Corte del ' . date('d/m/Y', strtotime($fecha));
}
$ventas = $c->fetchAll();

$totalDia = array_sum(array_map(function ($v) { return $v->total; }, $ventas));
$articulosDia = array_sum(array_map(function ($v) { return $v->articulos; }, $ventas));
$descuentoDia = array_sum(array_map(function ($v) { return $v->descuento; }, $ventas));

$titulo = 'Tickets';
$pagina = 'ventas';
include 'template/header.php';
?>
<div class="encabezado">
    <div>
        <span class="etiqueta"><?= e($etiquetaPeriodo) ?></span>
        <h1>Tickets emitidos</h1>
    </div>
    <div class="filtros-linea">
        <form method="get">
            <input type="hidden" name="modo" value="fecha">
            <input type="date" name="fecha" value="<?= e($fecha) ?>" aria-label="Fecha">
            <button class="btn btn-sm" type="submit">Ver día</button>
        </form>
        <form method="get">
            <input name="folio" id="folio" value="<?= e($folioBuscado) ?>" placeholder="Folio T-000001" aria-label="Buscar por folio">
            <button class="btn btn-sm" type="submit">Buscar</button>
        </form>
        <a class="btn btn-sm <?= $modo === 'todos' ? 'btn-primario' : 'btn-fantasma' ?>" href="ventas.php?modo=todos">Todos</a>
    </div>
</div>

<div class="resumen">
    <div class="tarjeta"><span class="etiqueta">Tickets</span><div class="valor" id="r-tickets"><?= count($ventas) ?></div></div>
    <div class="tarjeta"><span class="etiqueta">Artículos vendidos</span><div class="valor"><?= (int)$articulosDia ?></div></div>
    <div class="tarjeta destacado"><span class="etiqueta">Venta total</span><div class="valor" id="r-total"><?= dinero($totalDia) ?></div></div>
    <div class="tarjeta"><span class="etiqueta">Descuentos</span><div class="valor"><?= dinero($descuentoDia) ?></div></div>
    <div class="tarjeta"><span class="etiqueta">Ticket promedio</span><div class="valor"><?= dinero(count($ventas) ? $totalDia / count($ventas) : 0) ?></div></div>
</div>

<div class="tarjeta tabla-envoltura">
    <table>
        <thead><tr><th>Folio</th><th>Fecha</th><th>Atendió</th><th>Cliente</th><th>Pago</th><th class="num">Art.</th><th class="num">Desc.</th><th class="num">Total</th><th></th></tr></thead>
        <tbody>
        <?php if (!$ventas) { ?>
            <tr><td colspan="9" class="vacio-tabla">No hay tickets para esta búsqueda.</td></tr>
        <?php } ?>
        <?php foreach ($ventas as $v) { ?>
            <tr>
                <td class="mono"><strong><?= folio($v->id) ?></strong></td>
                <td class="mono"><?= date('d/m/y H:i', strtotime($v->fecha)) ?></td>
                <td><?= e(nombreAtendio($v)) ?></td>
                <td><?= $v->cliente_nombre ? e($v->cliente_nombre) : '<span class="tenue">—</span>' ?></td>
                <td><?= e(ucfirst($v->metodo_pago)) ?></td>
                <td class="num"><?= (int)$v->articulos ?></td>
                <td class="num"><?= $v->descuento > 0 ? '-' . dinero($v->descuento) : '<span class="tenue">—</span>' ?></td>
                <td class="num"><strong><?= dinero($v->total) ?></strong></td>
                <td><div class="acciones">
                    <a class="btn btn-sm btn-fantasma" href="ticket.php?id=<?= $v->id ?>">Ver</a>
                    <a class="btn btn-sm btn-primario" href="ticket_pdf.php?id=<?= $v->id ?>" target="_blank">PDF</a>
                    <a class="btn btn-sm btn-fantasma" href="ticket_xml.php?id=<?= $v->id ?>">XML</a>
                    <a class="btn btn-sm btn-fantasma" href="validar.php?folio=<?= folio($v->id) ?>">Validar</a>
                </div></td>
            </tr>
        <?php } ?>
        </tbody>
    </table>
</div>
<?php include 'template/footer.php'; ?>
