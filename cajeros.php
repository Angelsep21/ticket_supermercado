<?php
// Perfiles de cajero (solo administrador): alta, edición, cambio de contraseña y baja.
// Cada cajero entra con su correo y contraseña; sus ventas quedan a su nombre en el ticket.
require_once 'model/sesion.php';
requiereAdmin();
require_once 'model/conexion.php';

$vacio = (object)array('id' => '', 'nombre' => '', 'correo' => '', 'telefono' => '');
$cajero = $vacio;
$errores = array();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validarCSRF();
    $accion = $_POST['accion'] ?? '';
    $id = $_POST['id'] ?? '';

    if ($accion === 'eliminar' && ctype_digit((string)$id)) {
        try {
            $bd->prepare("DELETE FROM usuarios WHERE id = ? AND rol = 'cajero'")->execute(array($id));
            header('Location: cajeros.php?msg=eliminado');
        } catch (PDOException $ex) {
            // sus ventas guardan quién atendió: el cajero no se puede borrar
            header('Location: cajeros.php?msg=conventas');
        }
        exit();
    }
    if ($accion === 'guardar') {
        $cajero = (object)array('id' => $id, 'nombre' => trim($_POST['nombre'] ?? ''), 'correo' => trim($_POST['correo'] ?? ''), 'telefono' => trim($_POST['telefono'] ?? ''));
        $password = $_POST['password'] ?? '';
        $esNuevo = !ctype_digit((string)$cajero->id);
        if ($cajero->nombre === '' || mb_strlen($cajero->nombre) > 100) $errores[] = 'Escribe el nombre (máx. 100 caracteres).';
        if (!filter_var($cajero->correo, FILTER_VALIDATE_EMAIL) || strlen($cajero->correo) > 120) $errores[] = 'Escribe un correo válido (con él inicia sesión).';
        if ($cajero->telefono !== '' && !preg_match('/^[0-9 +()-]{7,20}$/', $cajero->telefono)) $errores[] = 'El teléfono no es válido.';
        if (($esNuevo || $password !== '') && strlen($password) < 6) $errores[] = 'La contraseña debe tener al menos 6 caracteres.';
        if (!$errores) {
            try {
                if ($esNuevo) {
                    $bd->prepare("INSERT INTO usuarios (nombre, correo, password, rol, telefono) VALUES (?, ?, ?, 'cajero', ?)")
                       ->execute(array($cajero->nombre, $cajero->correo, password_hash($password, PASSWORD_DEFAULT), $cajero->telefono ?: null));
                    $msg = 'agregado';
                } else {
                    $bd->prepare("UPDATE usuarios SET nombre = ?, correo = ?, telefono = ? WHERE id = ? AND rol = 'cajero'")
                       ->execute(array($cajero->nombre, $cajero->correo, $cajero->telefono ?: null, $cajero->id));
                    if ($password !== '') {
                        $bd->prepare("UPDATE usuarios SET password = ? WHERE id = ? AND rol = 'cajero'")->execute(array(password_hash($password, PASSWORD_DEFAULT), $cajero->id));
                    }
                    $msg = 'editado';
                }
                header('Location: cajeros.php?msg=' . $msg);
                exit();
            } catch (PDOException $ex) {
                if ($ex->errorInfo[1] != 1062) throw $ex;
                $errores[] = 'Ya existe una cuenta con ese correo.';
            }
        }
    }
} elseif (ctype_digit((string)($_GET['editar'] ?? ''))) {
    $c = $bd->prepare("SELECT * FROM usuarios WHERE id = ? AND rol = 'cajero'");
    $c->execute(array($_GET['editar']));
    $cajero = $c->fetch() ?: $vacio;
}

$q = trim($_GET['q'] ?? '');
$sql = "SELECT u.*, COUNT(v.id) AS tickets, COALESCE(SUM(v.total), 0) AS venta, MAX(v.fecha) AS ultima
        FROM usuarios u LEFT JOIN ventas v ON v.id_usuario = u.id WHERE u.rol = 'cajero'";
$params = array();
if ($q !== '') {
    $sql .= ' AND (u.nombre LIKE ? OR u.correo LIKE ? OR u.telefono LIKE ?)';
    $params = array("%$q%", "%$q%", "%$q%");
}
$c = $bd->prepare($sql . ' GROUP BY u.id ORDER BY u.nombre');
$c->execute($params);
$cajeros = $c->fetchAll();

$avisos = array('agregado' => array('ok', 'Cajero agregado. Ya puede iniciar sesión con su correo y contraseña.'),
                'editado' => array('ok', 'Cajero actualizado.'), 'eliminado' => array('ok', 'Cajero eliminado.'),
                'conventas' => array('error', 'No se puede eliminar: el cajero tiene ventas registradas. Cámbiale la contraseña para quitarle el acceso.'));
$aviso = $avisos[$_GET['msg'] ?? ''] ?? null;

$titulo = 'Cajeros';
$pagina = 'clientes';
include 'template/header.php';
?>
<div class="encabezado">
    <div>
        <span class="etiqueta">Registros</span>
        <h1>Cajeros</h1>
        <p><?= count($cajeros) ?> perfiles de cajero. Cada uno entra con su correo y contraseña a la caja; sus ventas quedan a su nombre.</p>
    </div>
</div>
<?php $pestana = 'cajeros'; include 'template/pestanas_personas.php'; ?>

<?php if ($aviso) { ?><div class="aviso aviso-<?= $aviso[0] ?>"><?= e($aviso[1]) ?></div><?php } ?>
<?php foreach ($errores as $err) { ?><div class="aviso aviso-error" role="alert"><?= e($err) ?></div><?php } ?>

<form class="tarjeta formulario" method="post" id="form-cajero" style="margin-bottom:24px" autocomplete="off">
    <input type="hidden" name="csrf" value="<?= e(tokenCSRF()) ?>">
    <input type="hidden" name="accion" value="guardar">
    <input type="hidden" name="id" value="<?= e($cajero->id) ?>">
    <div class="campo" style="grid-column:1/-1;margin-bottom:8px">
        <h2 style="font-size:22px"><?= $cajero->id ? 'Editar cajero #' . e($cajero->id) : 'Agregar cajero' ?></h2>
    </div>
    <div class="campo"><label for="nombre">Nombre</label><input id="nombre" name="nombre" maxlength="100" value="<?= e($cajero->nombre) ?>" required></div>
    <div class="campo"><label for="correo">Correo (inicia sesión con él)</label><input id="correo" type="email" name="correo" maxlength="120" value="<?= e($cajero->correo) ?>" required></div>
    <div class="campo"><label for="telefono">Teléfono (opcional)</label><input id="telefono" name="telefono" value="<?= e($cajero->telefono) ?>" inputmode="tel"></div>
    <div class="campo"><label for="password"><?= $cajero->id ? 'Nueva contraseña (opcional)' : 'Contraseña' ?></label>
        <input id="password" type="password" name="password" minlength="6" autocomplete="new-password" <?= $cajero->id ? '' : 'required' ?>></div>
    <div class="botones">
        <button class="btn btn-verde" type="submit"><?= $cajero->id ? 'Guardar cambios' : 'Agregar cajero' ?></button>
        <?php if ($cajero->id) { ?><a class="btn btn-fantasma" href="cajeros.php">Cancelar</a><?php } ?>
    </div>
</form>

<form method="get" class="filtros-linea" style="margin-bottom:14px">
    <input type="search" name="q" value="<?= e($q) ?>" placeholder="Buscar por nombre, correo o teléfono" aria-label="Buscar cajero">
    <button class="btn btn-sm" type="submit">Buscar</button>
    <?php if ($q !== '') { ?><a class="btn btn-sm btn-fantasma" href="cajeros.php">Quitar filtro</a><?php } ?>
</form>

<div class="tarjeta tabla-envoltura">
    <table id="tabla-cajeros">
        <thead><tr><th>Cajero</th><th>Teléfono</th><th class="num">Tickets cobrados</th><th class="num">Total vendido</th><th>Última venta</th><th>Alta</th><th></th></tr></thead>
        <tbody>
        <?php if (!$cajeros) { ?><tr><td colspan="7" class="vacio-tabla">No hay cajeros.</td></tr><?php } ?>
        <?php foreach ($cajeros as $cj) { ?>
            <tr>
                <td><strong><?= e($cj->nombre) ?></strong><br><span class="tenue pequeno"><?= e($cj->correo) ?></span></td>
                <td><?= e($cj->telefono ?: '—') ?></td>
                <td class="num"><?= (int)$cj->tickets ?></td>
                <td class="num"><?= dinero($cj->venta) ?></td>
                <td class="mono"><?= $cj->ultima ? date('d/m/y H:i', strtotime($cj->ultima)) : '—' ?></td>
                <td class="mono"><?= date('d/m/y', strtotime($cj->creado)) ?></td>
                <td><div class="acciones">
                    <a class="btn btn-sm btn-fantasma" href="cajeros.php?editar=<?= $cj->id ?>">Editar</a>
                    <form method="post" onsubmit="return confirm(<?= e(json_encode('¿Eliminar a ' . $cj->nombre . '?', JSON_UNESCAPED_UNICODE)) ?>)">
                        <input type="hidden" name="csrf" value="<?= e(tokenCSRF()) ?>"><input type="hidden" name="accion" value="eliminar"><input type="hidden" name="id" value="<?= $cj->id ?>">
                        <button class="btn btn-sm btn-peligro" type="submit">Eliminar</button>
                    </form>
                </div></td>
            </tr>
        <?php } ?>
        </tbody>
    </table>
</div>
<?php include 'template/footer.php'; ?>
