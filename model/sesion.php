<?php
// Protege la página: sin sesión regresa al login
require_once __DIR__ . '/roles.php';
iniciarSesion();
if (!usuarioActual()) {
    header('Location: login.php');
    exit();
}
