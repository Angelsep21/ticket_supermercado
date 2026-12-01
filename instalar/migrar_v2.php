<?php
// Actualiza una BD "supermercado" de la versión 1 a la versión 2 sin perder las ventas.
//   - rol cliente, teléfono y código QR del cliente en usuarios
//   - tabla ofertas (con ofertas de ejemplo)
//   - uuid, cliente, descuento, XML y sello en ventas
//   - categoría, descuento y oferta en venta_detalle
//   - genera y sella el XML de los tickets que ya existían
// Se puede ejecutar varias veces: solo agrega lo que falta.
// Ejecutar:  C:\xampp\php\php.exe instalar\migrar_v2.php
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Ejecuta este script desde la línea de comandos.');
}
require __DIR__ . '/../model/conexion.php';

$nombreBD = $bd->query('SELECT DATABASE()')->fetchColumn();

function existeColumna(PDO $bd, $bdNombre, $tabla, $columna) {
    $c = $bd->prepare('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND COLUMN_NAME = ?');
    $c->execute(array($bdNombre, $tabla, $columna));
    return (int)$c->fetchColumn() > 0;
}
function existeTabla(PDO $bd, $bdNombre, $tabla) {
    $c = $bd->prepare('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?');
    $c->execute(array($bdNombre, $tabla));
    return (int)$c->fetchColumn() > 0;
}
function existeRestriccion(PDO $bd, $bdNombre, $nombre) {
    $c = $bd->prepare('SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA = ? AND CONSTRAINT_NAME = ?');
    $c->execute(array($bdNombre, $nombre));
    return (int)$c->fetchColumn() > 0;
}
function paso($texto) { echo "  - $texto\n"; }

echo "Migrando BD '$nombreBD' a la versión 2\n";

// ---------- usuarios ----------
$bd->exec("ALTER TABLE usuarios MODIFY rol enum('admin','cajero','cliente') NOT NULL DEFAULT 'cajero'");
paso('usuarios.rol acepta "cliente"');
$columnas = array(
    array('usuarios', 'telefono', "ALTER TABLE usuarios ADD telefono varchar(20) DEFAULT NULL AFTER rol"),
    array('usuarios', 'codigo_cliente', "ALTER TABLE usuarios ADD codigo_cliente char(32) DEFAULT NULL AFTER telefono, ADD UNIQUE KEY codigo_cliente (codigo_cliente)"),
    array('usuarios', 'creado', "ALTER TABLE usuarios ADD creado datetime NOT NULL DEFAULT current_timestamp() AFTER codigo_cliente"),
    array('ventas', 'uuid', "ALTER TABLE ventas ADD uuid char(36) DEFAULT NULL AFTER id, ADD UNIQUE KEY uuid (uuid)"),
    array('ventas', 'id_cliente', "ALTER TABLE ventas ADD id_cliente int(11) DEFAULT NULL AFTER id_usuario, ADD KEY id_cliente (id_cliente)"),
    array('ventas', 'descuento', "ALTER TABLE ventas ADD descuento decimal(10,2) NOT NULL DEFAULT 0 AFTER subtotal"),
    array('ventas', 'xml', "ALTER TABLE ventas ADD xml mediumtext DEFAULT NULL"),
    array('ventas', 'sello', "ALTER TABLE ventas ADD sello char(64) DEFAULT NULL"),
    array('venta_detalle', 'categoria', "ALTER TABLE venta_detalle ADD categoria varchar(40) DEFAULT NULL AFTER nombre"),
    array('venta_detalle', 'descuento', "ALTER TABLE venta_detalle ADD descuento decimal(10,2) NOT NULL DEFAULT 0 AFTER importe"),
    array('venta_detalle', 'id_oferta', "ALTER TABLE venta_detalle ADD id_oferta int(11) DEFAULT NULL AFTER descuento"),
    array('venta_detalle', 'oferta', "ALTER TABLE venta_detalle ADD oferta varchar(120) DEFAULT NULL AFTER id_oferta"),
);
foreach ($columnas as $col) {
    if (!existeColumna($bd, $nombreBD, $col[0], $col[1])) {
        $bd->exec($col[2]);
        paso("columna {$col[0]}.{$col[1]} agregada");
    }
}
if (!existeRestriccion($bd, $nombreBD, 'fk_venta_cliente')) {
    $bd->exec('ALTER TABLE ventas ADD CONSTRAINT fk_venta_cliente FOREIGN KEY (id_cliente) REFERENCES usuarios (id) ON DELETE SET NULL');
    paso('llave foránea ventas.id_cliente');
}

// ---------- ofertas ----------
if (!existeTabla($bd, $nombreBD, 'ofertas')) {
    $bd->exec("CREATE TABLE ofertas (
        id int(11) NOT NULL AUTO_INCREMENT,
        nombre varchar(80) NOT NULL,
        tipo enum('porcentaje','nxm','precio') NOT NULL,
        valor decimal(10,2) NOT NULL DEFAULT 0,
        lleva int(11) DEFAULT NULL,
        paga int(11) DEFAULT NULL,
        id_producto int(11) DEFAULT NULL,
        categoria varchar(40) DEFAULT NULL,
        fecha_inicio date NOT NULL,
        fecha_fin date NOT NULL,
        activo tinyint(1) NOT NULL DEFAULT 1,
        PRIMARY KEY (id),
        KEY id_producto (id_producto),
        CONSTRAINT fk_oferta_producto FOREIGN KEY (id_producto) REFERENCES productos (id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    paso('tabla ofertas creada');
}
if ((int)$bd->query('SELECT COUNT(*) FROM ofertas')->fetchColumn() === 0) {
    $idAgua = $bd->query("SELECT id FROM productos WHERE codigo_barras = '7501086801046'")->fetchColumn() ?: null;
    $idAguacate = $bd->query("SELECT id FROM productos WHERE codigo_barras = '2000000000035'")->fetchColumn() ?: null;
    $ins = $bd->prepare('INSERT INTO ofertas (nombre, tipo, valor, lleva, paga, id_producto, categoria, fecha_inicio, fecha_fin) VALUES (?,?,?,?,?,?,?,?,?)');
    if ($idAgua) $ins->execute(array('Agua 3x2', 'nxm', 0, 3, 2, $idAgua, null, '2026-01-01', '2027-12-31'));
    $ins->execute(array('Martes de limpieza -15%', 'porcentaje', 15, null, null, null, 'Limpieza', '2026-01-01', '2027-12-31'));
    if ($idAguacate) $ins->execute(array('Aguacate a precio especial', 'precio', 59, null, null, $idAguacate, null, '2026-01-01', '2027-12-31'));
    $ins->execute(array('Lácteos -10%', 'porcentaje', 10, null, null, null, 'Lácteos', '2026-01-01', '2027-12-31'));
    paso('ofertas de ejemplo');
}

// ---------- cliente de prueba ----------
$bd->prepare("INSERT IGNORE INTO usuarios (nombre, correo, password, rol, telefono, codigo_cliente) VALUES (?,?,?,?,?,?)")
   ->execute(array('María López', 'cliente@super.com', '$2y$10$BHdU7Gm1ziP/yebegjBfFuOvLze3jXXpwvmPBXuCYHQIJaVu3xeHC',
                   'cliente', '443 123 4567', '944fea4c47c357f33f949882d47dd21e'));
// clientes sin código QR
foreach ($bd->query("SELECT id FROM usuarios WHERE rol = 'cliente' AND codigo_cliente IS NULL")->fetchAll(PDO::FETCH_COLUMN) as $idC) {
    $bd->prepare('UPDATE usuarios SET codigo_cliente = ? WHERE id = ?')->execute(array(nuevoCodigoCliente(), $idC));
}
paso('cliente de prueba cliente@super.com / cliente');

// ---------- datos históricos ----------
$n = $bd->exec('UPDATE venta_detalle d JOIN productos p ON p.id = d.id_producto SET d.categoria = p.categoria WHERE d.categoria IS NULL');
paso("categoría copiada a $n renglones de venta");

$sinSello = $bd->query('SELECT id FROM ventas WHERE xml IS NULL OR sello IS NULL OR uuid IS NULL ORDER BY id')->fetchAll(PDO::FETCH_COLUMN);
foreach ($sinSello as $idVenta) {
    $bd->beginTransaction();
    $bd->prepare('UPDATE ventas SET uuid = COALESCE(uuid, ?) WHERE id = ?')->execute(array(generarUUID(), $idVenta));
    sellarVenta($bd, (int)$idVenta);
    $bd->commit();
}
paso(count($sinSello) . ' ticket(s) anteriores sellados con su XML');

echo "Listo.\n";
