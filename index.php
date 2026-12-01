<?php
// Caja: catálogo de productos + ticket en curso.
// Personal (admin/cajero): caja de cobro con ofertas y cliente opcional (QR del cliente).
// Cliente: autoservicio, compra leyendo el QR de cada producto y paga con tarjeta.
require_once 'model/sesion.php';
require_once 'model/conexion.php';

$autoservicio = esCliente();
$productos = $bd->query('SELECT id, codigo_barras, nombre, categoria, precio, stock FROM productos WHERE activo = 1 ORDER BY categoria, nombre')->fetchAll();
$categorias = array_values(array_unique(array_map(function ($p) { return $p->categoria; }, $productos)));
$ofertas = ofertasVigentes($bd);

$mensajes = array(
    'sinpermiso' => array('error', 'Tu usuario no tiene permiso para entrar a esa sección.'),
);
$msg = $mensajes[$_GET['msg'] ?? ''] ?? null;
$error = $_SESSION['error_venta'] ?? null;
// carrito y cliente de un cobro que no se pudo registrar (para corregir sin capturar todo otra vez)
$previa = $_SESSION['venta_previa'] ?? null;
unset($_SESSION['error_venta'], $_SESSION['venta_previa']);
if ($previa) {
    $limpios = array();
    foreach ((array)$previa['items'] as $id => $cantidad) {
        if (ctype_digit((string)$id) && ctype_digit((string)$cantidad)) {
            $limpios[(string)$id] = (int)$cantidad;
        }
    }
    $previa['items'] = $limpios;
}
$nuevo = $previa['nuevo'] ?? null;

$titulo = $autoservicio ? 'Comprar' : 'Caja';
$pagina = 'caja';
$librerias = array('qr');
include 'template/header.php';
?>
<div class="encabezado">
    <div>
        <span class="etiqueta"><?= $autoservicio ? 'Autoservicio' : 'Caja abierta el ' . date('d/m/Y') ?></span>
        <h1><?= $autoservicio ? 'Escanea y compra' : 'Nueva venta' ?></h1>
        <p><?= $autoservicio
            ? 'Escanea el código QR de la etiqueta de cada producto. Las ofertas se aplican solas.'
            : 'Toca un producto, escanea su QR o escribe su nombre / código de barras. Las ofertas vigentes se aplican solas.' ?></p>
    </div>
    <button type="button" class="btn btn-primario<?= $autoservicio ? ' btn-grande' : '' ?>" id="btn-escanear-producto">Escanear QR de producto</button>
</div>

<?php if ($msg) { ?><div class="aviso aviso-<?= $msg[0] ?>"><?= e($msg[1]) ?></div><?php } ?>
<?php if ($error) { ?><div class="aviso aviso-error" role="alert" id="error-venta"><?= e($error) ?></div><?php } ?>
<div class="aviso aviso-error" role="alert" id="aviso-escaneo" hidden></div>

<?php if ($ofertas) { ?>
<div class="cinta-ofertas" aria-label="Ofertas vigentes">
    <strong>Ofertas hoy</strong>
    <?php foreach ($ofertas as $o) { ?><span class="oferta-chip"><?= e(etiquetaOferta($o)) ?></span><?php } ?>
</div>
<?php } ?>

<div class="caja">
    <section>
        <div class="filtros">
            <input type="search" id="buscar" placeholder="Buscar producto o escanear código de barras…" <?= $autoservicio ? '' : 'autofocus' ?>>
        </div>
        <div class="categorias" id="categorias">
            <button type="button" class="activo" data-cat="">Todo</button>
            <?php foreach ($categorias as $cat) { ?>
            <button type="button" data-cat="<?= e($cat) ?>"><?= e($cat) ?></button>
            <?php } ?>
        </div>
        <div class="productos" id="productos">
            <?php foreach ($productos as $p) {
                $ofs = ofertasDeProducto($ofertas, $p); ?>
            <button type="button" class="tarjeta producto"
                    data-id="<?= $p->id ?>" data-nombre="<?= e($p->nombre) ?>" data-precio="<?= $p->precio ?>"
                    data-stock="<?= $p->stock ?>" data-cat="<?= e($p->categoria) ?>" data-codigo="<?= e($p->codigo_barras) ?>"
                    data-ofertas="<?= e(json_encode(ofertasParaJS($ofs), JSON_UNESCAPED_UNICODE)) ?>"
                    <?= $p->stock < 1 ? 'disabled' : '' ?>>
                <span class="cat"><?= e($p->categoria) ?></span>
                <span class="nom"><?= e($p->nombre) ?></span>
                <?php if ($ofs) { ?><span class="sello-oferta"><?= e(textoOferta($ofs[0], true)) ?></span><?php } ?>
                <span class="pie-prod">
                    <span class="precio"><?= dinero($p->precio) ?></span>
                    <span class="stock <?= $p->stock < 10 ? 'bajo' : '' ?>"><?= $p->stock ?> disp.</span>
                </span>
            </button>
            <?php } ?>
        </div>
    </section>

    <aside>
        <form class="rollo" id="form-venta" method="post" action="cobrar.php"<?php if ($previa) { ?> data-previa="<?= e(json_encode($previa, JSON_UNESCAPED_UNICODE)) ?>"<?php } ?>>
            <input type="hidden" name="csrf" value="<?= e(tokenCSRF()) ?>">
            <h2>Ticket en curso <small id="num-articulos">0 art.</small></h2>
            <ul class="lineas" id="lineas"><li class="vacio">Aún no hay productos.</li></ul>
            <div id="campos-items"></div>
            <div class="totales">
                <div><span>Importe</span><span id="t-bruto">$0.00</span></div>
                <div class="t-descuento"><span>Descuentos</span><span id="t-descuento">-$0.00</span></div>
                <div><span>Subtotal</span><span id="t-subtotal">$0.00</span></div>
                <div><span>IVA 16%</span><span id="t-iva">$0.00</span></div>
                <div class="gran-total"><span>TOTAL</span><span id="t-total">$0.00</span></div>
            </div>
            <div class="pago">
                <?php if (!$autoservicio) { ?>
                <div class="campo" id="bloque-cliente-qr"<?= $nuevo ? ' hidden' : '' ?>>
                    <div class="etiqueta-accion">
                        <label for="cliente">Cliente (opcional)</label>
                        <button type="button" class="enlace" id="btn-cliente-nuevo">+ Cliente nuevo</button>
                    </div>
                    <div class="con-boton">
                        <input id="cliente" name="cliente" placeholder="Escanea el QR del cliente" autocomplete="off"<?= $nuevo ? ' disabled' : '' ?>>
                        <button type="button" class="btn btn-sm btn-fantasma" data-escanear="cliente"
                                data-titulo="QR del cliente" data-ayuda="Escanea el QR de la cuenta del cliente para guardar el ticket en su historial.">QR</button>
                    </div>
                </div>
                <fieldset class="cliente-nuevo" id="bloque-cliente-nuevo"<?= $nuevo ? '' : ' hidden disabled' ?>>
                    <legend class="etiqueta-accion"><span>Cliente nuevo</span>
                        <button type="button" class="enlace" id="btn-cliente-qr">Ya tiene QR</button></legend>
                    <input type="hidden" name="cliente_nuevo" value="1">
                    <div class="campo"><label for="nuevo_nombre">Nombre</label>
                        <input id="nuevo_nombre" name="nuevo_nombre" maxlength="100" required autocomplete="off" value="<?= e($nuevo['nombre'] ?? '') ?>"></div>
                    <div class="campo"><label for="nuevo_telefono">Teléfono (opcional)</label>
                        <input id="nuevo_telefono" name="nuevo_telefono" inputmode="tel" maxlength="20" pattern="[0-9 +\(\)\-]{7,20}" autocomplete="off"
                               title="Solo números, espacios y + ( ) -" value="<?= e($nuevo['telefono'] ?? '') ?>"></div>
                    <div class="campo"><label for="nuevo_correo">Correo (opcional)</label>
                        <input id="nuevo_correo" name="nuevo_correo" type="email" maxlength="120" autocomplete="off" value="<?= e($nuevo['correo'] ?? '') ?>"></div>
                    <p class="nota-pago">Al cobrar queda registrado con su QR y la compra se guarda en su historial.</p>
                </fieldset>
                <div class="metodos">
                    <label><input type="radio" name="metodo_pago" value="efectivo" checked><span>Efectivo</span></label>
                    <label><input type="radio" name="metodo_pago" value="tarjeta"><span>Tarjeta</span></label>
                </div>
                <div class="campo" id="campo-pago">
                    <label for="pago_con">Paga con</label>
                    <input type="number" id="pago_con" name="pago_con" step="0.01" min="0" inputmode="decimal" placeholder="0.00">
                </div>
                <div class="cambio" id="cambio"><span>Cambio</span><span>$0.00</span></div>
                <?php } else { ?>
                <input type="radio" name="metodo_pago" value="tarjeta" checked hidden>
                <input type="hidden" id="pago_con" name="pago_con" value="0">
                <div id="campo-pago" hidden></div><div class="cambio" id="cambio" hidden><span></span><span></span></div>
                <p class="nota-pago">Pago con tarjeta. El ticket se guarda en tu historial.</p>
                <?php } ?>
                <button class="btn btn-primario btn-bloque" id="btn-cobrar" type="submit" disabled><?= $autoservicio ? 'Pagar con tarjeta' : 'Cobrar e imprimir ticket' ?></button>
                <button class="btn btn-fantasma btn-bloque" id="btn-vaciar" type="button" style="margin-top:8px">Vaciar</button>
            </div>
        </form>
    </aside>
</div>
<script src="js/caja.js?v=4"></script>
<?php include 'template/footer.php'; ?>
