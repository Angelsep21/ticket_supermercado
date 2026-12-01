<?php
// Mi cuenta: cualquier usuario con sesión (administrador, cajero o cliente) cambia su contraseña.
// Al publicar el sistema en internet, lo primero es cambiar las contraseñas de los usuarios de prueba.
require_once 'model/sesion.php';
require_once 'model/conexion.php';

$c = $bd->prepare('SELECT * FROM usuarios WHERE id = ?');
$c->execute(array($_SESSION['usuario']['id']));
$yo = $c->fetch();
if (!$yo) {
    session_destroy();
    header('Location: login.php');
    exit();
}

$errores = array();
$listo = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validarCSRF();
    $actual = $_POST['actual'] ?? '';
    $nueva = $_POST['nueva'] ?? '';
    if (!password_verify($actual, $yo->password)) $errores[] = 'La contraseña actual no es correcta.';
    if (strlen($nueva) < 8) $errores[] = 'La nueva contraseña debe tener al menos 8 caracteres.';
    if ($nueva !== ($_POST['confirmar'] ?? '')) $errores[] = 'La confirmación no coincide con la nueva contraseña.';
    if ($nueva !== '' && hash_equals($actual, $nueva)) $errores[] = 'La nueva contraseña debe ser distinta de la actual.';
    if (!$errores) {
        $bd->prepare('UPDATE usuarios SET password = ? WHERE id = ?')->execute(array(password_hash($nueva, PASSWORD_DEFAULT), $yo->id));
        session_regenerate_id(true);
        $listo = true;
    }
}

$titulo = 'Mi cuenta';
$pagina = 'cuenta';
include 'template/header.php';
?>
<div class="encabezado">
    <div>
        <span class="etiqueta">Mi cuenta</span>
        <h1><?= e($yo->nombre) ?></h1>
        <p><?= e($yo->correo ?: 'Sin correo') ?> · <?= e($yo->rol) ?></p>
    </div>
</div>

<?php if ($listo) { ?><div class="aviso aviso-ok">Contraseña actualizada. Úsala la próxima vez que inicies sesión.</div><?php } ?>
<?php foreach ($errores as $err) { ?><div class="aviso aviso-error" role="alert"><?= e($err) ?></div><?php } ?>

<form class="tarjeta formulario" method="post" style="max-width:760px">
    <input type="hidden" name="csrf" value="<?= e(tokenCSRF()) ?>">
    <div class="campo" style="grid-column:1/-1;margin-bottom:8px"><h2 style="font-size:22px">Cambiar contraseña</h2></div>
    <div class="campo"><label for="actual">Contraseña actual</label><input id="actual" type="password" name="actual" autocomplete="current-password" required></div>
    <div class="campo"><label for="nueva">Nueva contraseña (mín. 8)</label><input id="nueva" type="password" name="nueva" minlength="8" autocomplete="new-password" required></div>
    <div class="campo"><label for="confirmar">Confirmar nueva contraseña</label><input id="confirmar" type="password" name="confirmar" minlength="8" autocomplete="new-password" required></div>
    <div class="botones"><button class="btn btn-verde" type="submit">Guardar contraseña</button></div>
</form>
<?php include 'template/footer.php'; ?>
