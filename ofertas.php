<?php
// Configuración de ofertas (solo administrador): alta, edición, activar/desactivar y eliminación
require_once 'model/sesion.php';
requiereAdmin();
require_once 'model/conexion.php';

$vacia = (object)array('id' => '', 'nombre' => '', 'tipo' => 'porcentaje', 'valor' => '', 'lleva' => '', 'paga' => '',
                       'id_producto' => '', 'categoria' => '', 'fecha_inicio' => date('Y-m-d'), 'fecha_fin' => date('Y-m-d', strtotime('+30 days')), 'activo' => 1);
$oferta = $vacia;
$errores = array();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validarCSRF();
    $accion = $_POST['accion'] ?? '';
    $id = $_POST['id'] ?? '';

    if ($accion === 'eliminar' && ctype_digit((string)$id)) {
        $bd->prepare('DELETE FROM ofertas WHERE id = ?')->execute(array($id));
        header('Location: ofertas.php?msg=eliminada');
        exit();
    }
    if ($accion === 'alternar' && ctype_digit((string)$id)) {
        $bd->prepare('UPDATE ofertas SET activo = 1 - activo WHERE id = ?')->execute(array($id));
        header('Location: ofertas.php?msg=actualizada');
        exit();
    }
    if ($accion === 'guardar') {
        $alcance = $_POST['alcance'] ?? 'producto';
        $oferta = (object)array(
            'id' => $id,
            'nombre' => trim($_POST['nombre'] ?? ''),
            'tipo' => $_POST['tipo'] ?? '',
            'valor' => $_POST['valor'] ?? '',
            'lleva' => $_POST['lleva'] ?? '',
            'paga' => $_POST['paga'] ?? '',
            'id_producto' => $alcance === 'producto' ? ($_POST['id_producto'] ?? '') : '',
            'categoria' => $alcance === 'categoria' ? trim($_POST['categoria'] ?? '') : '',
            'fecha_inicio' => $_POST['fecha_inicio'] ?? '',
            'fecha_fin' => $_POST['fecha_fin'] ?? '',
            'activo' => isset($_POST['activo']) ? 1 : 0,
        );
        if ($oferta->nombre === '' || mb_strlen($oferta->nombre) > 80) $errores[] = 'Escribe el nombre de la oferta (máx. 80 caracteres).';
        if (!in_array($oferta->tipo, array('porcentaje', 'nxm', 'precio'), true)) $errores[] = 'Elige el tipo de oferta.';
        if ($oferta->tipo === 'porcentaje' && (!is_numeric($oferta->valor) || $oferta->valor <= 0 || $oferta->valor >= 100)) $errores[] = 'El porcentaje debe estar entre 1 y 99.';
        if ($oferta->tipo === 'precio' && (!is_numeric($oferta->valor) || $oferta->valor <= 0)) $errores[] = 'Escribe el precio especial.';
        if ($oferta->tipo === 'nxm' && (!ctype_digit((string)$oferta->lleva) || !ctype_digit((string)$oferta->paga)
                || (int)$oferta->paga < 1 || (int)$oferta->lleva <= (int)$oferta->paga)) $errores[] = 'En "lleva N paga M", N debe ser mayor que M y M al menos 1 (ej. 3x2).';
        if ($oferta->tipo === 'precio' && $alcance !== 'producto') $errores[] = 'El precio especial solo se puede aplicar a un producto.';
        if ($alcance === 'producto' && !ctype_digit((string)$oferta->id_producto)) $errores[] = 'Elige el producto.';
        if ($alcance === 'categoria' && $oferta->categoria === '') $errores[] = 'Elige la categoría.';
        $fi = DateTime::createFromFormat('Y-m-d', $oferta->fecha_inicio);
        $ff = DateTime::createFromFormat('Y-m-d', $oferta->fecha_fin);
        if (!$fi || !$ff || $ff < $fi) $errores[] = 'Revisa las fechas: la fecha final debe ser igual o posterior a la inicial.';
        if ($oferta->tipo === 'precio' && ctype_digit((string)$oferta->id_producto)) {
            $c = $bd->prepare('SELECT precio FROM productos WHERE id = ?');
            $c->execute(array($oferta->id_producto));
            $precio = $c->fetchColumn();
            if ($precio !== false && $oferta->valor >= $precio) $errores[] = 'El precio especial debe ser menor al precio normal (' . dinero($precio) . ').';
        }

        if (!$errores) {
            $datos = array($oferta->nombre, $oferta->tipo,
                $oferta->tipo === 'nxm' ? 0 : round($oferta->valor, 2),
                $oferta->tipo === 'nxm' ? (int)$oferta->lleva : null,
                $oferta->tipo === 'nxm' ? (int)$oferta->paga : null,
                $alcance === 'producto' ? (int)$oferta->id_producto : null,
                $alcance === 'categoria' ? $oferta->categoria : null,
                $oferta->fecha_inicio, $oferta->fecha_fin, $oferta->activo);
            if (ctype_digit((string)$oferta->id)) {
                $datos[] = $oferta->id;
                $bd->prepare('UPDATE ofertas SET nombre=?, tipo=?, valor=?, lleva=?, paga=?, id_producto=?, categoria=?, fecha_inicio=?, fecha_fin=?, activo=? WHERE id=?')->execute($datos);
                $msg = 'actualizada';
            } else {
                $bd->prepare('INSERT INTO ofertas (nombre, tipo, valor, lleva, paga, id_producto, categoria, fecha_inicio, fecha_fin, activo) VALUES (?,?,?,?,?,?,?,?,?,?)')->execute($datos);
                $msg = 'agregada';
            }
            header('Location: ofertas.php?msg=' . $msg);
            exit();
        }
    }
} elseif (ctype_digit((string)($_GET['editar'] ?? ''))) {
    $c = $bd->prepare('SELECT * FROM ofertas WHERE id = ?');
    $c->execute(array($_GET['editar']));
    $oferta = $c->fetch() ?: $vacia;
}

$ofertas = $bd->query("SELECT o.*, p.nombre AS producto, p.precio AS precio_producto,
        (SELECT COUNT(*) FROM venta_detalle d WHERE d.id_oferta = o.id) AS usos,
        (SELECT COALESCE(SUM(d.descuento),0) FROM venta_detalle d WHERE d.id_oferta = o.id) AS ahorro
        FROM ofertas o LEFT JOIN productos p ON p.id = o.id_producto ORDER BY o.activo DESC, o.fecha_fin DESC")->fetchAll();
$productos = $bd->query('SELECT id, nombre, precio FROM productos ORDER BY nombre')->fetchAll();
$categorias = $bd->query('SELECT DISTINCT categoria FROM productos ORDER BY categoria')->fetchAll(PDO::FETCH_COLUMN);
$hoy = date('Y-m-d');
$avisos = array('agregada' => 'Oferta agregada.', 'actualizada' => 'Oferta actualizada.', 'eliminada' => 'Oferta eliminada.');
$aviso = $avisos[$_GET['msg'] ?? ''] ?? null;
$alcanceActual = $oferta->categoria ? 'categoria' : 'producto';

$titulo = 'Ofertas';
$pagina = 'ofertas';
include 'template/header.php';
?>
<div class="encabezado">
    <div>
        <span class="etiqueta">Configuración de la caja</span>
        <h1>Ofertas</h1>
        <p>La caja aplica automáticamente la oferta vigente que más ahorra a cada producto (no se acumulan). El descuento queda en el ticket y en su XML.</p>
    </div>
</div>

<?php if ($aviso) { ?><div class="aviso aviso-ok"><?= e($aviso) ?></div><?php } ?>
<?php foreach ($errores as $err) { ?><div class="aviso aviso-error" role="alert"><?= e($err) ?></div><?php } ?>

<form class="tarjeta formulario" method="post" id="form-oferta" style="margin-bottom:24px">
    <input type="hidden" name="csrf" value="<?= e(tokenCSRF()) ?>">
    <input type="hidden" name="accion" value="guardar">
    <input type="hidden" name="id" value="<?= e($oferta->id) ?>">
    <div class="campo" style="grid-column:1/-1;margin-bottom:8px">
        <h2 style="font-size:22px"><?= $oferta->id ? 'Editar oferta #' . e($oferta->id) : 'Nueva oferta' ?></h2>
    </div>
    <div class="campo"><label for="nombre">Nombre</label>
        <input id="nombre" name="nombre" value="<?= e($oferta->nombre) ?>" placeholder="Ej. Agua 3x2" required></div>
    <div class="campo"><label for="tipo">Tipo</label>
        <select id="tipo" name="tipo">
            <option value="porcentaje" <?= $oferta->tipo === 'porcentaje' ? 'selected' : '' ?>>Porcentaje de descuento</option>
            <option value="nxm" <?= $oferta->tipo === 'nxm' ? 'selected' : '' ?>>Lleva N paga M (3x2, 2x1)</option>
            <option value="precio" <?= $oferta->tipo === 'precio' ? 'selected' : '' ?>>Precio especial</option>
        </select></div>
    <div class="campo" data-tipo="porcentaje precio"><label for="valor" id="etq-valor">Valor</label>
        <input id="valor" name="valor" type="number" step="0.01" min="0" value="<?= e($oferta->valor) ?>"></div>
    <div class="campo" data-tipo="nxm"><label for="lleva">Lleva</label>
        <input id="lleva" name="lleva" type="number" step="1" min="2" value="<?= e($oferta->lleva) ?>"></div>
    <div class="campo" data-tipo="nxm"><label for="paga">Paga</label>
        <input id="paga" name="paga" type="number" step="1" min="1" value="<?= e($oferta->paga) ?>"></div>
    <div class="campo"><label for="alcance">Aplica a</label>
        <select id="alcance" name="alcance">
            <option value="producto" <?= $alcanceActual === 'producto' ? 'selected' : '' ?>>Un producto</option>
            <option value="categoria" <?= $alcanceActual === 'categoria' ? 'selected' : '' ?>>Toda una categoría</option>
        </select></div>
    <div class="campo" data-alcance="producto"><label for="id_producto">Producto</label>
        <select id="id_producto" name="id_producto">
            <option value="">Elige…</option>
            <?php foreach ($productos as $p) { ?>
            <option value="<?= $p->id ?>" <?= (string)$oferta->id_producto === (string)$p->id ? 'selected' : '' ?>><?= e($p->nombre) ?> (<?= dinero($p->precio) ?>)</option>
            <?php } ?>
        </select></div>
    <div class="campo" data-alcance="categoria"><label for="categoria">Categoría</label>
        <select id="categoria" name="categoria">
            <option value="">Elige…</option>
            <?php foreach ($categorias as $cat) { ?>
            <option <?= $oferta->categoria === $cat ? 'selected' : '' ?>><?= e($cat) ?></option>
            <?php } ?>
        </select></div>
    <div class="campo"><label for="fecha_inicio">Desde</label>
        <input id="fecha_inicio" name="fecha_inicio" type="date" value="<?= e($oferta->fecha_inicio) ?>" required></div>
    <div class="campo"><label for="fecha_fin">Hasta</label>
        <input id="fecha_fin" name="fecha_fin" type="date" value="<?= e($oferta->fecha_fin) ?>" required></div>
    <div class="campo campo-check"><label><input type="checkbox" name="activo" value="1" <?= $oferta->activo ? 'checked' : '' ?>> Activa</label></div>
    <div class="botones">
        <button class="btn btn-verde" type="submit"><?= $oferta->id ? 'Guardar cambios' : 'Agregar oferta' ?></button>
        <?php if ($oferta->id) { ?><a class="btn btn-fantasma" href="ofertas.php">Cancelar</a><?php } ?>
    </div>
</form>

<div class="tarjeta tabla-envoltura">
    <table id="tabla-ofertas">
        <thead><tr><th>Oferta</th><th>Tipo</th><th>Aplica a</th><th>Vigencia</th><th>Estado</th><th class="num">Usos</th><th class="num">Ahorro dado</th><th></th></tr></thead>
        <tbody>
        <?php if (!$ofertas) { ?><tr><td colspan="8" class="vacio-tabla">No hay ofertas configuradas.</td></tr><?php } ?>
        <?php foreach ($ofertas as $o) {
            $vigente = $o->activo && $o->fecha_inicio <= $hoy && $o->fecha_fin >= $hoy; ?>
            <tr>
                <td><strong><?= e($o->nombre) ?></strong></td>
                <td><span class="oferta-chip"><?= e(textoOferta($o)) ?></span></td>
                <td><?= $o->id_producto ? e($o->producto) : 'Categoría ' . e($o->categoria) ?></td>
                <td class="mono"><?= date('d/m/y', strtotime($o->fecha_inicio)) ?> – <?= date('d/m/y', strtotime($o->fecha_fin)) ?></td>
                <td><span class="estado <?= $vigente ? 'ok' : 'apagado' ?>"><?= $vigente ? 'Vigente' : ($o->activo ? 'Fuera de fecha' : 'Desactivada') ?></span></td>
                <td class="num"><?= (int)$o->usos ?></td>
                <td class="num"><?= dinero($o->ahorro) ?></td>
                <td><div class="acciones">
                    <a class="btn btn-sm btn-fantasma" href="ofertas.php?editar=<?= $o->id ?>">Editar</a>
                    <form method="post">
                        <input type="hidden" name="csrf" value="<?= e(tokenCSRF()) ?>">
                        <input type="hidden" name="accion" value="alternar">
                        <input type="hidden" name="id" value="<?= $o->id ?>">
                        <button class="btn btn-sm btn-fantasma" type="submit"><?= $o->activo ? 'Desactivar' : 'Activar' ?></button>
                    </form>
                    <form method="post" onsubmit="return confirm(<?= e(json_encode('¿Eliminar la oferta ' . $o->nombre . '?', JSON_UNESCAPED_UNICODE)) ?>)">
                        <input type="hidden" name="csrf" value="<?= e(tokenCSRF()) ?>">
                        <input type="hidden" name="accion" value="eliminar">
                        <input type="hidden" name="id" value="<?= $o->id ?>">
                        <button class="btn btn-sm btn-peligro" type="submit">Eliminar</button>
                    </form>
                </div></td>
            </tr>
        <?php } ?>
        </tbody>
    </table>
</div>
<script>
// Muestra solo los campos que corresponden al tipo y al alcance elegidos
(function () {
    const tipo = document.getElementById('tipo');
    const alcance = document.getElementById('alcance');
    const etq = document.getElementById('etq-valor');
    function actualizar() {
        document.querySelectorAll('[data-tipo]').forEach((c) => { c.hidden = !c.dataset.tipo.split(' ').includes(tipo.value); });
        document.querySelectorAll('[data-alcance]').forEach((c) => { c.hidden = c.dataset.alcance !== alcance.value; });
        etq.textContent = tipo.value === 'precio' ? 'Precio especial ($)' : 'Descuento (%)';
        if (tipo.value === 'precio') alcance.value = 'producto';
        alcance.querySelector('[value=categoria]').disabled = tipo.value === 'precio';
    }
    tipo.addEventListener('change', actualizar);
    alcance.addEventListener('change', actualizar);
    actualizar();
})();
</script>
<?php include 'template/footer.php'; ?>
