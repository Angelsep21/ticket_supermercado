<?php
// Búsqueda de registros por QR o por texto (administrador).
// Reconoce el QR de un producto, de la ficha o del historial de un cliente y el de un ticket.
require_once 'model/sesion.php';
requiereAdmin();
require_once 'model/conexion.php';

$q = trim($_GET['q'] ?? '');
$aviso = null;
$productos = $clientes = $tickets = array();

if ($q !== '') {
    // 1) ¿Es un QR conocido? -> ir directo al registro con la información completa.
    //    Los QR traen texto con la info básica (para el celular) y también se aceptan las URL anteriores.
    parse_str((string)parse_url($q, PHP_URL_QUERY), $params);
    $ruta = basename((string)parse_url($q, PHP_URL_PATH));
    if (($ruta === 'validar.php' && isset($params['id'])) || stripos($q, 'UUID:') !== false) {
        header('Location: validar.php?qr=' . rawurlencode($q));
        exit();
    }
    if ($ruta === 'registro.php' && in_array($params['tipo'] ?? '', array('producto', 'cliente'), true)) {
        header('Location: registro.php?' . http_build_query(array_intersect_key($params, array('tipo' => 1, 'id' => 1, 'codigo' => 1))));
        exit();
    }
    if (($idCliente = idClienteDeQR($q)) !== null) {
        header('Location: registro.php?tipo=cliente&id=' . $idCliente);
        exit();
    }
    $cliente = clientePorCodigo($bd, $q);
    if ($cliente) {
        header('Location: registro.php?tipo=cliente&id=' . $cliente->id);
        exit();
    }
    $codigo = extraerCodigoProducto($q);
    if ($codigo !== null) {
        $c = $bd->prepare('SELECT id FROM productos WHERE codigo_barras = ?');
        $c->execute(array($codigo));
        if ($id = $c->fetchColumn()) {
            header('Location: registro.php?tipo=producto&id=' . $id);
            exit();
        }
    }
    // 2) Búsqueda por texto
    $like = '%' . $q . '%';
    $c = $bd->prepare('SELECT * FROM productos WHERE nombre LIKE ? OR codigo_barras LIKE ? OR categoria LIKE ? ORDER BY nombre LIMIT 30');
    $c->execute(array($like, $like, $like));
    $productos = $c->fetchAll();
    $c = $bd->prepare("SELECT * FROM usuarios WHERE rol = 'cliente' AND (nombre LIKE ? OR correo LIKE ? OR telefono LIKE ?) ORDER BY nombre LIMIT 30");
    $c->execute(array($like, $like, $like));
    $clientes = $c->fetchAll();
    if ($idT = idDesdeFolio($q)) {
        $c = $bd->prepare('SELECT * FROM ventas WHERE id = ?');
        $c->execute(array($idT));
        $tickets = $c->fetchAll();
    }
    if (!$productos && !$clientes && !$tickets) {
        $aviso = 'No se encontró ningún registro para "' . $q . '".';
    }
}

$titulo = 'Buscar registro';
$pagina = 'buscar';
$librerias = array('qr');
include 'template/header.php';
?>
<div class="encabezado">
    <div>
        <span class="etiqueta">Registros</span>
        <h1>Buscar por QR</h1>
        <p>Escanea el QR de un producto, de un cliente o de un ticket para abrir su información y su dashboard, o escribe un nombre, código o folio.</p>
    </div>
</div>

<form method="get" class="buscador tarjeta">
    <input id="q" name="q" value="<?= e($q) ?>" placeholder="Nombre, código de barras, correo o folio" aria-label="Buscar">
    <button class="btn" type="submit">Buscar</button>
    <button class="btn btn-primario" type="button" data-escanear="q" data-enviar data-titulo="Buscar por QR"
            data-ayuda="Escanea el QR de un producto, de un cliente o de un ticket.">Escanear QR</button>
</form>

<?php if ($aviso) { ?><div class="aviso aviso-error" role="alert"><?= e($aviso) ?></div><?php } ?>

<?php if ($productos || $clientes || $tickets) { ?>
<div class="rejilla-tablas">
    <section class="tarjeta tabla-envoltura">
        <h2 class="titulo-tabla">Productos (<?= count($productos) ?>)</h2>
        <table><tbody>
        <?php if (!$productos) { ?><tr><td class="vacio-tabla">Sin coincidencias.</td></tr><?php } ?>
        <?php foreach ($productos as $p) { ?>
            <tr><td><a href="registro.php?tipo=producto&id=<?= $p->id ?>"><strong><?= e($p->nombre) ?></strong></a><br><span class="mono pequeno tenue"><?= e($p->codigo_barras) ?> · <?= e($p->categoria) ?></span></td>
                <td class="num"><?= dinero($p->precio) ?></td></tr>
        <?php } ?>
        </tbody></table>
    </section>
    <section class="tarjeta tabla-envoltura">
        <h2 class="titulo-tabla">Clientes (<?= count($clientes) ?>)</h2>
        <table><tbody>
        <?php if (!$clientes) { ?><tr><td class="vacio-tabla">Sin coincidencias.</td></tr><?php } ?>
        <?php foreach ($clientes as $c) { ?>
            <tr><td><a href="registro.php?tipo=cliente&id=<?= $c->id ?>"><strong><?= e($c->nombre) ?></strong></a><br><span class="pequeno tenue"><?= e($c->correo) ?></span></td></tr>
        <?php } ?>
        </tbody></table>
    </section>
    <?php if ($tickets) { ?>
    <section class="tarjeta tabla-envoltura">
        <h2 class="titulo-tabla">Tickets</h2>
        <table><tbody>
        <?php foreach ($tickets as $t) { ?>
            <tr><td><a href="ticket.php?id=<?= $t->id ?>"><strong class="mono"><?= folio($t->id) ?></strong></a></td><td><?= date('d/m/y H:i', strtotime($t->fecha)) ?></td><td class="num"><?= dinero($t->total) ?></td></tr>
        <?php } ?>
        </tbody></table>
    </section>
    <?php } ?>
</div>
<?php } ?>
<?php include 'template/footer.php'; ?>
