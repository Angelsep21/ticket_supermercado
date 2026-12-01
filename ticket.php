<?php
// Vista del ticket (estilo papel térmico) con opción de imprimir, descargar PDF y XML
require_once 'model/acceso_ticket.php';

if (!$venta) {
    http_response_code(404);
    $titulo = 'Ticket no encontrado';
    include 'template/header.php';
    echo '<div class="aviso aviso-error">No existe el ticket solicitado.</div><a class="btn" href="' . (esPersonal() ? 'ventas.php' : 'historial.php') . '">Ver tickets</a>';
    include 'template/footer.php';
    exit();
}

$validacion = validarTicketBD($venta);
$bruto = importeBruto($venta);

// Cliente registrado en caja con esta compra: se le muestra su QR para que lo guarde
$clienteRegistrado = null;
if (isset($_GET['registrado']) && esPersonal() && $venta->id_cliente) {
    $c = $bd->prepare("SELECT * FROM usuarios WHERE id = ? AND rol = 'cliente'");
    $c->execute(array($venta->id_cliente));
    $clienteRegistrado = $c->fetch() ?: null;
}
$titulo = 'Ticket ' . folio($venta->id);
$pagina = esPersonal() ? 'ventas' : 'historial';
include 'template/header.php';
?>
<div class="vista-ticket">
    <section class="lado no-imprimir">
        <span class="etiqueta"><?= isset($_GET['nuevo']) ? 'Venta registrada' : 'Consulta de ticket' ?></span>
        <h1><?= folio($venta->id) ?></h1>
        <?php if (isset($_GET['nuevo'])) { ?>
        <div class="aviso aviso-ok" style="margin-top:16px">
            Cobro exitoso por <?= dinero($venta->total) ?>.
            <?php if ($venta->metodo_pago === 'efectivo') { ?>Entrega <strong><?= dinero($venta->cambio) ?></strong> de cambio.<?php } ?>
            <?php if ($venta->descuento > 0) { ?>El cliente ahorró <strong><?= dinero($venta->descuento) ?></strong> con ofertas.<?php } ?>
            <?php if ($venta->id_cliente && esPersonal()) { ?>La compra quedó en el historial de <strong><?= e($venta->cliente_nombre) ?></strong>.<?php } ?>
        </div>
        <?php } ?>
        <?php if ($clienteRegistrado) { ?>
        <div class="tarjeta credencial cliente-registrado">
            <span class="etiqueta">Cliente nuevo registrado</span>
            <div class="qr-grande"><?= svgQR(textoQRCliente($clienteRegistrado), 2, 'QR del cliente ' . $clienteRegistrado->nombre) ?></div>
            <strong><?= e($clienteRegistrado->nombre) ?></strong>
            <p class="tenue pequeno">Este es su QR: que le tome una foto o imprime su credencial. En su próxima compra solo escanéalo en caja.</p>
            <a class="btn btn-sm btn-primario" href="historial.php?c=<?= e($clienteRegistrado->codigo_cliente) ?>" target="_blank">Imprimir credencial</a>
        </div>
        <?php } ?>
        <div class="resumen" style="margin-top:18px">
            <div class="tarjeta destacado"><span class="etiqueta">Total</span><div class="valor"><?= dinero($venta->total) ?></div></div>
            <div class="tarjeta"><span class="etiqueta">Artículos</span><div class="valor"><?= (int)$venta->articulos ?></div></div>
            <div class="tarjeta"><span class="etiqueta">Ahorro</span><div class="valor"><?= dinero($venta->descuento) ?></div></div>
            <div class="tarjeta"><span class="etiqueta">Pago</span><div class="valor" style="font-size:22px"><?= e(ucfirst($venta->metodo_pago)) ?></div></div>
        </div>
        <div class="sello-estado <?= $validacion['valido'] ? 'ok' : 'mal' ?>">
            <strong><?= $validacion['valido'] ? 'XML sellado e íntegro' : 'Atención: ' . e($validacion['motivo']) ?></strong>
            <span class="mono">UUID <?= e($venta->uuid) ?></span>
        </div>
        <div class="botones">
            <button class="btn btn-verde" type="button" onclick="window.print()">Imprimir ticket</button>
            <a class="btn btn-primario" href="ticket_pdf.php?id=<?= $venta->id . $paramC ?>" target="_blank">Ticket en PDF</a>
            <a class="btn btn-primario" href="ticket_xml.php?id=<?= $venta->id . $paramC ?>">Descargar XML</a>
            <a class="btn btn-fantasma" href="validar.php?id=<?= rawurlencode($venta->uuid) ?>&fo=<?= folio($venta->id) ?>&tt=<?= n2($venta->total) ?>&fe=<?= e(substr((string)$venta->sello, -8)) ?>">Validar</a>
            <?php if (usuarioActual()) { ?><a class="btn btn-fantasma" href="index.php"><?= esCliente() ? 'Seguir comprando' : 'Nueva venta' ?></a><?php } ?>
        </div>
    </section>

    <article class="ticket" id="ticket">
        <div class="centro">
            <div class="tienda"><?= e(TIENDA_NOMBRE) ?></div>
            <div>RFC: <?= e(TIENDA_RFC) ?></div>
            <div><?= e(TIENDA_DIRECCION) ?></div>
            <div><?= e(TIENDA_CIUDAD) ?></div>
            <div><?= e(TIENDA_TELEFONO) ?></div>
        </div>
        <hr>
        <div class="fila"><span>Folio:</span><span><?= folio($venta->id) ?></span></div>
        <div class="fila"><span>Fecha:</span><span><?= date('d/m/Y H:i:s', strtotime($venta->fecha)) ?></span></div>
        <div class="fila"><span>Atendió:</span><span><?= e(nombreAtendio($venta)) ?></span></div>
        <?php if ($venta->id_cliente) { ?><div class="fila"><span>Cliente:</span><span><?= e($venta->cliente_nombre) ?></span></div><?php } ?>
        <hr>
        <div class="fila"><strong>DESCRIPCIÓN</strong><strong>IMPORTE</strong></div>
        <?php foreach ($venta->detalle as $d) { ?>
        <div class="art">
            <div><?= e($d->nombre) ?></div>
            <div class="fila det"><span><?= (int)$d->cantidad ?> x <?= dinero($d->precio) ?></span><span><?= dinero($d->importe) ?></span></div>
            <?php if ($d->descuento > 0) { ?>
            <div class="fila det oferta"><span>* <?= e($d->oferta) ?></span><span>-<?= dinero($d->descuento) ?></span></div>
            <?php } ?>
        </div>
        <?php } ?>
        <hr>
        <div class="fila"><span>No. de artículos:</span><span><?= (int)$venta->articulos ?></span></div>
        <?php if ($venta->descuento > 0) { ?>
        <div class="fila"><span>Importe:</span><span><?= dinero($bruto) ?></span></div>
        <div class="fila"><span>Descuentos:</span><span>-<?= dinero($venta->descuento) ?></span></div>
        <?php } ?>
        <div class="fila"><span>Subtotal:</span><span><?= dinero($venta->subtotal) ?></span></div>
        <div class="fila"><span>IVA 16%:</span><span><?= dinero($venta->iva) ?></span></div>
        <div class="fila total"><span>TOTAL:</span><span><?= dinero($venta->total) ?></span></div>
        <hr>
        <div class="fila"><span>Pago (<?= e($venta->metodo_pago) ?>):</span><span><?= dinero($venta->pago_con) ?></span></div>
        <div class="fila"><span>Cambio:</span><span><?= dinero($venta->cambio) ?></span></div>
        <?php if ($venta->descuento > 0) { ?><div class="centro ahorro">USTED AHORRÓ <?= dinero($venta->descuento) ?></div><?php } ?>
        <div class="qr"><?= svgQR(textoQRTicket($venta), 2, 'QR de validación del ticket') ?></div>
        <div class="centro pequeno">UUID: <?= e($venta->uuid) ?></div>
        <div class="centro pequeno sello">Sello: <?= e(substr((string)$venta->sello, 0, 32)) ?>…</div>
        <div class="centro gracias">¡GRACIAS POR SU COMPRA!</div>
        <div class="centro">Escanee el QR para ver los datos del ticket o validarlo en la tienda.</div>
    </article>
</div>
<?php include 'template/footer.php'; ?>
