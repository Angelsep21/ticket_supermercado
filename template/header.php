<?php
// Encabezado común. Antes de incluirlo se puede definir $titulo y $pagina
// $librerias: arreglo con 'qr' (lector de QR por cámara) y/o 'graficas' (Chart.js)
$titulo = $titulo ?? 'Ticket Supermercado';
$pagina = $pagina ?? '';
$librerias = $librerias ?? array();

if (esAdmin()) {
    $menu = array('caja' => array('index.php', 'Caja'), 'dashboard' => array('dashboard.php', 'Dashboard'),
                  'productos' => array('productos.php', 'Productos'), 'ofertas' => array('ofertas.php', 'Ofertas'),
                  'clientes' => array('clientes.php', 'Clientes'), 'ventas' => array('ventas.php', 'Tickets'),
                  'validar' => array('validar.php', 'Validar'), 'buscar' => array('buscar.php', 'Buscar QR'));
} elseif (esPersonal()) {
    $menu = array('caja' => array('index.php', 'Caja'), 'ventas' => array('ventas.php', 'Tickets'),
                  'historial' => array('historial.php', 'Historial cliente'), 'validar' => array('validar.php', 'Validar'));
} elseif (esCliente()) {
    $menu = array('caja' => array('index.php', 'Comprar'), 'historial' => array('historial.php', 'Mis tickets'),
                  'validar' => array('validar.php', 'Validar ticket'));
} else {
    $menu = array();
}
?>
<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($titulo) ?> · La Canasta</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:opsz,wght@12..96,400;12..96,600;12..96,800&family=IBM+Plex+Mono:wght@400;500;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="css/estilos.css?v=5">
    <?php if (in_array('qr', $librerias, true)) { ?>
    <script src="https://unpkg.com/html5-qrcode@2.3.8/html5-qrcode.min.js" defer></script>
    <script src="js/escaner.js" defer></script>
    <?php } ?>
    <?php if (in_array('graficas', $librerias, true)) { ?>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.4.1/chart.umd.min.js" defer></script>
    <script src="js/graficas.js" defer></script>
    <?php } ?>
</head>
<body>
<?php if (usuarioActual()) { ?>
<header class="barra">
    <a class="marca" href="index.php" aria-label="Inicio">
        <span class="marca-sello">LC</span>
        <span class="marca-texto">La Canasta<small>punto de venta</small></span>
    </a>
    <nav class="menu">
        <?php foreach ($menu as $clave => $m) { ?>
        <a href="<?= $m[0] ?>" class="<?= $pagina === $clave ? 'activo' : '' ?>"><?= e($m[1]) ?></a>
        <?php } ?>
    </nav>
    <div class="usuario">
        <a class="usuario-nombre" href="cuenta.php" title="Mi cuenta: cambiar contraseña"><?= e($_SESSION['usuario']['nombre']) ?></a>
        <span class="chip chip-<?= e($_SESSION['usuario']['rol']) ?>"><?= e($_SESSION['usuario']['rol']) ?></span>
        <a class="btn btn-fantasma btn-sm" href="logout.php">Salir</a>
    </div>
</header>
<?php } elseif (empty($sinBarra)) { ?>
<header class="barra">
    <a class="marca" href="login.php" aria-label="Inicio">
        <span class="marca-sello">LC</span>
        <span class="marca-texto">La Canasta<small>punto de venta</small></span>
    </a>
    <nav class="menu"></nav>
    <div class="usuario"><a class="btn btn-fantasma btn-sm" href="login.php">Iniciar sesión</a></div>
</header>
<?php } ?>
<main class="contenido">
