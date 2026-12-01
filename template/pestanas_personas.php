<?php
// Pestañas de la sección de personas (administrador): clientes y perfiles de cajero.
// Antes de incluirlo se define $pestana = 'clientes' | 'cajeros'
$pestanas = array('clientes' => array('clientes.php', 'Clientes'), 'cajeros' => array('cajeros.php', 'Cajeros'));
?>
<nav class="pestanas" aria-label="Personas">
    <?php foreach ($pestanas as $clave => $p) { ?>
    <a href="<?= $p[0] ?>"<?= $pestana === $clave ? ' aria-current="page"' : '' ?>><?= e($p[1]) ?></a>
    <?php } ?>
</nav>
