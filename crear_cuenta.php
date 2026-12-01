<?php
// Alta de cuenta de cliente (rol cliente). Al registrarse recibe su QR personal.
require_once 'model/roles.php';
iniciarSesion();
if (usuarioActual()) {
    header('Location: index.php');
    exit();
}
require_once 'model/conexion.php';

$errores = array();
$datos = array('nombre' => trim($_POST['nombre'] ?? ''), 'correo' => trim($_POST['correo'] ?? ''), 'telefono' => trim($_POST['telefono'] ?? ''));
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validarCSRF();
    $password = $_POST['password'] ?? '';
    if ($datos['nombre'] === '' || mb_strlen($datos['nombre']) > 100) $errores[] = 'Escribe tu nombre (máx. 100 caracteres).';
    if (!filter_var($datos['correo'], FILTER_VALIDATE_EMAIL)) $errores[] = 'Escribe un correo válido.';
    if ($datos['telefono'] !== '' && !preg_match('/^[0-9 +()-]{7,20}$/', $datos['telefono'])) $errores[] = 'El teléfono no es válido.';
    if (strlen($password) < 6) $errores[] = 'La contraseña debe tener al menos 6 caracteres.';
    if (!$errores) {
        try {
            $bd->prepare("INSERT INTO usuarios (nombre, correo, password, rol, telefono, codigo_cliente) VALUES (?, ?, ?, 'cliente', ?, ?)")
               ->execute(array($datos['nombre'], $datos['correo'], password_hash($password, PASSWORD_DEFAULT),
                               $datos['telefono'] ?: null, nuevoCodigoCliente()));
            session_regenerate_id(true);
            $_SESSION['usuario'] = array('id' => (int)$bd->lastInsertId(), 'nombre' => $datos['nombre'], 'rol' => 'cliente');
            header('Location: historial.php?msg=bienvenida');
            exit();
        } catch (PDOException $ex) {
            if ($ex->errorInfo[1] != 1062) throw $ex;
            $errores[] = 'Ya existe una cuenta con ese correo.';
        }
    }
}

$titulo = 'Crear cuenta';
$sinBarra = true;
include 'template/header.php';
?>
<section class="login">
    <div class="login-portada">
        <h1>Tu QR,<br>tus <em>tickets</em>.</h1>
        <p>Con tu cuenta compras escaneando el QR de cada producto y consultas tu historial de tickets mostrando tu código QR en caja.</p>
    </div>
    <form class="tarjeta login-form" method="post" autocomplete="off">
        <input type="hidden" name="csrf" value="<?= e(tokenCSRF()) ?>">
        <h2>Crear cuenta de cliente</h2>
        <?php foreach ($errores as $err) { ?><div class="aviso aviso-error" role="alert"><?= e($err) ?></div><?php } ?>
        <div class="campo"><label for="nombre">Nombre</label><input id="nombre" name="nombre" value="<?= e($datos['nombre']) ?>" required></div>
        <div class="campo"><label for="correo">Correo</label><input type="email" id="correo" name="correo" value="<?= e($datos['correo']) ?>" required></div>
        <div class="campo"><label for="telefono">Teléfono (opcional)</label><input id="telefono" name="telefono" value="<?= e($datos['telefono']) ?>" inputmode="tel"></div>
        <div class="campo"><label for="password">Contraseña</label><input type="password" id="password" name="password" minlength="6" required></div>
        <button class="btn btn-primario btn-bloque" type="submit">Crear cuenta</button>
        <div class="enlaces-login"><a href="login.php">Ya tengo cuenta</a></div>
    </form>
</section>
<?php include 'template/footer.php'; ?>
