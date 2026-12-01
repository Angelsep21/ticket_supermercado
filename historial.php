<?php
// Historial de tickets de un cliente.
//  - historial.php?c=<código>  : se abre al escanear el QR del cliente (no requiere sesión)
//  - cliente con sesión        : su propio historial y su QR
//  - personal de caja          : escanea el QR del cliente para ver su historial
require_once 'model/roles.php';
iniciarSesion();
require_once 'model/conexion.php';

$token = extraerCodigoCliente($_GET['c'] ?? '');
$cliente = null;
if ($token !== null) {
    $cliente = clientePorCodigo($bd, $token);
} elseif (esCliente()) {
    $c = $bd->prepare('SELECT * FROM usuarios WHERE id = ?');
    $c->execute(array($_SESSION['usuario']['id']));
    $cliente = $c->fetch() ?: null;
    if ($cliente && empty($cliente->codigo_cliente)) {   // cuentas antiguas sin QR
        $cliente->codigo_cliente = nuevoCodigoCliente();
        $bd->prepare('UPDATE usuarios SET codigo_cliente = ? WHERE id = ?')->execute(array($cliente->codigo_cliente, $cliente->id));
    }
} elseif (!usuarioActual()) {
    header('Location: login.php');
    exit();
}

$ventas = array();
if ($cliente) {
    $c = $bd->prepare("SELECT v.*, u.nombre AS cajero, u.rol AS rol_atendio FROM ventas v JOIN usuarios u ON u.id = v.id_usuario
                       WHERE v.id_cliente = ? ORDER BY v.id DESC");
    $c->execute(array($cliente->id));
    $ventas = $c->fetchAll();
}
$gastado = array_sum(array_map(function ($v) { return $v->total; }, $ventas));
$ahorro = array_sum(array_map(function ($v) { return $v->descuento; }, $ventas));
$paramC = $token !== null ? '&c=' . rawurlencode($token) : '';
$propio = $cliente && esCliente() && (int)$cliente->id === (int)$_SESSION['usuario']['id'];

$titulo = $cliente ? 'Historial de ' . $cliente->nombre : 'Historial de cliente';
$pagina = 'historial';
$librerias = array('qr');
include 'template/header.php';
?>
<div class="encabezado">
    <div>
        <span class="etiqueta">Historial de tickets</span>
        <h1><?= $cliente ? e($cliente->nombre) : 'Buscar cliente' ?></h1>
        <p><?= $cliente ? 'Todas las compras asociadas al QR de este cliente.' : 'Escanea el QR de la cuenta del cliente para ver sus tickets.' ?></p>
    </div>
    <?php if (esPersonal()) { ?>
    <form method="get" class="filtros-linea">
        <input id="c" name="c" placeholder="Código o QR del cliente" aria-label="Código del cliente" autocomplete="off">
        <button type="button" class="btn btn-primario" data-escanear="c" data-enviar data-titulo="QR del cliente">Escanear QR</button>
    </form>
    <?php } ?>
</div>

<?php if (($_GET['msg'] ?? '') === 'bienvenida') { ?><div class="aviso aviso-ok">¡Cuenta creada! Muestra este QR en caja para que tus compras queden en tu historial.</div><?php } ?>
<?php if ($token !== null && !$cliente) { ?><div class="aviso aviso-error" role="alert">El QR no corresponde a ningún cliente registrado.</div><?php } ?>
<?php if (isset($_GET['c']) && $token === null) { ?><div class="aviso aviso-error" role="alert">El código leído no es un QR de cliente.</div><?php } ?>

<?php if ($cliente) { ?>
<div class="historial">
    <aside class="tarjeta credencial">
        <span class="etiqueta">QR de cliente</span>
        <div class="qr-grande"><?= svgQR(textoQRCliente($cliente), 2, 'QR del cliente ' . $cliente->nombre) ?></div>
        <strong><?= e($cliente->nombre) ?></strong>
        <?php if ($cliente->correo) { ?><span class="tenue"><?= e($cliente->correo) ?></span><?php } ?>
        <?php if ($propio) { ?>
        <p class="tenue pequeno">Muéstralo en caja para acumular tus tickets. Quien escanee este QR puede ver tu historial; no lo compartas.</p>
        <?php } ?>
        <?php if ($propio || esPersonal()) { ?>
        <button class="btn btn-sm btn-fantasma no-imprimir" type="button" onclick="window.print()">Imprimir credencial</button>
        <?php } ?>
    </aside>
    <section>
        <div class="resumen">
            <div class="tarjeta"><span class="etiqueta">Compras</span><div class="valor"><?= count($ventas) ?></div></div>
            <div class="tarjeta destacado"><span class="etiqueta">Total gastado</span><div class="valor"><?= dinero($gastado) ?></div></div>
            <div class="tarjeta"><span class="etiqueta">Ahorro en ofertas</span><div class="valor"><?= dinero($ahorro) ?></div></div>
        </div>
        <div class="tarjeta tabla-envoltura">
            <table>
                <thead><tr><th>Folio</th><th>Fecha</th><th>Atendió</th><th class="num">Art.</th><th class="num">Ahorro</th><th class="num">Total</th><th></th></tr></thead>
                <tbody>
                <?php if (!$ventas) { ?><tr><td colspan="7" class="vacio-tabla">Aún no hay compras con este QR.</td></tr><?php } ?>
                <?php foreach ($ventas as $v) { ?>
                    <tr>
                        <td class="mono"><strong><?= folio($v->id) ?></strong></td>
                        <td class="mono"><?= date('d/m/y H:i', strtotime($v->fecha)) ?></td>
                        <td><?= e(nombreAtendio($v)) ?></td>
                        <td class="num"><?= (int)$v->articulos ?></td>
                        <td class="num"><?= $v->descuento > 0 ? dinero($v->descuento) : '<span class="tenue">—</span>' ?></td>
                        <td class="num"><strong><?= dinero($v->total) ?></strong></td>
                        <td><div class="acciones">
                            <a class="btn btn-sm btn-fantasma" href="ticket.php?id=<?= $v->id . $paramC ?>">Ver</a>
                            <a class="btn btn-sm btn-primario" href="ticket_pdf.php?id=<?= $v->id . $paramC ?>" target="_blank">PDF</a>
                            <a class="btn btn-sm btn-fantasma" href="ticket_xml.php?id=<?= $v->id . $paramC ?>">XML</a>
                        </div></td>
                    </tr>
                <?php } ?>
                </tbody>
            </table>
        </div>
    </section>
</div>
<?php } ?>
<?php include 'template/footer.php'; ?>
