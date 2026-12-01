<?php
// Actualiza una BD "supermercado" de la versión 2 a la versión 3:
//   - usuarios.correo acepta NULL: clientes registrados en caja al pagar, sin correo (solo usan su QR)
// Se puede ejecutar varias veces. Si la BD aún es de la versión 1, ejecuta antes migrar_v2.php.
// Ejecutar:  C:\xampp\php\php.exe instalar\migrar_v3.php
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Ejecuta este script desde la línea de comandos.');
}
require __DIR__ . '/../model/conexion.php';

$nombreBD = $bd->query('SELECT DATABASE()')->fetchColumn();
echo "Migrando BD '$nombreBD' a la versión 3\n";

$c = $bd->prepare("SELECT IS_NULLABLE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'usuarios' AND COLUMN_NAME = 'correo'");
$c->execute(array($nombreBD));
if ($c->fetchColumn() === 'NO') {
    $bd->exec('ALTER TABLE usuarios MODIFY correo varchar(120) DEFAULT NULL');
    echo "  - usuarios.correo ahora es opcional\n";
} else {
    echo "  - usuarios.correo ya era opcional\n";
}
echo "Listo.\n";
