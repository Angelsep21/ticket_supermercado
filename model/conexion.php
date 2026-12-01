<?php
// Conexión PDO a la base de datos "supermercado"
date_default_timezone_set('America/Mexico_City');

define('TASA_IVA', 0.16);                       // los precios ya incluyen IVA
define('TIENDA_NOMBRE', 'SUPER MERCADO LA CANASTA');
define('TIENDA_RFC', 'SMC260101AB1');
define('TIENDA_DIRECCION', 'Av. Tecnológico 100, Col. Centro');
define('TIENDA_CIUDAD', 'Morelia, Mich. C.P. 58000');
define('TIENDA_TELEFONO', 'Tel. 443 000 0000');

// Datos de la BD, llave del sello y opciones: model/config.php (no se sube a GitHub; ver config.ejemplo.php).
// Las variables de entorno DB_HOST, DB_NAME, SELLO_CLAVE y APP_URL tienen prioridad (las pruebas usan DB_NAME).
$archivoConfig = __DIR__ . '/config.php';
if (!is_file($archivoConfig) && PHP_SAPI !== 'cli' && !in_array($_SERVER['REMOTE_ADDR'] ?? '', array('127.0.0.1', '::1'), true)) {
    // publicado sin configuración: no se arranca con la llave de ejemplo (cualquiera podría fabricar tickets)
    http_response_code(500);
    exit('Falta model/config.php: copia model/config.ejemplo.php como model/config.php y escribe tus datos.');
}
$config = array_merge(array(
    'db_host' => 'localhost', 'db_nombre' => 'supermercado', 'db_usuario' => 'root', 'db_password' => '',
    'clave_sello' => 'solo-para-desarrollo-local', 'url_publica' => '', 'mostrar_usuarios_prueba' => false,
), is_file($archivoConfig) ? (array)require $archivoConfig : array());

// Llave secreta con la que se sella el XML de cada ticket (HMAC-SHA256).
// Quien no la conoce no puede fabricar un ticket que pase la validación.
define('CLAVE_SELLO', getenv('SELLO_CLAVE') ?: $config['clave_sello']);

// Dirección pública del sistema para el único QR que sigue siendo enlace: el del PDF de la ficha
// (p. ej. http://192.168.1.50/ticket_supermercado). Los demás QR llevan texto y no la usan.
// Vacío = se toma de la petición actual.
define('URL_PUBLICA', getenv('APP_URL') ?: $config['url_publica']);

// Usuarios de prueba en la pantalla de inicio de sesión (solo en la computadora de desarrollo)
define('MOSTRAR_USUARIOS_PRUEBA', (bool)$config['mostrar_usuarios_prueba']);

$servidor   = getenv('DB_HOST') ?: $config['db_host'];
$usuario    = $config['db_usuario'];
$contrasena = $config['db_password'];
$nombre_bd  = getenv('DB_NAME') ?: $config['db_nombre'];

try {
    $bd = new PDO(
        'mysql:host=' . $servidor . ';dbname=' . $nombre_bd . ';charset=utf8mb4',
        $usuario,
        $contrasena,
        array(PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_OBJ)
    );
} catch (Exception $e) {
    http_response_code(500);
    // en internet no se muestran detalles del servidor de BD
    $local = PHP_SAPI === 'cli' || in_array($_SERVER['REMOTE_ADDR'] ?? '', array('127.0.0.1', '::1'), true);
    exit($local ? 'Problema con la conexión: ' . htmlspecialchars($e->getMessage())
                : 'No se pudo conectar a la base de datos. Revisa los datos de model/config.php.');
}

require_once __DIR__ . '/funciones.php';
