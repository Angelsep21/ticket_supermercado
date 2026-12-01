<?php
// Sesión y roles: admin, cajero (personal de caja) y cliente
function iniciarSesion() {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
}

function usuarioActual() {
    return $_SESSION['usuario'] ?? null;
}

function rolActual() {
    return $_SESSION['usuario']['rol'] ?? '';
}

function esAdmin() {
    return rolActual() === 'admin';
}

// admin o cajero: personal que cobra y consulta todos los tickets
function esPersonal() {
    return in_array(rolActual(), array('admin', 'cajero'), true);
}

function esCliente() {
    return rolActual() === 'cliente';
}

function requiereRol(...$roles) {
    if (!in_array(rolActual(), $roles, true)) {
        header('Location: ' . (rolActual() === '' ? 'login.php' : 'index.php?msg=sinpermiso'));
        exit();
    }
}

function requiereAdmin() {
    requiereRol('admin');
}

function requierePersonal() {
    requiereRol('admin', 'cajero');
}
