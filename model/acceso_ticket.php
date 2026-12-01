<?php
// Carga el ticket de ?id= y revisa que quien lo pide pueda verlo:
// personal de caja, el cliente dueño del ticket, o quien trae el QR del cliente (?c=)
require_once __DIR__ . '/roles.php';
iniciarSesion();
require_once __DIR__ . '/conexion.php';

$tokenCliente = extraerCodigoCliente($_GET['c'] ?? '') ?? '';
$id = $_GET['id'] ?? '';
$venta = ctype_digit((string)$id) ? obtenerTicket($bd, (int)$id) : null;

if (!$venta || !puedeVerTicket($venta, $tokenCliente)) {
    if (!usuarioActual() && $tokenCliente === '') {
        header('Location: login.php');
        exit();
    }
    $venta = null;   // no existe o no es suyo: se responde igual para no revelar folios ajenos
}
// Parámetro para conservar el acceso por QR en los enlaces del ticket
$paramC = $tokenCliente !== '' ? '&c=' . rawurlencode($tokenCliente) : '';
