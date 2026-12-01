<?php
session_start();
if (isset($_SESSION['usuario'])) {
    header('Location: index.php');
    exit();
}
require_once 'model/conexion.php';

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $correo = trim($_POST['correo'] ?? '');
    $password = $_POST['password'] ?? '';
    if ($correo === '' || $password === '') {
        $error = 'Escribe tu correo y tu contraseña.';
    } else {
        $c = $bd->prepare('SELECT * FROM usuarios WHERE correo = ?');
        $c->execute(array($correo));
        $u = $c->fetch();
        if ($u && password_verify($password, $u->password)) {
            session_regenerate_id(true);
            $_SESSION['usuario'] = array('id' => (int)$u->id, 'nombre' => $u->nombre, 'rol' => $u->rol);
            header('Location: index.php');
            exit();
        }
        $error = 'Correo o contraseña incorrectos.';
    }
}

$titulo = 'Iniciar sesión';
$sinBarra = true;
include 'template/header.php';
?>
<section class="login">
    <div class="login-portada">

        <h1>Del carrito<br>al <em>ticket</em><br>en segundos.</h1>
        <p>Registra la compra con ofertas, cobra en efectivo o con tarjeta y entrega un ticket con XML sellado y código QR para validar que no sea apócrifo.</p>
    </div>
    <form class="tarjeta login-form" method="post" autocomplete="off">
        <h2>Abrir caja</h2>
        <p style="color:var(--tinta-2);margin:0 0 20px">Inicia sesión para empezar a vender.</p>
        <?php if ($error) { ?><div class="aviso aviso-error" role="alert"><?= e($error) ?></div><?php } ?>
        <div class="campo">
            <label for="correo">Correo</label>
            <input type="email" id="correo" name="correo" value="<?= e($_POST['correo'] ?? '') ?>" required>
        </div>
        <div class="campo">
            <label for="password">Contraseña</label>
            <input type="password" id="password" name="password" required>
        </div>
        <button class="btn btn-primario btn-bloque" type="submit">Entrar</button>
        <?php if (MOSTRAR_USUARIOS_PRUEBA) { ?>
        <div class="ayuda">
            admin@super.com · admin  → administrador<br>
            cajero@super.com · cajero → cajero<br>
            cliente@super.com · cliente → cliente
        </div>
        <?php } ?>
        <div class="enlaces-login">
            <a href="crear_cuenta.php">Crear cuenta de cliente</a>
            <a href="validar.php">Validar un ticket</a>
        </div>
    </form>
</section>
<?php include 'template/footer.php'; ?>
