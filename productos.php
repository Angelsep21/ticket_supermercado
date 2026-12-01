<?php
// Catálogo de productos (solo administrador): alta, edición y eliminación
require_once 'model/sesion.php';
requiereAdmin();
require_once 'model/conexion.php';

$errores = array();
$producto = (object)array('id' => '', 'codigo_barras' => '', 'nombre' => '', 'categoria' => '', 'precio' => '', 'stock' => '');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    validarCSRF();
    $accion = $_POST['accion'] ?? '';

    if ($accion === 'eliminar' && ctype_digit((string)($_POST['id'] ?? ''))) {
        $bd->prepare('DELETE FROM productos WHERE id = ?')->execute(array($_POST['id']));
        header('Location: productos.php?msg=eliminado');
        exit();
    }

    if ($accion === 'guardar') {
        $producto = (object)array(
            'id'            => $_POST['id'] ?? '',
            'codigo_barras' => trim($_POST['codigo_barras'] ?? ''),
            'nombre'        => trim($_POST['nombre'] ?? ''),
            'categoria'     => trim($_POST['categoria'] ?? ''),
            'precio'        => $_POST['precio'] ?? '',
            'stock'         => $_POST['stock'] ?? '',
        );
        if (!preg_match('/^\d{4,20}$/', $producto->codigo_barras)) $errores[] = 'El código de barras debe tener de 4 a 20 dígitos.';
        if ($producto->nombre === '' || mb_strlen($producto->nombre) > 120) $errores[] = 'Escribe el nombre del producto (máx. 120 caracteres).';
        if ($producto->categoria === '') $errores[] = 'Escribe la categoría.';
        if (!is_numeric($producto->precio) || $producto->precio <= 0) $errores[] = 'El precio debe ser mayor a 0.';
        if (!ctype_digit((string)$producto->stock)) $errores[] = 'El stock debe ser un número entero de 0 en adelante.';

        if (!$errores) {
            $datos = array($producto->codigo_barras, $producto->nombre, $producto->categoria, round($producto->precio, 2), (int)$producto->stock);
            try {
                if (ctype_digit((string)$producto->id)) {
                    $datos[] = $producto->id;
                    $bd->prepare('UPDATE productos SET codigo_barras=?, nombre=?, categoria=?, precio=?, stock=? WHERE id=?')->execute($datos);
                    $msg = 'editado';
                } else {
                    $bd->prepare('INSERT INTO productos (codigo_barras, nombre, categoria, precio, stock) VALUES (?,?,?,?,?)')->execute($datos);
                    $msg = 'agregado';
                }
                header('Location: productos.php?msg=' . $msg);
                exit();
            } catch (PDOException $ex) {
                if ($ex->errorInfo[1] == 1062) {
                    $errores[] = 'Ya existe un producto con ese código de barras.';
                } else {
                    throw $ex;
                }
            }
        }
    }
} elseif (ctype_digit((string)($_GET['editar'] ?? ''))) {
    $c = $bd->prepare('SELECT * FROM productos WHERE id = ?');
    $c->execute(array($_GET['editar']));
    $producto = $c->fetch() ?: $producto;
}

$productos = $bd->query('SELECT * FROM productos ORDER BY categoria, nombre')->fetchAll();
$categorias = $bd->query('SELECT DISTINCT categoria FROM productos ORDER BY categoria')->fetchAll(PDO::FETCH_COLUMN);
$avisos = array('agregado' => 'Producto agregado.', 'editado' => 'Producto actualizado.', 'eliminado' => 'Producto eliminado.');
$aviso = $avisos[$_GET['msg'] ?? ''] ?? null;

$titulo = 'Productos';
$pagina = 'productos';
include 'template/header.php';
?>
<div class="encabezado">
    <div>
        <span class="etiqueta">Inventario</span>
        <h1>Productos</h1>
        <p><?= count($productos) ?> productos en el catálogo. Los precios ya incluyen IVA. El QR de cada producto muestra su información básica en el celular (sin internet); en el sistema abre su ficha y sirve para comprar en autoservicio.</p>
    </div>
    <div class="botones-linea">
        <a class="btn btn-primario" href="etiquetas.php" target="_blank">Imprimir etiquetas QR</a>
        <a class="btn btn-fantasma" href="registro_pdf.php?tipo=producto&todos=1" target="_blank">PDF de todos los productos</a>
    </div>
</div>

<?php if ($aviso) { ?><div class="aviso aviso-ok"><?= e($aviso) ?></div><?php } ?>
<?php foreach ($errores as $err) { ?><div class="aviso aviso-error" role="alert"><?= e($err) ?></div><?php } ?>

<form class="tarjeta formulario" method="post" id="form-producto" style="margin-bottom:24px">
    <input type="hidden" name="csrf" value="<?= e(tokenCSRF()) ?>">
    <input type="hidden" name="accion" value="guardar">
    <input type="hidden" name="id" value="<?= e($producto->id) ?>">
    <div class="campo" style="grid-column:1/-1;margin-bottom:8px">
        <h2 style="font-size:22px"><?= $producto->id ? 'Editar producto #' . e($producto->id) : 'Agregar producto' ?></h2>
    </div>
    <div class="campo"><label for="codigo_barras">Código de barras</label>
        <input id="codigo_barras" name="codigo_barras" value="<?= e($producto->codigo_barras) ?>" inputmode="numeric" required></div>
    <div class="campo"><label for="nombre">Nombre</label>
        <input id="nombre" name="nombre" value="<?= e($producto->nombre) ?>" required></div>
    <div class="campo"><label for="categoria">Categoría</label>
        <input id="categoria" name="categoria" value="<?= e($producto->categoria) ?>" list="lista-categorias" required>
        <datalist id="lista-categorias"><?php foreach ($categorias as $cat) { ?><option value="<?= e($cat) ?>"><?php } ?></datalist></div>
    <div class="campo"><label for="precio">Precio (IVA incl.)</label>
        <input id="precio" name="precio" type="number" step="0.01" min="0.01" value="<?= e($producto->precio) ?>" required></div>
    <div class="campo"><label for="stock">Stock</label>
        <input id="stock" name="stock" type="number" step="1" min="0" value="<?= e($producto->stock) ?>" required></div>
    <div class="botones">
        <button class="btn btn-verde" type="submit"><?= $producto->id ? 'Guardar cambios' : 'Agregar producto' ?></button>
        <?php if ($producto->id) { ?><a class="btn btn-fantasma" href="productos.php">Cancelar</a><?php } ?>
    </div>
</form>

<div class="tarjeta tabla-envoltura">
    <table id="tabla-productos">
        <thead><tr><th>QR</th><th>Código</th><th>Producto</th><th>Categoría</th><th class="num">Precio</th><th class="num">Stock</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($productos as $p) { ?>
            <tr data-codigo="<?= e($p->codigo_barras) ?>">
                <td><a class="qr-celda" href="registro.php?tipo=producto&id=<?= $p->id ?>" title="Abrir ficha"><?= svgQR(textoQRProducto($p), 1, 'QR de ' . $p->nombre) ?></a></td>
                <td class="mono"><?= e($p->codigo_barras) ?></td>
                <td><strong><?= e($p->nombre) ?></strong></td>
                <td><?= e($p->categoria) ?></td>
                <td class="num"><?= dinero($p->precio) ?></td>
                <td class="num<?= $p->stock < 10 ? ' stock-bajo' : '' ?>"><?= (int)$p->stock ?></td>
                <td><div class="acciones">
                    <a class="btn btn-sm btn-primario" href="registro.php?tipo=producto&id=<?= $p->id ?>">Ficha</a>
                    <a class="btn btn-sm btn-fantasma" href="registro_pdf.php?tipo=producto&id=<?= $p->id ?>" target="_blank">PDF</a>
                    <a class="btn btn-sm btn-fantasma" href="productos.php?editar=<?= $p->id ?>">Editar</a>
                    <form method="post" onsubmit="return confirm(<?= e(json_encode('¿Eliminar ' . $p->nombre . '?', JSON_UNESCAPED_UNICODE)) ?>)">
                        <input type="hidden" name="csrf" value="<?= e(tokenCSRF()) ?>">
                        <input type="hidden" name="accion" value="eliminar">
                        <input type="hidden" name="id" value="<?= $p->id ?>">
                        <button class="btn btn-sm btn-peligro" type="submit">Eliminar</button>
                    </form>
                </div></td>
            </tr>
        <?php } ?>
        </tbody>
    </table>
</div>
<?php include 'template/footer.php'; ?>
