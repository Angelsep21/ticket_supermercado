<?php
// Pruebas unitarias de la lógica de venta, ofertas, XML sellado y validación de tickets apócrifos.
// Usan una BD aparte: supermercado_test
// Ejecutar:  C:\xampp\php\php.exe tests\test_unitarias.php
$raiz = dirname(__DIR__);

// 1) Crear la BD de prueba a partir de supermercado.sql
$sql = str_replace('`supermercado`', '`supermercado_test`', file_get_contents($raiz . '/supermercado.sql'));
$admin = new PDO('mysql:host=localhost;charset=utf8mb4', 'root', '', array(PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION));
$admin->exec('DROP DATABASE IF EXISTS supermercado_test');
$admin->exec($sql);

putenv('DB_NAME=supermercado_test');
require $raiz . '/model/conexion.php';
require_once $raiz . '/model/estadisticas.php';

$pasadas = 0; $fallidas = 0;
function prueba($nombre, $condicion) {
    global $pasadas, $fallidas;
    if ($condicion) { $pasadas++; echo "  [OK]    $nombre\n"; }
    else            { $fallidas++; echo "  [FALLA] $nombre\n"; }
}
function lanza($fn, $texto) {
    try { $fn(); return false; } catch (InvalidArgumentException $e) { return stripos($e->getMessage(), $texto) !== false; }
}
function stock($bd, $id) { return (int)$bd->query("SELECT stock FROM productos WHERE id = $id")->fetchColumn(); }

echo "== Funciones de formato ==\n";
prueba('folio(15) = T-000015', folio(15) === 'T-000015');
prueba('idDesdeFolio("T-000015") = 15', idDesdeFolio('T-000015') === 15 && idDesdeFolio('abc') === null);
prueba('dinero(1234.5) = $1,234.50', dinero(1234.5) === '$1,234.50');
$d = desgloseIVA(116);
prueba('desgloseIVA(116) = 100 + 16', $d['subtotal'] == 100 && $d['iva'] == 16 && $d['total'] == 116);
$d = desgloseIVA(99.99);
prueba('subtotal + IVA = total (99.99)', abs($d['subtotal'] + $d['iva'] - 99.99) < 0.001);

echo "== Venta en efectivo (sin ofertas: pan y huevo) ==\n";
$antesHuevo = stock($bd, 6); $antesPan = stock($bd, 4);
$id = registrarVenta($bd, 1, array('6' => '2', '4' => '1'), 'efectivo', '200');
$v = obtenerTicket($bd, $id);
prueba('se crea la venta', $v !== null);
prueba('total = 2 x 64.00 + 46.00 = 174.00', $v->total == 174.00 && $v->descuento == 0);
prueba('subtotal + IVA = total', abs($v->subtotal + $v->iva - $v->total) < 0.001);
prueba('cambio = 200 - 174 = 26.00', $v->cambio == 26.00);
prueba('3 artículos', (int)$v->articulos === 3);
prueba('2 renglones de detalle', count($v->detalle) === 2);
prueba('stock de huevo baja en 2', stock($bd, 6) === $antesHuevo - 2);
prueba('stock de pan baja en 1', stock($bd, 4) === $antesPan - 1);

echo "== Venta con tarjeta ==\n";
$id = registrarVenta($bd, 2, array('10' => '3'), 'tarjeta', '0');
$v = obtenerTicket($bd, $id);
prueba('pago con tarjeta = total exacto', $v->pago_con == $v->total && $v->cambio == 0);
prueba('cajero en el ticket', $v->cajero === 'Caja 01');

echo "== Validaciones (no deben registrar nada) ==\n";
$ventasAntes = (int)$bd->query('SELECT COUNT(*) FROM ventas')->fetchColumn();
$stockAntes = stock($bd, 3);
prueba('carrito vacío', lanza(function () use ($bd) { registrarVenta($bd, 1, array(), 'efectivo', 100); }, 'vacío'));
prueba('pago insuficiente', lanza(function () use ($bd) { registrarVenta($bd, 1, array('3' => 1), 'efectivo', 10); }, 'no cubre'));
prueba('stock insuficiente', lanza(function () use ($bd) { registrarVenta($bd, 1, array('3' => 9999), 'efectivo', 999999); }, 'Stock insuficiente'));
prueba('cantidad cero', lanza(function () use ($bd) { registrarVenta($bd, 1, array('3' => 0), 'efectivo', 100); }, 'cantidad'));
prueba('cantidad negativa', lanza(function () use ($bd) { registrarVenta($bd, 1, array('3' => -2), 'efectivo', 100); }, 'cantidad'));
prueba('producto inexistente', lanza(function () use ($bd) { registrarVenta($bd, 1, array('9999' => 1), 'efectivo', 100); }, 'ya no existe'));
prueba('método de pago inválido', lanza(function () use ($bd) { registrarVenta($bd, 1, array('3' => 1), 'cheque', 100); }, 'Método'));
prueba('no se registraron ventas fallidas', (int)$bd->query('SELECT COUNT(*) FROM ventas')->fetchColumn() === $ventasAntes);
prueba('el stock no cambió (rollback)', stock($bd, 3) === $stockAntes);

echo "== Ofertas ==\n";
$of = function ($tipo, $valor, $l = null, $p = null) { return (object)array('tipo' => $tipo, 'valor' => $valor, 'lleva' => $l, 'paga' => $p); };
prueba('10% de 2 x 28.50 = 5.70', descuentoOferta($of('porcentaje', 10), 28.50, 2) == 5.70);
prueba('3x2 con 3 piezas de 14.50 = 14.50', descuentoOferta($of('nxm', 0, 3, 2), 14.50, 3) == 14.50);
prueba('3x2 con 5 piezas: solo un grupo', descuentoOferta($of('nxm', 0, 3, 2), 14.50, 5) == 14.50);
prueba('3x2 con 2 piezas: sin descuento', descuentoOferta($of('nxm', 0, 3, 2), 14.50, 2) == 0);
prueba('precio especial 59 en 69 x 2 = 20', descuentoOferta($of('precio', 59), 69, 2) == 20);
prueba('precio especial mayor al normal no descuenta', descuentoOferta($of('precio', 80), 69, 1) == 0);
list($d, $o) = mejorOferta(array($of('porcentaje', 10), $of('nxm', 0, 2, 1)), 10, 2);
prueba('se elige la oferta que más ahorra (2x1 > 10%)', $d == 10 && $o->tipo === 'nxm');
// ofertas de ejemplo de la BD: 3 aguas (3x2) + 2 leches (Lácteos -10%)
$id = registrarVenta($bd, 1, array('11' => '3', '1' => '2'), 'efectivo', '200');
$v = obtenerTicket($bd, $id);
prueba('descuento total = 14.50 + 5.70 = 20.20', $v->descuento == 20.20);
prueba('total = 43.50 + 57.00 - 20.20 = 80.30', $v->total == 80.30);
prueba('la oferta queda en el renglón', strpos($v->detalle[0]->oferta . $v->detalle[1]->oferta, '3x2') !== false);
prueba('oferta fuera de fecha no se aplica', count(ofertasVigentes($bd, '2030-01-01')) === 0);

echo "== XML sellado y validación de apócrifos ==\n";
prueba('la venta tiene UUID, XML y sello', preg_match('/^[0-9a-f-]{36}$/', $v->uuid) && strlen($v->sello) === 64 && strpos($v->xml, '<Ticket') !== false);
prueba('ticket recién emitido es auténtico', validarTicketBD($v)['valido']);
prueba('su XML es auténtico', validarXMLTicket($bd, $v->xml)['valido']);
prueba('XML con total alterado es apócrifo', !validarXMLTicket($bd, str_replace('Total="80.30"', 'Total="8.30"', $v->xml))['valido']);
prueba('XML con cantidad alterada es apócrifo', !validarXMLTicket($bd, preg_replace('/Cantidad="3"/', 'Cantidad="30"', $v->xml, 1))['valido']);
prueba('XML con UUID inventado es apócrifo', !validarXMLTicket($bd, str_replace($v->uuid, '11111111-2222-4333-8444-555555555555', $v->xml))['valido']);
prueba('texto que no es XML es apócrifo', !validarXMLTicket($bd, 'hola')['valido']);
prueba('QR original es auténtico', validarQRTicket($bd, textoQRTicket($v))['valido']);
prueba('QR leído sin saltos de línea es auténtico', validarQRTicket($bd, str_replace("\n", '', textoQRTicket($v)))['valido']);
prueba('QR con total cambiado es apócrifo', !validarQRTicket($bd, str_replace('Total: $80.30', 'Total: $8.30', textoQRTicket($v)))['valido']);
prueba('QR con sello cambiado es apócrifo', !validarQRTicket($bd, str_replace('Sello: ' . substr($v->sello, -8), 'Sello: 00000000', textoQRTicket($v)))['valido']);
prueba('QR con UUID inexistente es apócrifo', !validarQRTicket($bd, 'http://x/validar.php?id=11111111-2222-4333-8444-555555555555&fo=T-000001&tt=1.00&fe=abcdabcd')['valido']);
$urlAnterior = 'http://x/validar.php?id=' . $v->uuid . '&fo=' . folio($v->id) . '&tt=' . n2($v->total) . '&fe=' . substr($v->sello, -8);
prueba('QR anterior con URL sigue siendo auténtico', validarQRTicket($bd, $urlAnterior)['valido']);
$bd->exec("UPDATE ventas SET total = 1 WHERE id = $id");
prueba('venta alterada en la BD es apócrifa', !validarTicketBD(obtenerTicket($bd, $id))['valido']);

echo "== Clientes ==\n";
$cli = clientePorCodigo($bd, 'http://x/historial.php?c=944fea4c47c357f33f949882d47dd21e');
prueba('el QR del cliente se reconoce', $cli && $cli->correo === 'cliente@super.com');
prueba('código inválido no encuentra cliente', clientePorCodigo($bd, '123') === null);
$id = registrarVenta($bd, $cli->id, array('4' => '1'), 'tarjeta', 0, $cli->id);
$v = obtenerTicket($bd, $id);
prueba('venta de autoservicio ligada al cliente', (int)$v->id_cliente === (int)$cli->id && nombreAtendio($v) === 'Autoservicio');
echo "== Cliente nuevo registrado en caja al pagar ==\n";
$clientesAntes = (int)$bd->query("SELECT COUNT(*) FROM usuarios WHERE rol = 'cliente'")->fetchColumn();
$id = registrarVenta($bd, 2, array('4' => '1'), 'tarjeta', 0, null, array('nombre' => 'Juan Pérez', 'telefono' => '443 555 0101', 'correo' => ''));
$v = obtenerTicket($bd, $id);
$nuevo = $bd->query('SELECT * FROM usuarios WHERE id = ' . (int)$v->id_cliente)->fetch();
prueba('la venta queda ligada al cliente nuevo', $nuevo && $nuevo->nombre === 'Juan Pérez' && $v->cliente_nombre === 'Juan Pérez');
prueba('el cliente nuevo es rol cliente, sin correo y con su QR', $nuevo->rol === 'cliente' && $nuevo->correo === null && preg_match('/^[0-9a-f]{32}$/', $nuevo->codigo_cliente));
prueba('su QR lo reconoce en la siguiente compra', ($c = clientePorCodigo($bd, textoQRCliente($nuevo))) && (int)$c->id === (int)$nuevo->id);
prueba('su contraseña aleatoria no permite entrar vacío', !password_verify('', $nuevo->password));
prueba('el QR de su ficha no muestra correo vacío', strpos(textoQRFichaCliente($nuevo), 'Correo:') === false);
prueba('teléfono repetido: pide escanear su QR', lanza(function () use ($bd) {
    registrarVenta($bd, 2, array('4' => '1'), 'tarjeta', 0, null, array('nombre' => 'Otro', 'telefono' => '4435550101', 'correo' => ''));
}, 'Escanea su QR'));
prueba('correo repetido: pide escanear su QR', lanza(function () use ($bd) {
    registrarVenta($bd, 2, array('4' => '1'), 'tarjeta', 0, null, array('nombre' => 'Otra', 'telefono' => '', 'correo' => 'cliente@super.com'));
}, 'Escanea el QR'));
prueba('cliente nuevo sin nombre se rechaza', lanza(function () use ($bd) {
    registrarVenta($bd, 2, array('4' => '1'), 'tarjeta', 0, null, array('nombre' => '  ', 'telefono' => '', 'correo' => ''));
}, 'nombre'));
prueba('correo inválido se rechaza', lanza(function () use ($bd) {
    registrarVenta($bd, 2, array('4' => '1'), 'tarjeta', 0, null, array('nombre' => 'Ana', 'telefono' => '', 'correo' => 'ana@'));
}, 'correo'));
prueba('si el pago no alcanza, el cliente nuevo no se registra', lanza(function () use ($bd) {
    registrarVenta($bd, 2, array('4' => '1'), 'efectivo', 1, null, array('nombre' => 'Sin Dinero', 'telefono' => '', 'correo' => ''));
}, 'no cubre') && !$bd->query("SELECT COUNT(*) FROM usuarios WHERE nombre = 'Sin Dinero'")->fetchColumn());
prueba('solo se agregó un cliente en total', (int)$bd->query("SELECT COUNT(*) FROM usuarios WHERE rol = 'cliente'")->fetchColumn() === $clientesAntes + 1);
prueba('extraerCodigoProducto lee la URL del QR anterior', extraerCodigoProducto('http://x/registro.php?tipo=producto&codigo=7501055300075') === '7501055300075');

echo "== Código QR (texto legible sin internet) ==\n";
$v = obtenerTicket($bd, 1);
$m = matrizQR(textoQRTicket($v));
prueba('la matriz QR es cuadrada', count($m) > 20 && strlen($m[0]) === count($m));
$t = textoQRTicket($v);
prueba('el QR del ticket trae folio, total y UUID en texto', strpos($t, 'Ticket: T-000001') !== false && strpos($t, 'Total: ' . dinero($v->total)) !== false && strpos($t, 'UUID: ' . $v->uuid) !== false);
prueba('el QR del ticket no es una URL', stripos($t, 'http') === false);
$p = obtenerProducto($bd, 1);
$t = textoQRProducto($p);
prueba('el QR del producto trae nombre y precio', strpos($t, $p->nombre) !== false && strpos($t, dinero($p->precio)) !== false);
prueba('la caja reconoce el código del QR del producto', extraerCodigoProducto($t) === $p->codigo_barras);
prueba('…también sin saltos de línea', extraerCodigoProducto(str_replace("\n", '', $t)) === $p->codigo_barras);
$t = textoQRCliente($cli);
prueba('el QR personal trae el nombre del cliente', strpos($t, $cli->nombre) !== false);
prueba('el QR personal se reconoce en caja', ($c = clientePorCodigo($bd, str_replace("\n", '', $t))) && (int)$c->id === (int)$cli->id);
prueba('el QR de la ficha del cliente da su número', idClienteDeQR(str_replace("\n", '', textoQRFichaCliente($cli))) === (int)$cli->id);
prueba('el QR de la ficha no trae el código secreto', strpos(textoQRFichaCliente($cli), $cli->codigo_cliente) === false);

$admin->exec('DROP DATABASE IF EXISTS supermercado_test');
echo "\nResultado: $pasadas pasadas, $fallidas fallidas\n";
exit($fallidas ? 1 : 0);
