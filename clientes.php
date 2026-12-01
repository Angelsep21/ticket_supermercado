<?php
// CRUD de clientes (solo administrador). Cada cliente tiene su QR personal (historial de tickets)
// y su ficha con QR, gráficas y PDF.
require_once 'model/sesion.php';
requiereAdmin();
require_once 'model/conexion.php';

$vacio = (object)array('id' => '', 'nombre' => '', 'correo' => '', 'telefono' => '');
$cliente = $vacio;
$errores = array();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validarCSRF();
    $accion = $_POST['accion'] ?? '';
    $id = $_POST['id'] ?? '';

    if ($accion === 'eliminar' && ctype_digit((string)$id)) {
        try {
            $bd->prepare("DELETE FROM usuarios WHERE id = ? AND rol = 'cliente'")->execute(array($id));
            header('Location: clientes.php?msg=eliminado');
        } catch (PDOException $ex) {
            // compras de autoservicio: el cliente es quien "atendió" la venta y no se puede borrar
            header('Location: clientes.php?msg=conventas');
        }
        exit();
    }
    if ($accion === 'nuevoqr' && ctype_digit((string)$id)) {
        $bd->prepare("UPDATE usuarios SET codigo_cliente = ? WHERE id = ? AND rol = 'cliente'")->execute(array(nuevoCodigoCliente(), $id));
        header('Location: clientes.php?msg=qr');
        exit();
    }
    if ($accion === 'guardar') {
        $cliente = (object)array('id' => $id, 'nombre' => trim($_POST['nombre'] ?? ''), 'correo' => trim($_POST['correo'] ?? ''), 'telefono' => trim($_POST['telefono'] ?? ''));
        $password = $_POST['password'] ?? '';
        $esNuevo = !ctype_digit((string)$cliente->id);
        // El correo y la contraseña son opcionales: sin ellos el cliente solo usa su QR en caja
        // (como los que se registran al pagar). Para iniciar sesión necesita ambos.
        if ($cliente->nombre === '' || mb_strlen($cliente->nombre) > 100) $errores[] = 'Escribe el nombre (máx. 100 caracteres).';
        if ($cliente->correo !== '' && !filter_var($cliente->correo, FILTER_VALIDATE_EMAIL)) $errores[] = 'El correo no es válido.';
        if ($cliente->telefono !== '' && !preg_match('/^[0-9 +()-]{7,20}$/', $cliente->telefono)) $errores[] = 'El teléfono no es válido.';
        if ($password !== '' && strlen($password) < 6) $errores[] = 'La contraseña debe tener al menos 6 caracteres.';
        if ($password !== '' && $cliente->correo === '') $errores[] = 'Para darle contraseña escribe también su correo (con él inicia sesión).';
        if (!$errores) {
            try {
                if ($esNuevo) {
                    $bd->prepare("INSERT INTO usuarios (nombre, correo, password, rol, telefono, codigo_cliente) VALUES (?, ?, ?, 'cliente', ?, ?)")
                       ->execute(array($cliente->nombre, $cliente->correo ?: null, password_hash($password !== '' ? $password : bin2hex(random_bytes(16)), PASSWORD_DEFAULT),
                                       $cliente->telefono ?: null, nuevoCodigoCliente()));
                    $msg = 'agregado';
                } else {
                    $bd->prepare("UPDATE usuarios SET nombre = ?, correo = ?, telefono = ? WHERE id = ? AND rol = 'cliente'")
                       ->execute(array($cliente->nombre, $cliente->correo ?: null, $cliente->telefono ?: null, $cliente->id));
                    if ($password !== '') {
                        $bd->prepare("UPDATE usuarios SET password = ? WHERE id = ? AND rol = 'cliente'")->execute(array(password_hash($password, PASSWORD_DEFAULT), $cliente->id));
                    }
                    $msg = 'editado';
                }
                header('Location: clientes.php?msg=' . $msg);
                exit();
            } catch (PDOException $ex) {
                if ($ex->errorInfo[1] != 1062) throw $ex;
                $errores[] = 'Ya existe una cuenta con ese correo.';
            }
        }
    }
} elseif (ctype_digit((string)($_GET['editar'] ?? ''))) {
    $c = $bd->prepare("SELECT * FROM usuarios WHERE id = ? AND rol = 'cliente'");
    $c->execute(array($_GET['editar']));
    $cliente = $c->fetch() ?: $vacio;
}

$q = trim($_GET['q'] ?? '');
$sql = "SELECT u.*, COUNT(v.id) AS tickets, COALESCE(SUM(v.total), 0) AS venta, MAX(v.fecha) AS ultima
        FROM usuarios u LEFT JOIN ventas v ON v.id_cliente = u.id WHERE u.rol = 'cliente'";
$params = array();
if ($q !== '') {
    $sql .= ' AND (u.nombre LIKE ? OR u.correo LIKE ? OR u.telefono LIKE ?)';
    $params = array("%$q%", "%$q%", "%$q%");
}
$c = $bd->prepare($sql . ' GROUP BY u.id ORDER BY u.nombre');
$c->execute($params);
$clientes = $c->fetchAll();

$avisos = array('agregado' => array('ok', 'Cliente agregado con su QR.'), 'editado' => array('ok', 'Cliente actualizado.'),
                'eliminado' => array('ok', 'Cliente eliminado.'), 'qr' => array('ok', 'Se generó un QR nuevo; el anterior ya no funciona.'),
                'conventas' => array('error', 'No se puede eliminar: el cliente tiene compras de autoservicio registradas.'));
$aviso = $avisos[$_GET['msg'] ?? ''] ?? null;

$titulo = 'Clientes';
$pagina = 'clientes';
include 'template/header.php';
?>
<div class="encabezado">
    <div>
        <span class="etiqueta">Registros</span>
        <h1>Clientes</h1>
        <p><?= count($clientes) ?> clientes. Cada uno tiene un QR para consultar su historial de tickets y una ficha con gráficas y PDF. También se registran en caja al pagar.</p>
    </div>
    <div class="botones-linea">
        <a class="btn btn-primario" href="registro_pdf.php?tipo=cliente&todos=1" target="_blank">PDF de todos los clientes</a>
    </div>
</div>
<?php $pestana = 'clientes'; include 'template/pestanas_personas.php'; ?>

<?php if ($aviso) { ?><div class="aviso aviso-<?= $aviso[0] ?>"><?= e($aviso[1]) ?></div><?php } ?>
<?php foreach ($errores as $err) { ?><div class="aviso aviso-error" role="alert"><?= e($err) ?></div><?php } ?>

<form class="tarjeta formulario" method="post" id="form-cliente" style="margin-bottom:24px" autocomplete="off">
    <input type="hidden" name="csrf" value="<?= e(tokenCSRF()) ?>">
    <input type="hidden" name="accion" value="guardar">
    <input type="hidden" name="id" value="<?= e($cliente->id) ?>">
    <div class="campo" style="grid-column:1/-1;margin-bottom:8px">
        <h2 style="font-size:22px"><?= $cliente->id ? 'Editar cliente #' . e($cliente->id) : 'Agregar cliente' ?></h2>
    </div>
    <div class="campo"><label for="nombre">Nombre</label><input id="nombre" name="nombre" value="<?= e($cliente->nombre) ?>" required></div>
    <div class="campo"><label for="correo">Correo (para iniciar sesión)</label><input id="correo" type="email" name="correo" value="<?= e($cliente->correo) ?>"></div>
    <div class="campo"><label for="telefono">Teléfono</label><input id="telefono" name="telefono" value="<?= e($cliente->telefono) ?>" inputmode="tel"></div>
    <div class="campo"><label for="password"><?= $cliente->id ? 'Nueva contraseña (opcional)' : 'Contraseña (opcional)' ?></label>
        <input id="password" type="password" name="password" minlength="6" autocomplete="new-password"></div>
    <div class="botones">
        <button class="btn btn-verde" type="submit"><?= $cliente->id ? 'Guardar cambios' : 'Agregar cliente' ?></button>
        <?php if ($cliente->id) { ?><a class="btn btn-fantasma" href="clientes.php">Cancelar</a><?php } ?>
    </div>
</form>

<form method="get" class="filtros-linea" style="margin-bottom:14px">
    <input type="search" name="q" value="<?= e($q) ?>" placeholder="Buscar por nombre, correo o teléfono" aria-label="Buscar cliente">
    <button class="btn btn-sm" type="submit">Buscar</button>
    <?php if ($q !== '') { ?><a class="btn btn-sm btn-fantasma" href="clientes.php">Quitar filtro</a><?php } ?>
</form>

<div class="tarjeta tabla-envoltura">
    <table id="tabla-clientes">
        <thead><tr><th>QR</th><th>Cliente</th><th>Teléfono</th><th class="num">Tickets</th><th class="num">Compras</th><th>Última compra</th><th></th></tr></thead>
        <tbody>
        <?php if (!$clientes) { ?><tr><td colspan="7" class="vacio-tabla">No hay clientes.</td></tr><?php } ?>
        <?php foreach ($clientes as $cl) { ?>
            <tr>
                <td><a class="qr-celda" href="registro.php?tipo=cliente&id=<?= $cl->id ?>" title="Abrir ficha"><?= svgQR(textoQRFichaCliente($cl), 1, 'QR de la ficha de ' . $cl->nombre) ?></a></td>
                <td><strong><?= e($cl->nombre) ?></strong><br><span class="tenue pequeno"><?= e($cl->correo ?: 'Sin correo · solo QR') ?></span></td>
                <td><?= e($cl->telefono ?: '—') ?></td>
                <td class="num"><?= (int)$cl->tickets ?></td>
                <td class="num"><?= dinero($cl->venta) ?></td>
                <td class="mono"><?= $cl->ultima ? date('d/m/y', strtotime($cl->ultima)) : '—' ?></td>
                <td><div class="acciones">
                    <a class="btn btn-sm btn-primario" href="registro.php?tipo=cliente&id=<?= $cl->id ?>">Ficha</a>
                    <a class="btn btn-sm btn-fantasma" href="registro_pdf.php?tipo=cliente&id=<?= $cl->id ?>" target="_blank">PDF</a>
                    <?php if ($cl->codigo_cliente) { ?><a class="btn btn-sm btn-fantasma" href="historial.php?c=<?= e($cl->codigo_cliente) ?>">Historial</a><?php } ?>
                    <a class="btn btn-sm btn-fantasma" href="clientes.php?editar=<?= $cl->id ?>">Editar</a>
                    <form method="post" onsubmit="return confirm('¿Generar un QR nuevo? El anterior dejará de funcionar.')">
                        <input type="hidden" name="csrf" value="<?= e(tokenCSRF()) ?>"><input type="hidden" name="accion" value="nuevoqr"><input type="hidden" name="id" value="<?= $cl->id ?>">
                        <button class="btn btn-sm btn-fantasma" type="submit">Nuevo QR</button>
                    </form>
                    <form method="post" onsubmit="return confirm(<?= e(json_encode('¿Eliminar a ' . $cl->nombre . '?', JSON_UNESCAPED_UNICODE)) ?>)">
                        <input type="hidden" name="csrf" value="<?= e(tokenCSRF()) ?>"><input type="hidden" name="accion" value="eliminar"><input type="hidden" name="id" value="<?= $cl->id ?>">
                        <button class="btn btn-sm btn-peligro" type="submit">Eliminar</button>
                    </form>
                </div></td>
            </tr>
        <?php } ?>
        </tbody>
    </table>
</div>
<?php include 'template/footer.php'; ?>
