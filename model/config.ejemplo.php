<?php
// Configuración del sistema. Copia este archivo como model/config.php y pon tus datos.
// model/config.php NO se sube a GitHub (está en .gitignore): ahí van la llave y las contraseñas.
return array(
    // Base de datos MySQL. En XAMPP: localhost / root / sin contraseña.
    // En el hosting: los datos que te da el panel (servidor, usuario, contraseña y nombre de la BD).
    'db_host'     => 'localhost',
    'db_nombre'   => 'supermercado',
    'db_usuario'  => 'root',
    'db_password' => '',

    // Llave secreta con la que se sella cada ticket (HMAC-SHA256). Quien la conoce puede fabricar
    // tickets que pasen la validación: usa una larga y aleatoria y no la compartas.
    // Si la cambias, los tickets sellados con la anterior se marcan como apócrifos.
    'clave_sello' => 'CAMBIA-ESTA-LLAVE-por-una-larga-y-aleatoria',

    // Dirección pública del sistema (solo la usa el QR que descarga el PDF de una ficha).
    // Vacío = se toma de la petición actual.
    'url_publica' => '',

    // Mostrar los usuarios de prueba en la pantalla de inicio de sesión.
    // Solo para trabajar en tu computadora; en internet déjalo en false.
    'mostrar_usuarios_prueba' => false,
);
