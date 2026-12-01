<?php
// Etiquetas de anaquel con el QR de cada producto, listas para imprimir y pegar.
// El QR se lee en la caja / autoservicio para agregar el producto y en "Buscar QR" para abrir su ficha.
require_once 'model/sesion.php';
requiereAdmin();
require_once 'model/conexion.php';

$productos = $bd->query('SELECT * FROM productos WHERE activo = 1 ORDER BY categoria, nombre')->fetchAll();
$ofertas = ofertasVigentes($bd);
$titulo = 'Etiquetas QR';
$pagina = 'productos';
include 'template/header.php';
?>
<div class="encabezado no-imprimir">
    <div>
        <span class="etiqueta">Inventario</span>
        <h1>Etiquetas QR</h1>
        <p>Imprime y pega cada etiqueta en el anaquel. El cliente las escanea para comprar.</p>
    </div>
    <button class="btn btn-primario" type="button" onclick="window.print()">Imprimir</button>
</div>
<div class="etiquetas">
    <?php foreach ($productos as $p) { $ofs = ofertasDeProducto($ofertas, $p); ?>
    <div class="etiqueta-qr">
        <div class="qr"><?= svgQR(textoQRProducto($p), 1, 'QR de ' . $p->nombre) ?></div>
        <div class="etiqueta-datos">
            <span class="cat"><?= e($p->categoria) ?></span>
            <strong><?= e($p->nombre) ?></strong>
            <span class="precio"><?= dinero($p->precio) ?></span>
            <?php if ($ofs) { ?><span class="oferta-chip"><?= e(textoOferta($ofs[0], true)) ?></span><?php } ?>
            <span class="mono pequeno"><?= e($p->codigo_barras) ?></span>
        </div>
    </div>
    <?php } ?>
</div>
<?php include 'template/footer.php'; ?>
