<?php
// Recibe el carrito, registra la venta (con ofertas y XML sellado) y muestra el ticket.
// Personal de caja: el cliente es opcional; se liga leyendo su QR o se registra como cliente nuevo.
require_once 'model/sesion.php';
require_once 'model/conexion.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php');
    exit();
}
validarCSRF();

// un cajero dado de baja mientras tenía la sesión abierta ya no puede cobrar
$existe = $bd->prepare('SELECT COUNT(*) FROM usuarios WHERE id = ?');
$existe->execute(array($_SESSION['usuario']['id']));
if (!(int)$existe->fetchColumn()) {
    session_destroy();
    header('Location: login.php');
    exit();
}

$items = is_array($_POST['items'] ?? null) ? $_POST['items'] : array();
$clienteNuevo = null;
try {
    $idUsuario = $_SESSION['usuario']['id'];
    if (esCliente()) {
        // Autoservicio: el cliente paga con tarjeta y el ticket queda en su historial
        $metodo = 'tarjeta';
        $idCliente = $idUsuario;
    } else {
        $metodo = $_POST['metodo_pago'] ?? '';
        $idCliente = null;
        if (($_POST['cliente_nuevo'] ?? '') === '1') {
            // Cliente nuevo: se registra con esta compra y recibe su QR
            $clienteNuevo = array('nombre' => $_POST['nuevo_nombre'] ?? '', 'telefono' => $_POST['nuevo_telefono'] ?? '',
                                  'correo' => $_POST['nuevo_correo'] ?? '');
        } else {
            $codigo = trim($_POST['cliente'] ?? '');
            if ($codigo !== '') {
                $cliente = clientePorCodigo($bd, $codigo);
                if (!$cliente) {
                    throw new InvalidArgumentException('El QR / código de cliente no corresponde a ningún cliente registrado.');
                }
                $idCliente = (int)$cliente->id;
            }
        }
    }
    $idVenta = registrarVenta($bd, $idUsuario, $items, $metodo, $_POST['pago_con'] ?? 0, $idCliente, $clienteNuevo);
    header('Location: ticket.php?id=' . $idVenta . '&nuevo=1' . ($clienteNuevo !== null ? '&registrado=1' : ''));
} catch (InvalidArgumentException $ex) {
    $_SESSION['error_venta'] = $ex->getMessage();
    // la caja vuelve a cargar el carrito y los datos del cliente para corregir sin capturar todo otra vez
    $_SESSION['venta_previa'] = array(
        'items'   => array_filter($items, function ($c) { return ctype_digit((string)$c); }),
        'metodo'  => (string)($_POST['metodo_pago'] ?? ''),
        'pago_con' => (string)($_POST['pago_con'] ?? ''),
        'cliente' => (string)($_POST['cliente'] ?? ''),
        'nuevo'   => $clienteNuevo,
    );
    header('Location: index.php');
}
exit();
