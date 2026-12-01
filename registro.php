<?php
// Ficha de un registro (producto o cliente): información, QR, dashboard con gráficas y PDF.
// El QR de la ficha trae la información básica en texto (se lee sin internet en el celular);
// leído con "Buscar QR" del sistema abre de vuelta esta página con la información completa.
require_once 'model/sesion.php';
requiereAdmin();
require_once 'model/conexion.php';
require_once 'model/estadisticas.php';

$tipo = $_GET['tipo'] ?? '';
$registro = null;
if ($tipo === 'producto') {
    if (ctype_digit((string)($_GET['id'] ?? ''))) {
        $registro = obtenerProducto($bd, (int)$_GET['id']);
    } elseif (isset($_GET['codigo'])) {
        $registro = obtenerProducto($bd, null, extraerCodigoProducto($_GET['codigo']) ?? '');
    }
} elseif ($tipo === 'cliente' && ctype_digit((string)($_GET['id'] ?? ''))) {
    $registro = obtenerCliente($bd, (int)$_GET['id']);
}

if (!$registro) {
    http_response_code(404);
    $titulo = 'Registro no encontrado';
    include 'template/header.php';
    echo '<div class="aviso aviso-error">No existe el registro solicitado.</div><a class="btn" href="buscar.php">Buscar registro</a>';
    include 'template/footer.php';
    exit();
}

function grafica(array $cfg) {
    return e(json_encode($cfg, JSON_UNESCAPED_UNICODE));
}

if ($tipo === 'producto') {
    $s = statsProducto($bd, $registro);
    $textoQR = textoQRProducto($registro);
    $titulo = $registro->nombre;
    $pagina = 'productos';
} else {
    $s = statsCliente($bd, $registro);
    $textoQR = textoQRFichaCliente($registro);
    $titulo = $registro->nombre;
    $pagina = 'clientes';
}
$urlPdf = urlPdfRegistro($tipo, $registro->id);
$librerias = array('graficas');
include 'template/header.php';
?>
<div class="encabezado">
    <div>
        <span class="etiqueta"><?= $tipo === 'producto' ? 'Ficha de producto' : 'Ficha de cliente' ?> · #<?= (int)$registro->id ?></span>
        <h1><?= e($registro->nombre) ?></h1>
        <p><?= $tipo === 'producto' ? e($registro->categoria) . ' · código ' . e($registro->codigo_barras) : e($registro->correo ?: 'Sin correo · usa solo su QR') ?></p>
    </div>
    <div class="botones-linea">
        <a class="btn btn-primario" href="registro_pdf.php?tipo=<?= $tipo ?>&id=<?= (int)$registro->id ?>" target="_blank">PDF del registro</a>
        <a class="btn btn-fantasma" href="<?= $tipo === 'producto' ? 'productos.php?editar=' : 'clientes.php?editar=' ?><?= (int)$registro->id ?>">Editar</a>
        <a class="btn btn-fantasma" href="dashboard.php">Dashboard general</a>
    </div>
</div>

<div class="ficha">
    <aside class="tarjeta credencial">
        <span class="etiqueta">QR de la ficha</span>
        <div class="qr-grande"><?= svgQR($textoQR, 2, 'QR de la ficha de ' . $registro->nombre) ?></div>
        <p class="tenue pequeno">En el celular muestra la información básica sin internet. En «Buscar QR» abre esta ficha completa con sus gráficas.</p>
        <div class="qr-mini-fila">
            <div><div class="qr-mini"><?= svgQR($urlPdf, 1, 'QR del PDF') ?></div><span class="pequeno">PDF</span></div>
            <?php if ($tipo === 'cliente' && $registro->codigo_cliente) { ?>
            <div><div class="qr-mini"><?= svgQR(textoQRCliente($registro), 1, 'QR personal del cliente') ?></div><span class="pequeno">Historial</span></div>
            <?php } ?>
        </div>
        <button class="btn btn-sm btn-fantasma no-imprimir" type="button" onclick="window.print()">Imprimir</button>
    </aside>

    <section>
        <dl class="tarjeta datos-registro">
            <?php if ($tipo === 'producto') { ?>
            <div><dt>Código de barras</dt><dd class="mono"><?= e($registro->codigo_barras) ?></dd></div>
            <div><dt>Categoría</dt><dd><?= e($registro->categoria) ?></dd></div>
            <div><dt>Precio (IVA incl.)</dt><dd><?= dinero($registro->precio) ?></dd></div>
            <div><dt>Stock</dt><dd class="<?= $registro->stock < 10 ? 'stock-bajo' : '' ?>"><?= (int)$registro->stock ?></dd></div>
            <div><dt>Estado</dt><dd><?= $registro->activo ? 'Activo' : 'Inactivo' ?></dd></div>
            <div><dt>Ofertas vigentes</dt><dd><?= $s['ofertas'] ? e(implode(', ', array_map(function ($o) { return $o->nombre . ' (' . textoOferta($o) . ')'; }, $s['ofertas']))) : 'Ninguna' ?></dd></div>
            <?php } else { ?>
            <div><dt>Correo</dt><dd><?= e($registro->correo ?: '—') ?></dd></div>
            <div><dt>Teléfono</dt><dd><?= e($registro->telefono ?: '—') ?></dd></div>
            <div><dt>Cliente desde</dt><dd><?= date('d/m/Y', strtotime($registro->creado)) ?></dd></div>
            <div><dt>Última compra</dt><dd><?= $s['kpi']->ultima ? date('d/m/Y H:i', strtotime($s['kpi']->ultima)) : '—' ?></dd></div>
            <div><dt>Código QR</dt><dd class="mono pequeno"><?= e($registro->codigo_cliente) ?></dd></div>
            <?php } ?>
        </dl>

        <div class="resumen">
            <?php if ($tipo === 'producto') { $k = $s['kpi']; ?>
            <div class="tarjeta destacado"><span class="etiqueta">Venta acumulada</span><div class="valor"><?= dinero($k->venta) ?></div></div>
            <div class="tarjeta"><span class="etiqueta">Unidades vendidas</span><div class="valor"><?= (int)$k->unidades ?></div></div>
            <div class="tarjeta"><span class="etiqueta">Tickets</span><div class="valor"><?= (int)$k->tickets ?></div></div>
            <div class="tarjeta"><span class="etiqueta">Descuento dado</span><div class="valor"><?= dinero($k->descuento) ?></div></div>
            <?php } else { $k = $s['kpi']; ?>
            <div class="tarjeta destacado"><span class="etiqueta">Total comprado</span><div class="valor"><?= dinero($k->venta) ?></div></div>
            <div class="tarjeta"><span class="etiqueta">Tickets</span><div class="valor"><?= (int)$k->tickets ?></div></div>
            <div class="tarjeta"><span class="etiqueta">Ticket promedio</span><div class="valor"><?= dinero($k->promedio) ?></div></div>
            <div class="tarjeta"><span class="etiqueta">Ahorro en ofertas</span><div class="valor"><?= dinero($k->ahorro) ?></div></div>
            <?php } ?>
        </div>

        <div class="rejilla-graficas">
            <?php if ($tipo === 'producto') { ?>
            <section class="tarjeta panel-grafica ancho">
                <h2>Unidades vendidas · últimos 30 días</h2>
                <div class="lienzo"><canvas role="img" aria-label="Unidades vendidas por día" data-grafica="<?= grafica(array('tipo' => 'barras', 'nombre' => 'Unidades', 'formato' => 'numero',
                    'etiquetas' => array_map(function ($d) { return date('d/m', strtotime($d->dia)); }, $s['dias']),
                    'valores' => array_map(function ($d) { return $d->unidades; }, $s['dias']))) ?>"></canvas></div>
            </section>
            <section class="tarjeta panel-grafica ancho">
                <h2>Venta por mes</h2>
                <div class="lienzo bajo"><canvas role="img" aria-label="Venta por mes" data-grafica="<?= grafica(array('tipo' => 'barras', 'nombre' => 'Venta', 'formato' => 'dinero',
                    'etiquetas' => array_map(function ($m) { return nombreMes($m->mes); }, $s['meses']),
                    'valores' => array_map(function ($m) { return round((float)$m->venta, 2); }, $s['meses']))) ?>"></canvas></div>
            </section>
            <?php } else { ?>
            <section class="tarjeta panel-grafica">
                <h2>Compras por mes</h2>
                <div class="lienzo"><canvas role="img" aria-label="Compras por mes" data-grafica="<?= grafica(array('tipo' => 'barras', 'nombre' => 'Compras', 'formato' => 'dinero',
                    'etiquetas' => array_map(function ($m) { return nombreMes($m->mes); }, $s['meses']),
                    'valores' => array_map(function ($m) { return round((float)$m->venta, 2); }, $s['meses']))) ?>"></canvas></div>
            </section>
            <section class="tarjeta panel-grafica">
                <h2>Compras por categoría</h2>
                <div class="lienzo"><canvas role="img" aria-label="Compras por categoría" data-grafica="<?= grafica(array('tipo' => 'barras', 'horizontal' => true, 'nombre' => 'Compras', 'formato' => 'dinero',
                    'etiquetas' => array_map(function ($c) { return $c->categoria; }, $s['categorias']),
                    'valores' => array_map(function ($c) { return round((float)$c->venta, 2); }, $s['categorias']))) ?>"></canvas></div>
            </section>
            <?php } ?>
        </div>

        <div class="tarjeta tabla-envoltura">
            <h2 class="titulo-tabla"><?= $tipo === 'producto' ? 'Últimos tickets con este producto' : 'Tickets del cliente' ?></h2>
            <table>
                <?php if ($tipo === 'producto') { ?>
                <thead><tr><th>Folio</th><th>Fecha</th><th class="num">Cant.</th><th>Oferta</th><th class="num">Venta</th><th></th></tr></thead>
                <tbody>
                <?php if (!$s['tickets']) { ?><tr><td colspan="6" class="vacio-tabla">Este producto aún no se ha vendido.</td></tr><?php } ?>
                <?php foreach ($s['tickets'] as $t) { ?>
                    <tr><td class="mono"><?= folio($t->id) ?></td><td class="mono"><?= date('d/m/y H:i', strtotime($t->fecha)) ?></td>
                        <td class="num"><?= (int)$t->cantidad ?></td><td><?= e($t->oferta ?: '—') ?></td><td class="num"><?= dinero($t->venta) ?></td>
                        <td><div class="acciones"><a class="btn btn-sm btn-fantasma" href="ticket.php?id=<?= $t->id ?>">Ver</a></div></td></tr>
                <?php } ?>
                </tbody>
                <?php } else { ?>
                <thead><tr><th>Folio</th><th>Fecha</th><th class="num">Art.</th><th class="num">Ahorro</th><th class="num">Total</th><th></th></tr></thead>
                <tbody>
                <?php if (!$s['tickets']) { ?><tr><td colspan="6" class="vacio-tabla">El cliente aún no tiene compras.</td></tr><?php } ?>
                <?php foreach ($s['tickets'] as $t) { ?>
                    <tr><td class="mono"><?= folio($t->id) ?></td><td class="mono"><?= date('d/m/y H:i', strtotime($t->fecha)) ?></td>
                        <td class="num"><?= (int)$t->articulos ?></td><td class="num"><?= dinero($t->descuento) ?></td><td class="num"><?= dinero($t->total) ?></td>
                        <td><div class="acciones"><a class="btn btn-sm btn-fantasma" href="ticket.php?id=<?= $t->id ?>">Ver</a></div></td></tr>
                <?php } ?>
                </tbody>
                <?php } ?>
            </table>
        </div>
    </section>
</div>
<?php include 'template/footer.php'; ?>
