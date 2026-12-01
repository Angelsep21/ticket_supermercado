<?php
// Consultas estadísticas para el dashboard, las fichas de registro y sus PDF.
// Periodo: $desde / $hasta en 'Y-m-d' (inclusive). Con $desde = null se usa toda la base de datos.

function filtroPeriodo($desde, $hasta, $alias = 'v') {
    if ($desde === null) {
        return array('1 = 1', array());
    }
    return array("$alias.fecha >= ? AND $alias.fecha < DATE_ADD(?, INTERVAL 1 DAY)", array($desde, $hasta));
}

function consulta(PDO $bd, $sql, array $params = array()) {
    $c = $bd->prepare($sql);
    $c->execute($params);
    return $c->fetchAll();
}

function kpisGenerales(PDO $bd, $desde, $hasta) {
    list($w, $p) = filtroPeriodo($desde, $hasta);
    $r = consulta($bd, "SELECT COUNT(*) AS tickets, COALESCE(SUM(total),0) AS venta, COALESCE(SUM(articulos),0) AS articulos,
                               COALESCE(SUM(descuento),0) AS descuento, COUNT(DISTINCT id_cliente) AS clientes_compraron
                        FROM ventas v WHERE $w", $p)[0];
    $r->promedio = $r->tickets ? $r->venta / $r->tickets : 0;
    $r->clientes = (int)$bd->query("SELECT COUNT(*) FROM usuarios WHERE rol = 'cliente'")->fetchColumn();
    $r->productos = (int)$bd->query('SELECT COUNT(*) FROM productos')->fetchColumn();
    $r->stock_bajo = (int)$bd->query('SELECT COUNT(*) FROM productos WHERE stock < 10')->fetchColumn();
    $r->ofertas = count(ofertasVigentes($bd));
    return $r;
}

// Venta por día, rellenando con 0 los días sin venta
function ventasPorDia(PDO $bd, $desde, $hasta) {
    list($w, $p) = filtroPeriodo($desde, $hasta);
    $filas = consulta($bd, "SELECT DATE(fecha) AS dia, SUM(total) AS venta, COUNT(*) AS tickets FROM ventas v WHERE $w GROUP BY DATE(fecha) ORDER BY dia", $p);
    $porDia = array();
    foreach ($filas as $f) {
        $porDia[$f->dia] = $f;
    }
    if ($desde === null) {
        if (!$filas) return array();
        $desde = $filas[0]->dia;
        $hasta = end($filas)->dia;
    }
    $salida = array();
    for ($d = strtotime($desde); $d <= strtotime($hasta); $d = strtotime('+1 day', $d)) {
        $k = date('Y-m-d', $d);
        $salida[] = (object)array('dia' => $k, 'venta' => isset($porDia[$k]) ? (float)$porDia[$k]->venta : 0.0,
                                  'tickets' => isset($porDia[$k]) ? (int)$porDia[$k]->tickets : 0);
    }
    return $salida;
}

function ventasPorCategoria(PDO $bd, $desde, $hasta) {
    list($w, $p) = filtroPeriodo($desde, $hasta);
    return consulta($bd, "SELECT COALESCE(d.categoria, 'Sin categoría') AS categoria, SUM(d.importe - d.descuento) AS venta, SUM(d.cantidad) AS unidades
                          FROM venta_detalle d JOIN ventas v ON v.id = d.id_venta WHERE $w GROUP BY 1 ORDER BY venta DESC", $p);
}

function topProductos(PDO $bd, $desde, $hasta, $limite = 10) {
    list($w, $p) = filtroPeriodo($desde, $hasta);
    return consulta($bd, "SELECT d.codigo_barras, MAX(d.nombre) AS nombre, MAX(d.id_producto) AS id_producto, SUM(d.cantidad) AS unidades,
                                 SUM(d.importe - d.descuento) AS venta, COUNT(DISTINCT d.id_venta) AS tickets
                          FROM venta_detalle d JOIN ventas v ON v.id = d.id_venta WHERE $w
                          GROUP BY d.codigo_barras ORDER BY venta DESC LIMIT " . (int)$limite, $p);
}

function ventasPorMetodo(PDO $bd, $desde, $hasta) {
    list($w, $p) = filtroPeriodo($desde, $hasta);
    return consulta($bd, "SELECT metodo_pago AS etiqueta, COUNT(*) AS tickets, SUM(total) AS venta FROM ventas v WHERE $w GROUP BY metodo_pago ORDER BY venta DESC", $p);
}

function ventasPorHora(PDO $bd, $desde, $hasta) {
    list($w, $p) = filtroPeriodo($desde, $hasta);
    $filas = consulta($bd, "SELECT HOUR(fecha) AS hora, COUNT(*) AS tickets, SUM(total) AS venta FROM ventas v WHERE $w GROUP BY HOUR(fecha)", $p);
    $porHora = array();
    foreach ($filas as $f) $porHora[(int)$f->hora] = $f;
    $salida = array();
    $min = $filas ? min(8, min(array_keys($porHora))) : 8;
    $max = $filas ? max(21, max(array_keys($porHora))) : 21;
    for ($h = $min; $h <= $max; $h++) {
        $salida[] = (object)array('hora' => sprintf('%02d:00', $h), 'tickets' => isset($porHora[$h]) ? (int)$porHora[$h]->tickets : 0,
                                  'venta' => isset($porHora[$h]) ? (float)$porHora[$h]->venta : 0.0);
    }
    return $salida;
}

function ventasPorAtendio(PDO $bd, $desde, $hasta) {
    list($w, $p) = filtroPeriodo($desde, $hasta);
    return consulta($bd, "SELECT IF(u.rol = 'cliente', 'Autoservicio', u.nombre) AS etiqueta, COUNT(*) AS tickets, SUM(v.total) AS venta
                          FROM ventas v JOIN usuarios u ON u.id = v.id_usuario WHERE $w GROUP BY 1 ORDER BY venta DESC", $p);
}

function topClientes(PDO $bd, $desde, $hasta, $limite = 10) {
    list($w, $p) = filtroPeriodo($desde, $hasta);
    return consulta($bd, "SELECT c.id, c.nombre, COUNT(*) AS tickets, SUM(v.total) AS venta, SUM(v.descuento) AS ahorro
                          FROM ventas v JOIN usuarios c ON c.id = v.id_cliente WHERE $w
                          GROUP BY c.id, c.nombre ORDER BY venta DESC LIMIT " . (int)$limite, $p);
}

function usoOfertas(PDO $bd, $desde, $hasta) {
    list($w, $p) = filtroPeriodo($desde, $hasta);
    return consulta($bd, "SELECT d.oferta AS etiqueta, COUNT(*) AS usos, SUM(d.descuento) AS ahorro
                          FROM venta_detalle d JOIN ventas v ON v.id = d.id_venta WHERE $w AND d.descuento > 0
                          GROUP BY d.oferta ORDER BY ahorro DESC", $p);
}

function stockBajo(PDO $bd, $limite = 10) {
    return $bd->query('SELECT id, codigo_barras, nombre, categoria, stock FROM productos WHERE stock < 10 ORDER BY stock, nombre LIMIT ' . (int)$limite)->fetchAll();
}

// ---------- Por registro ----------
function obtenerProducto(PDO $bd, $id = null, $codigo = null) {
    $c = $bd->prepare($id !== null ? 'SELECT * FROM productos WHERE id = ?' : 'SELECT * FROM productos WHERE codigo_barras = ?');
    $c->execute(array($id !== null ? $id : $codigo));
    return $c->fetch() ?: null;
}

function obtenerCliente(PDO $bd, $id) {
    $c = $bd->prepare("SELECT * FROM usuarios WHERE id = ? AND rol = 'cliente'");
    $c->execute(array($id));
    return $c->fetch() ?: null;
}

function statsProducto(PDO $bd, $p) {
    $k = consulta($bd, "SELECT COALESCE(SUM(d.cantidad),0) AS unidades, COALESCE(SUM(d.importe - d.descuento),0) AS venta,
                               COALESCE(SUM(d.descuento),0) AS descuento, COUNT(DISTINCT d.id_venta) AS tickets,
                               MAX(v.fecha) AS ultima
                        FROM venta_detalle d JOIN ventas v ON v.id = d.id_venta WHERE d.id_producto = ?", array($p->id))[0];
    $desde = date('Y-m-d', strtotime('-29 days'));
    $dias = consulta($bd, "SELECT DATE(v.fecha) AS dia, SUM(d.cantidad) AS unidades, SUM(d.importe - d.descuento) AS venta
                           FROM venta_detalle d JOIN ventas v ON v.id = d.id_venta
                           WHERE d.id_producto = ? AND v.fecha >= ? GROUP BY DATE(v.fecha)", array($p->id, $desde));
    $porDia = array();
    foreach ($dias as $d) $porDia[$d->dia] = $d;
    $serie = array();
    for ($i = 29; $i >= 0; $i--) {
        $dia = date('Y-m-d', strtotime("-$i days"));
        $serie[] = (object)array('dia' => $dia, 'unidades' => isset($porDia[$dia]) ? (int)$porDia[$dia]->unidades : 0,
                                 'venta' => isset($porDia[$dia]) ? (float)$porDia[$dia]->venta : 0.0);
    }
    $meses = consulta($bd, "SELECT DATE_FORMAT(v.fecha, '%Y-%m') AS mes, SUM(d.cantidad) AS unidades, SUM(d.importe - d.descuento) AS venta
                            FROM venta_detalle d JOIN ventas v ON v.id = d.id_venta WHERE d.id_producto = ?
                            GROUP BY 1 ORDER BY 1 DESC LIMIT 12", array($p->id));
    $tickets = consulta($bd, "SELECT v.id, v.fecha, d.cantidad, d.importe - d.descuento AS venta, d.oferta
                              FROM venta_detalle d JOIN ventas v ON v.id = d.id_venta WHERE d.id_producto = ?
                              ORDER BY v.id DESC LIMIT 15", array($p->id));
    $ofertas = ofertasDeProducto(ofertasVigentes($bd), $p);
    return array('kpi' => $k, 'dias' => $serie, 'meses' => array_reverse($meses), 'tickets' => $tickets, 'ofertas' => $ofertas);
}

function statsCliente(PDO $bd, $c) {
    $k = consulta($bd, "SELECT COUNT(*) AS tickets, COALESCE(SUM(total),0) AS venta, COALESCE(SUM(descuento),0) AS ahorro,
                               COALESCE(SUM(articulos),0) AS articulos, MAX(fecha) AS ultima
                        FROM ventas WHERE id_cliente = ?", array($c->id))[0];
    $k->promedio = $k->tickets ? $k->venta / $k->tickets : 0;
    $meses = consulta($bd, "SELECT DATE_FORMAT(fecha, '%Y-%m') AS mes, COUNT(*) AS tickets, SUM(total) AS venta
                            FROM ventas WHERE id_cliente = ? GROUP BY 1 ORDER BY 1 DESC LIMIT 12", array($c->id));
    $categorias = consulta($bd, "SELECT COALESCE(d.categoria, 'Sin categoría') AS categoria, SUM(d.importe - d.descuento) AS venta, SUM(d.cantidad) AS unidades
                                 FROM venta_detalle d JOIN ventas v ON v.id = d.id_venta WHERE v.id_cliente = ?
                                 GROUP BY 1 ORDER BY venta DESC", array($c->id));
    $productos = consulta($bd, "SELECT MAX(d.nombre) AS nombre, SUM(d.cantidad) AS unidades, SUM(d.importe - d.descuento) AS venta
                                FROM venta_detalle d JOIN ventas v ON v.id = d.id_venta WHERE v.id_cliente = ?
                                GROUP BY d.codigo_barras ORDER BY unidades DESC LIMIT 10", array($c->id));
    $tickets = consulta($bd, "SELECT id, fecha, articulos, descuento, total FROM ventas WHERE id_cliente = ? ORDER BY id DESC LIMIT 20", array($c->id));
    return array('kpi' => $k, 'meses' => array_reverse($meses), 'categorias' => $categorias, 'productos' => $productos, 'tickets' => $tickets);
}

function nombreMes($ym) {
    $m = array('01' => 'ene', '02' => 'feb', '03' => 'mar', '04' => 'abr', '05' => 'may', '06' => 'jun',
               '07' => 'jul', '08' => 'ago', '09' => 'sep', '10' => 'oct', '11' => 'nov', '12' => 'dic');
    return ($m[substr($ym, 5, 2)] ?? substr($ym, 5, 2)) . ' ' . substr($ym, 2, 2);
}

// Lee el periodo del dashboard desde la URL: ?desde=&hasta= o ?todo=1
function periodoDesdeURL() {
    if (isset($_GET['todo'])) {
        return array(null, null, 'Toda la base de datos');
    }
    $hasta = $_GET['hasta'] ?? date('Y-m-d');
    $desde = $_GET['desde'] ?? date('Y-m-d', strtotime('-29 days'));
    $ok = function ($f) { return (bool)DateTime::createFromFormat('Y-m-d', $f); };
    if (!$ok($desde) || !$ok($hasta) || $desde > $hasta) {
        $hasta = date('Y-m-d');
        $desde = date('Y-m-d', strtotime('-29 days'));
    }
    return array($desde, $hasta, date('d/m/Y', strtotime($desde)) . ' – ' . date('d/m/Y', strtotime($hasta)));
}
