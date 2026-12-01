<?php
// Validación de tickets: ¿auténtico o apócrifo?
//  - Lectura del QR impreso (cámara, imagen o texto): cualquiera puede validar, sin iniciar sesión.
//  - Archivo o texto XML del ticket.
//  - Personal: búsqueda por folio o validación de todos los tickets.
require_once 'model/roles.php';
iniciarSesion();
require_once 'model/conexion.php';

$resultado = null;
$origen = '';
$todos = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $xml = '';
    if (!empty($_FILES['archivo']['tmp_name']) && is_uploaded_file($_FILES['archivo']['tmp_name'])) {
        if ($_FILES['archivo']['size'] > 512 * 1024) {
            $resultado = resultadoValidacion(array(array(false, 'El archivo pesa más de 512 KB')), null, 'El archivo es demasiado grande para ser un ticket.');
        } else {
            $xml = file_get_contents($_FILES['archivo']['tmp_name']);
        }
    } else {
        $xml = (string)($_POST['xml'] ?? '');
    }
    if (!$resultado) {
        $resultado = validarXMLTicket($bd, $xml);
    }
    $origen = 'Archivo XML';
} elseif (isset($_GET['qr']) && trim($_GET['qr']) !== '') {
    $resultado = validarQRTicket($bd, $_GET['qr']);
    $origen = 'Lectura de QR';
} elseif (isset($_GET['id'])) {
    // se abrió directamente la URL del QR (por ejemplo con la cámara del celular)
    $resultado = validarQRTicket($bd, '?' . ($_SERVER['QUERY_STRING'] ?? ''));
    $origen = 'QR del ticket';
} elseif (esPersonal() && trim($_GET['folio'] ?? '') !== '') {
    $id = idDesdeFolio($_GET['folio']);
    $venta = $id ? obtenerTicket($bd, $id) : null;
    $resultado = $venta ? validarTicketBD($venta)
        : resultadoValidacion(array(array(false, 'El folio existe en la base de datos')), null, 'No existe un ticket con el folio ' . $_GET['folio'] . '.');
    $origen = 'Búsqueda por folio';
} elseif (esPersonal() && isset($_GET['todos'])) {
    $ids = $bd->query('SELECT id FROM ventas ORDER BY id DESC')->fetchAll(PDO::FETCH_COLUMN);
    $todos = array();
    foreach ($ids as $idVenta) {
        $todos[] = validarTicketBD(obtenerTicket($bd, (int)$idVenta));
    }
}

$titulo = 'Validar ticket';
$pagina = 'validar';
$librerias = array('qr');
include 'template/header.php';
?>
<div class="encabezado">
    <div>
        <span class="etiqueta">Detección de tickets apócrifos</span>
        <h1>Validar ticket</h1>
        <p>Cada ticket lleva un XML sellado con HMAC-SHA256. Si alguien cambia un precio, un total o fabrica el ticket, el sello ya no coincide y se marca como <strong>apócrifo</strong>.</p>
    </div>
</div>

<?php if ($resultado) {
    $v = $resultado['venta']; ?>
<section class="veredicto <?= $resultado['valido'] ? 'valido' : 'apocrifo' ?>" aria-live="polite" id="veredicto">
    <div class="veredicto-cabeza">
        <span class="veredicto-icono" aria-hidden="true"><?= $resultado['valido'] ? '✓' : '✕' ?></span>
        <div>
            <span class="etiqueta"><?= e($origen) ?></span>
            <h2><?= $resultado['valido'] ? 'Ticket AUTÉNTICO' : 'Ticket APÓCRIFO' ?></h2>
            <p><?= e($resultado['motivo']) ?></p>
        </div>
    </div>
    <?php if ($v) { ?>
    <dl class="datos-ticket">
        <div><dt>Folio</dt><dd class="mono"><?= folio($v->id) ?></dd></div>
        <div><dt>Fecha</dt><dd><?= date('d/m/Y H:i', strtotime($v->fecha)) ?></dd></div>
        <div><dt>Total registrado</dt><dd><?= dinero($v->total) ?></dd></div>
        <div><dt>Artículos</dt><dd><?= (int)$v->articulos ?></dd></div>
        <div><dt>UUID</dt><dd class="mono"><?= e($v->uuid) ?></dd></div>
    </dl>
    <?php } ?>
    <ul class="pruebas">
        <?php foreach ($resultado['pruebas'] as $p) { ?>
        <li class="<?= $p[0] ? 'ok' : 'mal' ?>"><span aria-hidden="true"><?= $p[0] ? '✓' : '✕' ?></span> <?= e($p[1]) ?><span class="sr"><?= $p[0] ? ' (correcto)' : ' (falla)' ?></span></li>
        <?php } ?>
    </ul>
    <?php if ($v && puedeVerTicket($v)) { ?><a class="btn btn-sm btn-fantasma" href="ticket.php?id=<?= $v->id ?>">Ver ticket</a><?php } ?>
</section>
<?php } ?>

<div class="paneles-validar">
    <section class="tarjeta panel">
        <h2>Leer QR del ticket</h2>
        <p>Usa la cámara, una foto del ticket o pega el texto del QR.</p>
        <form method="get" id="form-qr">
            <input type="hidden" name="qr" id="qr">
            <button type="button" class="btn btn-primario btn-bloque" data-escanear="qr" data-enviar
                    data-titulo="QR del ticket" data-ayuda="Escanea el código QR impreso en el ticket.">Escanear QR</button>
        </form>
    </section>

    <section class="tarjeta panel">
        <h2>Validar XML</h2>
        <p>Sube el archivo <span class="mono">.xml</span> del ticket o pega su contenido.</p>
        <form method="post" enctype="multipart/form-data">
            <div class="campo"><label for="archivo">Archivo XML</label><input type="file" id="archivo" name="archivo" accept=".xml,application/xml,text/xml"></div>
            <div class="campo"><label for="xml">…o pega el XML</label><textarea id="xml" name="xml" rows="4" spellcheck="false"></textarea></div>
            <button class="btn btn-bloque" type="submit">Validar XML</button>
        </form>
    </section>

    <?php if (esPersonal()) { ?>
    <section class="tarjeta panel">
        <h2>Buscar ticket</h2>
        <p>Valida un ticket por su folio o revisa todos los tickets de la base de datos.</p>
        <form method="get">
            <div class="campo"><label for="folio">Folio</label><input id="folio" name="folio" placeholder="T-000001" value="<?= e($_GET['folio'] ?? '') ?>"></div>
            <button class="btn btn-bloque" type="submit">Validar folio</button>
        </form>
        <a class="btn btn-fantasma btn-bloque" style="margin-top:8px" href="validar.php?todos=1#todos">Validar todos los tickets</a>
    </section>
    <?php } ?>
</div>

<?php if ($todos !== null) {
    $validos = count(array_filter($todos, function ($r) { return $r['valido']; })); ?>
<section id="todos" style="margin-top:28px">
    <div class="resumen">
        <div class="tarjeta"><span class="etiqueta">Tickets revisados</span><div class="valor"><?= count($todos) ?></div></div>
        <div class="tarjeta"><span class="etiqueta">Auténticos</span><div class="valor texto-ok"><?= $validos ?></div></div>
        <div class="tarjeta"><span class="etiqueta">Apócrifos / alterados</span><div class="valor texto-mal"><?= count($todos) - $validos ?></div></div>
    </div>
    <div class="tarjeta tabla-envoltura">
        <table>
            <thead><tr><th>Folio</th><th>Fecha</th><th class="num">Total</th><th>Estado</th><th>Detalle</th><th></th></tr></thead>
            <tbody>
            <?php if (!$todos) { ?><tr><td colspan="6" class="vacio-tabla">No hay tickets registrados.</td></tr><?php } ?>
            <?php foreach ($todos as $r) { $v = $r['venta']; ?>
                <tr>
                    <td class="mono"><strong><?= folio($v->id) ?></strong></td>
                    <td class="mono"><?= date('d/m/y H:i', strtotime($v->fecha)) ?></td>
                    <td class="num"><?= dinero($v->total) ?></td>
                    <td><span class="estado <?= $r['valido'] ? 'ok' : 'mal' ?>"><?= $r['valido'] ? '✓ Auténtico' : '✕ Apócrifo' ?></span></td>
                    <td class="tenue"><?= $r['valido'] ? 'Sello íntegro' : e($r['motivo']) ?></td>
                    <td><div class="acciones"><a class="btn btn-sm btn-fantasma" href="ticket.php?id=<?= $v->id ?>">Ver</a></div></td>
                </tr>
            <?php } ?>
            </tbody>
        </table>
    </div>
</section>
<?php } ?>
<?php include 'template/footer.php'; ?>
