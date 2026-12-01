<?php
// Funciones compartidas: formato, ofertas, cálculo de la venta, XML sellado del ticket,
// validación de tickets apócrifos y códigos QR
require_once __DIR__ . '/roles.php';

function e($texto) {
    return htmlspecialchars((string)$texto, ENT_QUOTES, 'UTF-8');
}

function dinero($cantidad) {
    return '$' . number_format((float)$cantidad, 2, '.', ',');
}

// Número con 2 decimales sin separador de miles (para XML y cadena original)
function n2($cantidad) {
    return number_format((float)$cantidad, 2, '.', '');
}

// Folio legible del ticket: T-000015
function folio($id) {
    return 'T-' . str_pad((string)$id, 6, '0', STR_PAD_LEFT);
}

// "T-000015", "t15" o "15" -> 15
function idDesdeFolio($texto) {
    $texto = strtoupper(trim((string)$texto));
    return preg_match('/^(T-?)?0*(\d{1,9})$/', $texto, $m) ? (int)$m[2] : null;
}

// Desglose del IVA a partir de un total que ya lo incluye
function desgloseIVA($total) {
    $subtotal = round($total / (1 + TASA_IVA), 2);
    return array('subtotal' => $subtotal, 'iva' => round($total - $subtotal, 2), 'total' => round($total, 2));
}

// Token CSRF de la sesión para los formularios POST
function tokenCSRF() {
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(16));
    }
    return $_SESSION['csrf'];
}

function validarCSRF() {
    $enviado = $_POST['csrf'] ?? '';
    if (empty($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], $enviado)) {
        http_response_code(400);
        exit('Solicitud inválida (token CSRF).');
    }
}

function generarUUID() {
    $b = random_bytes(16);
    $b[6] = chr((ord($b[6]) & 0x0f) | 0x40);
    $b[8] = chr((ord($b[8]) & 0x3f) | 0x80);
    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));
}

function nuevoCodigoCliente() {
    return bin2hex(random_bytes(16));
}

// Dirección base para armar las URL que van dentro de los QR
function urlBase() {
    if (URL_PUBLICA !== '') {
        return rtrim(URL_PUBLICA, '/');
    }
    if (PHP_SAPI === 'cli' || empty($_SERVER['HTTP_HOST'])) {
        return 'http://localhost/ticket_supermercado';
    }
    $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    $dir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
    return ($https ? 'https' : 'http') . '://' . $_SERVER['HTTP_HOST'] . $dir;
}

// ============================================================
//  Ofertas
// ============================================================
function ofertasVigentes(PDO $bd, $fecha = null) {
    $fecha = $fecha ?: date('Y-m-d');
    $c = $bd->prepare('SELECT * FROM ofertas WHERE activo = 1 AND fecha_inicio <= ? AND fecha_fin >= ? ORDER BY id');
    $c->execute(array($fecha, $fecha));
    return $c->fetchAll();
}

// Ofertas que aplican a un producto: las suyas y las de su categoría
function ofertasDeProducto(array $ofertas, $producto) {
    return array_values(array_filter($ofertas, function ($o) use ($producto) {
        if ($o->id_producto !== null) {
            return (int)$o->id_producto === (int)$producto->id;
        }
        return $o->categoria !== null && $o->categoria === $producto->categoria;
    }));
}

// Descuento (en pesos) que da una oferta a un renglón
function descuentoOferta($oferta, $precio, $cantidad) {
    $precio = (float)$precio;
    $cantidad = (int)$cantidad;
    $bruto = round($precio * $cantidad, 2);
    $d = 0.0;
    switch ($oferta->tipo) {
        case 'porcentaje':
            $d = round($bruto * min(100, max(0, (float)$oferta->valor)) / 100, 2);
            break;
        case 'nxm':
            $n = (int)$oferta->lleva;
            $m = (int)$oferta->paga;
            if ($n >= 2 && $m >= 1 && $m < $n) {
                $d = round(intdiv($cantidad, $n) * ($n - $m) * $precio, 2);
            }
            break;
        case 'precio':
            if ((float)$oferta->valor > 0 && (float)$oferta->valor < $precio) {
                $d = round(($precio - (float)$oferta->valor) * $cantidad, 2);
            }
            break;
    }
    return min($d, $bruto);
}

// De varias ofertas se aplica la que más ahorra (no se acumulan)
function mejorOferta(array $ofertas, $precio, $cantidad) {
    $mejor = array(0.0, null);
    foreach ($ofertas as $o) {
        $d = descuentoOferta($o, $precio, $cantidad);
        if ($d > $mejor[0]) {
            $mejor = array($d, $o);
        }
    }
    return $mejor;
}

// $corto: versión breve para la etiqueta del producto ("$59.00" en vez de "Precio especial $59.00")
function textoOferta($o, $corto = false) {
    switch ($o->tipo) {
        case 'porcentaje': return '-' . rtrim(rtrim(n2($o->valor), '0'), '.') . '%';
        case 'nxm':        return (int)$o->lleva . 'x' . (int)$o->paga;
        case 'precio':     return ($corto ? '' : 'Precio especial ') . dinero($o->valor);
    }
    return '';
}

// Datos de las ofertas que se mandan a la caja (JS) para la vista previa
function ofertasParaJS(array $ofertas) {
    return array_map(function ($o) {
        return array('id' => (int)$o->id, 'nombre' => $o->nombre, 'tipo' => $o->tipo, 'valor' => (float)$o->valor,
                     'lleva' => (int)$o->lleva, 'paga' => (int)$o->paga, 'texto' => textoOferta($o), 'etiqueta' => etiquetaOferta($o));
    }, $ofertas);
}

// Nombre de la oferta sin repetir su descuento ("Lácteos -10%", "Aguacate a precio especial · $59.00")
function etiquetaOferta($o) {
    $corto = textoOferta($o, true);
    return stripos($o->nombre, $corto) === false ? $o->nombre . ' · ' . $corto : $o->nombre;
}

// ============================================================
//  Clientes
// ============================================================
function clientePorCodigo(PDO $bd, $codigo) {
    $codigo = extraerCodigoCliente($codigo);
    if ($codigo === null) {
        return null;
    }
    $c = $bd->prepare("SELECT * FROM usuarios WHERE rol = 'cliente' AND codigo_cliente = ?");
    $c->execute(array($codigo));
    return $c->fetch() ?: null;
}

// Datos de un cliente que se registra en caja al pagar: nombre obligatorio; teléfono y correo opcionales.
// Regresa los datos limpios o lanza InvalidArgumentException con el mensaje para el cajero.
function datosClienteNuevo(array $d) {
    $c = array('nombre' => trim((string)($d['nombre'] ?? '')), 'telefono' => trim((string)($d['telefono'] ?? '')),
               'correo' => trim((string)($d['correo'] ?? '')));
    if ($c['nombre'] === '' || mb_strlen($c['nombre']) > 100) {
        throw new InvalidArgumentException('Escribe el nombre del cliente nuevo (máx. 100 caracteres).');
    }
    if ($c['telefono'] !== '' && !preg_match('/^[0-9 +()-]{7,20}$/', $c['telefono'])) {
        throw new InvalidArgumentException('El teléfono del cliente nuevo no es válido.');
    }
    if ($c['correo'] !== '' && (!filter_var($c['correo'], FILTER_VALIDATE_EMAIL) || strlen($c['correo']) > 120)) {
        throw new InvalidArgumentException('El correo del cliente nuevo no es válido.');
    }
    return $c;
}

// Alta de un cliente con su QR. Sin contraseña recibe una aleatoria (solo usa su QR);
// el administrador puede darle correo y contraseña después en Clientes para que compre en línea.
function crearCliente(PDO $bd, array $c, $password = null) {
    if ($c['telefono'] !== '') {
        $dup = $bd->prepare("SELECT nombre FROM usuarios WHERE rol = 'cliente' AND REPLACE(REPLACE(telefono, ' ', ''), '-', '') = ?");
        $dup->execute(array(str_replace(array(' ', '-'), '', $c['telefono'])));
        if ($nombre = $dup->fetchColumn()) {
            throw new InvalidArgumentException('Ya hay un cliente con el teléfono ' . $c['telefono'] . ' (' . $nombre . '). Escanea su QR en lugar de registrarlo otra vez.');
        }
    }
    try {
        $bd->prepare("INSERT INTO usuarios (nombre, correo, password, rol, telefono, codigo_cliente) VALUES (?, ?, ?, 'cliente', ?, ?)")
           ->execute(array($c['nombre'], $c['correo'] !== '' ? $c['correo'] : null,
                           password_hash($password ?? bin2hex(random_bytes(16)), PASSWORD_DEFAULT),
                           $c['telefono'] !== '' ? $c['telefono'] : null, nuevoCodigoCliente()));
    } catch (PDOException $ex) {
        if ($ex->errorInfo[1] != 1062) throw $ex;
        throw new InvalidArgumentException('Ya existe una cuenta con el correo ' . $c['correo'] . '. Escanea el QR de ese cliente.');
    }
    return (int)$bd->lastInsertId();
}

// Acepta el código (32 hex), el texto del QR del cliente ("Código de cliente: …") o la URL anterior
function extraerCodigoCliente($texto) {
    $texto = trim((string)$texto);
    if (preg_match('/cliente:\s*([0-9a-f]{32})(?![0-9a-f])/i', $texto, $m)) {
        return strtolower($m[1]);
    }
    if (strpos($texto, '?') !== false) {
        parse_str((string)parse_url($texto, PHP_URL_QUERY), $q);
        $texto = (string)($q['c'] ?? '');
    }
    $texto = strtolower($texto);
    return preg_match('/^[0-9a-f]{32}$/', $texto) ? $texto : null;
}

// Acepta el código de barras, el texto del QR del producto ("Código de barras: …") o la URL anterior
function extraerCodigoProducto($texto) {
    $texto = trim((string)$texto);
    if (preg_match('/barras:\s*(\d{4,20})(?!\d)/i', $texto, $m)) {
        return $m[1];
    }
    if (strpos($texto, '?') !== false) {
        parse_str((string)parse_url($texto, PHP_URL_QUERY), $q);
        $texto = (string)($q['codigo'] ?? '');
    }
    return preg_match('/^\d{4,20}$/', $texto) ? $texto : null;
}

// ============================================================
//  Venta
// ============================================================
/**
 * Registra una venta dentro de una transacción, aplica las ofertas vigentes y sella su XML.
 * $items: arreglo [id_producto => cantidad]. Los precios se toman de la BD, nunca del navegador.
 * $clienteNuevo: datos (nombre, telefono, correo) de un cliente que se registra con esta compra;
 * se da de alta en la misma transacción, así que si la venta falla tampoco queda registrado.
 * Regresa el id de la venta o lanza InvalidArgumentException con un mensaje para el cajero.
 */
function registrarVenta(PDO $bd, $idUsuario, array $items, $metodoPago, $pagoCon, $idCliente = null, array $clienteNuevo = null) {
    if ($clienteNuevo !== null) {
        $clienteNuevo = datosClienteNuevo($clienteNuevo);
    }
    $limpios = array();
    foreach ($items as $id => $cantidad) {
        if (!ctype_digit((string)$id) || !ctype_digit((string)$cantidad) || (int)$cantidad < 1) {
            throw new InvalidArgumentException('Hay un artículo con cantidad inválida.');
        }
        $limpios[(int)$id] = ($limpios[(int)$id] ?? 0) + (int)$cantidad;
    }
    if (!$limpios) {
        throw new InvalidArgumentException('El carrito está vacío.');
    }
    if (!in_array($metodoPago, array('efectivo', 'tarjeta'), true)) {
        throw new InvalidArgumentException('Método de pago inválido.');
    }

    $bd->beginTransaction();
    try {
        $marcadores = implode(',', array_fill(0, count($limpios), '?'));
        // FOR UPDATE: bloquea las filas para que dos cajas no vendan el mismo stock
        $consulta = $bd->prepare("SELECT * FROM productos WHERE id IN ($marcadores) AND activo = 1 FOR UPDATE");
        $consulta->execute(array_keys($limpios));
        $productos = array();
        foreach ($consulta->fetchAll() as $p) {
            $productos[(int)$p->id] = $p;
        }
        $ofertas = ofertasVigentes($bd);

        $bruto = 0;
        $descuentoTotal = 0;
        $articulos = 0;
        $renglones = array();
        foreach ($limpios as $id => $cantidad) {
            if (!isset($productos[$id])) {
                throw new InvalidArgumentException('Un producto del carrito ya no existe.');
            }
            $p = $productos[$id];
            if ($p->stock < $cantidad) {
                throw new InvalidArgumentException('Stock insuficiente de "' . $p->nombre . '" (disponible: ' . $p->stock . ').');
            }
            $importe = round($p->precio * $cantidad, 2);
            list($desc, $oferta) = mejorOferta(ofertasDeProducto($ofertas, $p), $p->precio, $cantidad);
            $renglones[] = array($p, $cantidad, $importe, $desc, $oferta);
            $bruto += $importe;
            $descuentoTotal += $desc;
            $articulos += $cantidad;
        }

        $descuentoTotal = round($descuentoTotal, 2);
        $desglose = desgloseIVA(round($bruto - $descuentoTotal, 2));
        if ($metodoPago === 'tarjeta') {
            $pagoCon = $desglose['total'];
        }
        if (!is_numeric($pagoCon) || round((float)$pagoCon, 2) < $desglose['total']) {
            throw new InvalidArgumentException('El pago (' . dinero((float)$pagoCon) . ') no cubre el total de ' . dinero($desglose['total']) . '.');
        }
        $pagoCon = round((float)$pagoCon, 2);
        $cambio = round($pagoCon - $desglose['total'], 2);

        if ($clienteNuevo !== null) {
            $idCliente = crearCliente($bd, $clienteNuevo);
        }

        $bd->prepare("INSERT INTO ventas (uuid, fecha, id_usuario, id_cliente, subtotal, descuento, iva, total, metodo_pago, pago_con, cambio, articulos)
                      VALUES (?, NOW(), ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)")
           ->execute(array(generarUUID(), $idUsuario, $idCliente, $desglose['subtotal'], $descuentoTotal, $desglose['iva'],
                           $desglose['total'], $metodoPago, $pagoCon, $cambio, $articulos));
        $idVenta = (int)$bd->lastInsertId();

        $detalle = $bd->prepare("INSERT INTO venta_detalle (id_venta, id_producto, codigo_barras, nombre, categoria, precio, cantidad, importe, descuento, id_oferta, oferta)
                                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $descuento = $bd->prepare("UPDATE productos SET stock = stock - ? WHERE id = ?");
        foreach ($renglones as $r) {
            list($p, $cantidad, $importe, $desc, $oferta) = $r;
            $detalle->execute(array($idVenta, $p->id, $p->codigo_barras, $p->nombre, $p->categoria, $p->precio, $cantidad, $importe,
                                    $desc, $oferta ? $oferta->id : null, $oferta ? etiquetaOferta($oferta) : null));
            $descuento->execute(array($cantidad, $p->id));
        }

        sellarVenta($bd, $idVenta);
        $bd->commit();
        return $idVenta;
    } catch (Exception $ex) {
        $bd->rollBack();
        throw $ex;
    }
}

// Venta + detalle + quién atendió + cliente para mostrar el ticket
function obtenerTicket(PDO $bd, $idVenta) {
    $c = $bd->prepare("SELECT v.*, u.nombre AS cajero, u.rol AS rol_atendio,
                              cl.nombre AS cliente_nombre, cl.codigo_cliente AS cliente_codigo
                       FROM ventas v
                       JOIN usuarios u ON u.id = v.id_usuario
                       LEFT JOIN usuarios cl ON cl.id = v.id_cliente
                       WHERE v.id = ?");
    $c->execute(array($idVenta));
    $venta = $c->fetch();
    if (!$venta) {
        return null;
    }
    $d = $bd->prepare("SELECT * FROM venta_detalle WHERE id_venta = ? ORDER BY id");
    $d->execute(array($idVenta));
    $venta->detalle = $d->fetchAll();
    return $venta;
}

function obtenerTicketPorUUID(PDO $bd, $uuid) {
    $c = $bd->prepare('SELECT id FROM ventas WHERE uuid = ?');
    $c->execute(array((string)$uuid));
    $id = $c->fetchColumn();
    return $id ? obtenerTicket($bd, (int)$id) : null;
}

function nombreAtendio($venta) {
    return $venta->rol_atendio === 'cliente' ? 'Autoservicio' : $venta->cajero;
}

function importeBruto($venta) {
    return round(array_sum(array_map(function ($d) { return $d->importe; }, $venta->detalle)), 2);
}

// ¿El usuario actual (o quien trae el QR del cliente) puede ver este ticket?
function puedeVerTicket($venta, $tokenCliente = '') {
    if (esPersonal()) {
        return true;
    }
    if (esCliente() && (int)$venta->id_cliente === (int)$_SESSION['usuario']['id']) {
        return true;
    }
    return $tokenCliente !== '' && !empty($venta->cliente_codigo) && hash_equals($venta->cliente_codigo, (string)$tokenCliente);
}

// ============================================================
//  XML del ticket y sello digital
// ============================================================
/**
 * Arma la cadena XML del ticket a partir de los datos guardados.
 * El atributo Sello es el HMAC-SHA256 de la "cadena original" (ver cadenaOriginal()).
 * Regresa array(xml, sello).
 */
function construirXMLTicket($venta) {
    $doc = new DOMDocument('1.0', 'UTF-8');
    $doc->formatOutput = true;
    $t = $doc->createElement('Ticket');
    $doc->appendChild($t);
    $atributos = array(
        'Version'    => '1.0',
        'UUID'       => (string)$venta->uuid,
        'Folio'      => folio($venta->id),
        'Fecha'      => date('Y-m-d\TH:i:s', strtotime($venta->fecha)),
        'MetodoPago' => $venta->metodo_pago,
        'Moneda'     => 'MXN',
        'Articulos'  => (string)(int)$venta->articulos,
        'Importe'    => n2(importeBruto($venta)),
        'Descuento'  => n2($venta->descuento),
        'Subtotal'   => n2($venta->subtotal),
        'IVA'        => n2($venta->iva),
        'Total'      => n2($venta->total),
        'PagoCon'    => n2($venta->pago_con),
        'Cambio'     => n2($venta->cambio),
    );
    foreach ($atributos as $k => $v) {
        $t->setAttribute($k, $v);
    }

    $emisor = $doc->createElement('Emisor');
    $emisor->setAttribute('Nombre', TIENDA_NOMBRE);
    $emisor->setAttribute('RFC', TIENDA_RFC);
    $emisor->setAttribute('Domicilio', TIENDA_DIRECCION . ', ' . TIENDA_CIUDAD);
    $t->appendChild($emisor);

    $atendio = $doc->createElement('Atendio');
    $atendio->setAttribute('Id', (string)(int)$venta->id_usuario);
    $atendio->setAttribute('Nombre', nombreAtendio($venta));
    $t->appendChild($atendio);

    if (!empty($venta->id_cliente)) {
        $cliente = $doc->createElement('Cliente');
        $cliente->setAttribute('Id', (string)(int)$venta->id_cliente);
        $cliente->setAttribute('Nombre', (string)$venta->cliente_nombre);
        $t->appendChild($cliente);
    }

    $conceptos = $doc->createElement('Conceptos');
    foreach ($venta->detalle as $d) {
        $c = $doc->createElement('Concepto');
        $c->setAttribute('Codigo', $d->codigo_barras);
        $c->setAttribute('Descripcion', $d->nombre);
        $c->setAttribute('Cantidad', (string)(int)$d->cantidad);
        $c->setAttribute('PrecioUnitario', n2($d->precio));
        $c->setAttribute('Importe', n2($d->importe));
        $c->setAttribute('Descuento', n2($d->descuento));
        if (!empty($d->oferta)) {
            $c->setAttribute('Oferta', $d->oferta);
        }
        $conceptos->appendChild($c);
    }
    $t->appendChild($conceptos);

    $sello = selloDe(cadenaOriginal(simplexml_import_dom($doc)));
    $t->setAttribute('Sello', $sello);
    return array($doc->saveXML(), $sello);
}

// Cadena original: los datos que protege el sello, en un orden fijo y separados por "|"
function cadenaOriginal(SimpleXMLElement $x) {
    $p = array();
    foreach (array('Version', 'UUID', 'Folio', 'Fecha', 'MetodoPago', 'Moneda', 'Articulos', 'Importe', 'Descuento', 'Subtotal', 'IVA', 'Total', 'PagoCon', 'Cambio') as $a) {
        $p[] = (string)$x[$a];
    }
    $p[] = (string)($x->Emisor['RFC'] ?? '');
    $p[] = (string)($x->Atendio['Id'] ?? '');
    $p[] = isset($x->Cliente) ? (string)$x->Cliente['Id'] : '';
    if (isset($x->Conceptos->Concepto)) {
        foreach ($x->Conceptos->Concepto as $c) {
            foreach (array('Codigo', 'Descripcion', 'Cantidad', 'PrecioUnitario', 'Importe', 'Descuento') as $a) {
                $p[] = (string)$c[$a];
            }
        }
    }
    return '||' . implode('|', $p) . '||';
}

function selloDe($cadena) {
    return hash_hmac('sha256', $cadena, CLAVE_SELLO);
}

// Genera el XML de una venta ya guardada y lo almacena con su sello
function sellarVenta(PDO $bd, $idVenta) {
    $venta = obtenerTicket($bd, $idVenta);
    list($xml, $sello) = construirXMLTicket($venta);
    $bd->prepare('UPDATE ventas SET xml = ?, sello = ? WHERE id = ?')->execute(array($xml, $sello, $idVenta));
    return $sello;
}

function leerXML($texto) {
    $anterior = libxml_use_internal_errors(true);
    $x = simplexml_load_string((string)$texto, 'SimpleXMLElement', LIBXML_NONET);
    libxml_clear_errors();
    libxml_use_internal_errors($anterior);
    return ($x !== false && $x->getName() === 'Ticket') ? $x : null;
}

// ============================================================
//  Validación (¿ticket auténtico o apócrifo?)
//  Cada validación regresa: ['valido' => bool, 'motivo' => texto, 'pruebas' => [[ok, texto], ...], 'venta' => obj|null]
// ============================================================
function resultadoValidacion(array $pruebas, $venta, $motivoFalla) {
    $valido = count($pruebas) > 0;
    $motivo = 'El ticket es auténtico: el sello y los datos coinciden con el registro de la tienda.';
    foreach ($pruebas as $p) {
        if (!$p[0]) {
            $valido = false;
            $motivo = $motivoFalla ?: $p[1];
            break;
        }
    }
    return array('valido' => $valido, 'motivo' => $motivo, 'pruebas' => $pruebas, 'venta' => $venta);
}

// Revisa un ticket guardado: que su XML no se haya alterado y que coincida con la venta registrada
function validarTicketBD($venta) {
    $pruebas = array();
    $tiene = !empty($venta->xml) && !empty($venta->sello);
    $pruebas[] = array($tiene, 'El ticket tiene XML y sello registrados');
    if (!$tiene) {
        return resultadoValidacion($pruebas, $venta, 'El ticket no tiene XML sellado.');
    }
    $x = leerXML($venta->xml);
    $pruebas[] = array($x !== null, 'El XML almacenado es legible');
    if (!$x) {
        return resultadoValidacion($pruebas, $venta, 'El XML almacenado está dañado.');
    }
    $selloCalculado = selloDe(cadenaOriginal($x));
    $pruebas[] = array(hash_equals($selloCalculado, (string)$x['Sello']), 'El sello del XML corresponde a su contenido');
    $pruebas[] = array(hash_equals((string)$venta->sello, (string)$x['Sello']), 'El sello del XML es el registrado en la venta');

    $coinciden = (string)$x['UUID'] === (string)$venta->uuid
        && (string)$x['Folio'] === folio($venta->id)
        && (string)$x['Total'] === n2($venta->total)
        && (string)$x['Subtotal'] === n2($venta->subtotal)
        && (string)$x['IVA'] === n2($venta->iva)
        && (string)$x['Descuento'] === n2($venta->descuento)
        && (int)$x['Articulos'] === (int)$venta->articulos;
    $pruebas[] = array($coinciden, 'Folio, UUID y totales coinciden con la base de datos');

    $lineasXML = array();
    foreach ($x->Conceptos->Concepto as $c) {
        $lineasXML[] = (string)$c['Codigo'] . '|' . (int)$c['Cantidad'] . '|' . (string)$c['Importe'] . '|' . (string)$c['Descuento'];
    }
    $lineasBD = array_map(function ($d) {
        return $d->codigo_barras . '|' . (int)$d->cantidad . '|' . n2($d->importe) . '|' . n2($d->descuento);
    }, $venta->detalle);
    $pruebas[] = array($lineasXML === $lineasBD, 'Los artículos coinciden con la base de datos');

    return resultadoValidacion($pruebas, $venta, 'El ticket fue alterado: sus datos ya no corresponden al sello.');
}

// Valida un XML que trae el cliente (archivo o texto pegado)
function validarXMLTicket(PDO $bd, $textoXML) {
    $pruebas = array();
    $x = leerXML($textoXML);
    $pruebas[] = array($x !== null, 'Es un XML de ticket con estructura correcta');
    if (!$x) {
        return resultadoValidacion($pruebas, null, 'No es un XML de ticket de esta tienda.');
    }
    $selloOk = preg_match('/^[0-9a-f]{64}$/', (string)$x['Sello']) && hash_equals(selloDe(cadenaOriginal($x)), (string)$x['Sello']);
    $pruebas[] = array($selloOk, 'El sello digital corresponde al contenido del XML');
    $pruebas[] = array((string)$x->Emisor['RFC'] === TIENDA_RFC, 'El RFC del emisor es el de la tienda');
    $venta = obtenerTicketPorUUID($bd, (string)$x['UUID']);
    $pruebas[] = array($venta !== null, 'El UUID está registrado en la base de datos');
    if ($venta) {
        $pruebas[] = array(hash_equals((string)$venta->sello, (string)$x['Sello']), 'El sello es el mismo que el registrado por la tienda');
        $pruebas[] = array((string)$x['Total'] === n2($venta->total) && (string)$x['Folio'] === folio($venta->id), 'Folio y total coinciden con la venta registrada');
        $bd_ok = validarTicketBD($venta);
        $pruebas[] = array($bd_ok['valido'], 'El registro de la venta en la tienda está íntegro');
    }
    return resultadoValidacion($pruebas, $venta, $selloOk ? null : 'Ticket APÓCRIFO: el sello no corresponde al contenido (el XML fue modificado o fabricado).');
}

// Valida el texto leído del QR impreso en el ticket
function validarQRTicket(PDO $bd, $texto) {
    $texto = trim((string)$texto);
    if ($texto !== '' && $texto[0] === '<') {
        return validarXMLTicket($bd, $texto);   // el QR (o lo pegado) es el XML completo
    }
    $q = camposQRTicket($texto);
    $uuid = (string)($q['id'] ?? '');
    $pruebas = array();
    $formato = (bool)preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $uuid);
    $pruebas[] = array($formato, 'El QR tiene el formato de los tickets de la tienda');
    if (!$formato) {
        return resultadoValidacion($pruebas, null, 'El código leído no es un QR de ticket de esta tienda.');
    }
    $venta = obtenerTicketPorUUID($bd, $uuid);
    $pruebas[] = array($venta !== null, 'El UUID está registrado en la base de datos');
    if (!$venta) {
        return resultadoValidacion($pruebas, null, 'Ticket APÓCRIFO: el UUID no existe en la tienda.');
    }
    $pruebas[] = array((string)($q['fo'] ?? '') === folio($venta->id), 'El folio del QR coincide');
    $pruebas[] = array((string)($q['tt'] ?? '') === n2($venta->total), 'El total del QR coincide');
    $pruebas[] = array(!empty($venta->sello) && hash_equals(substr($venta->sello, -8), (string)($q['fe'] ?? '')), 'El fragmento del sello coincide');
    $bdRes = validarTicketBD($venta);
    $pruebas = array_merge($pruebas, $bdRes['pruebas']);
    return resultadoValidacion($pruebas, $venta, 'Ticket APÓCRIFO: los datos del QR no corresponden al ticket registrado.');
}

// ============================================================
//  Códigos QR (phpqrcode, sin necesidad de GD)
// ============================================================
require_once __DIR__ . '/../phpqrcode/qrlib.php';

// Los QR llevan TEXTO con la información básica, así cualquier lector del celular la muestra
// sin internet. La última línea trae el dato con el que el sistema reconoce el QR
// ("Código de barras:", "Código de cliente:", "No. de cliente:", "UUID:" + "Sello:").
// Los lectores no dependen de los saltos de línea: un <input> de texto los elimina al pegar.
// Los QR anteriores (URL) se siguen aceptando.
function textoQR(array $lineas) {
    return implode("\n", array_merge(array(TIENDA_NOMBRE), $lineas));
}

// Ticket: folio, fecha, artículos y total; UUID y los últimos 8 caracteres del sello para validarlo
function textoQRTicket($venta) {
    $l = array(
        'Ticket: ' . folio($venta->id),
        'Fecha: ' . date('d/m/Y H:i', strtotime($venta->fecha)),
        'Artículos: ' . (int)$venta->articulos,
        'Total: ' . dinero($venta->total),
        'Pago: ' . $venta->metodo_pago,
    );
    if ($venta->descuento > 0) {
        $l[] = 'Ahorro: ' . dinero($venta->descuento);
    }
    $l[] = 'UUID: ' . $venta->uuid;
    $l[] = 'Sello: ' . substr((string)$venta->sello, -8);
    return textoQR($l);
}

// Campos del QR del ticket (id = UUID, fo = folio, tt = total, fe = fragmento del sello),
// del texto actual o de la URL anterior validar.php?id=&fo=&tt=&fe=
function camposQRTicket($texto) {
    $texto = trim((string)$texto);
    if (preg_match('/UUID:\s*([0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12})/i', $texto, $m)) {
        $c = array('id' => strtolower($m[1]), 'fo' => '', 'tt' => '', 'fe' => '');
        if (preg_match('/Ticket:\s*(T-\d+)/i', $texto, $m)) {
            $c['fo'] = strtoupper($m[1]);
        }
        if (preg_match('/Total:\s*\$?\s*([\d,]+\.\d{2})/i', $texto, $m)) {
            $c['tt'] = str_replace(',', '', $m[1]);
        }
        if (preg_match('/Sello:\s*([0-9a-f]{8})/i', $texto, $m)) {
            $c['fe'] = strtolower($m[1]);
        }
        return $c;
    }
    $q = array();
    if (strpos($texto, '?') !== false) {
        parse_str((string)parse_url($texto, PHP_URL_QUERY), $q);
    }
    return $q;
}

function textoQRProducto($p) {
    return textoQR(array(
        'Producto: ' . $p->nombre,
        'Categoría: ' . $p->categoria,
        'Precio: ' . dinero($p->precio) . ' (IVA incluido)',
        'Código de barras: ' . $p->codigo_barras,
    ));
}

// QR de la ficha del cliente (administración): datos de contacto y número de cliente
function textoQRFichaCliente($c) {
    $l = array('Cliente: ' . $c->nombre);
    if (!empty($c->correo)) {
        $l[] = 'Correo: ' . $c->correo;
    }
    if (!empty($c->telefono)) {
        $l[] = 'Teléfono: ' . $c->telefono;
    }
    $l[] = 'Cliente desde: ' . date('d/m/Y', strtotime($c->creado));
    $l[] = 'No. de cliente: ' . (int)$c->id;
    return textoQR($l);
}

// QR personal del cliente (se muestra en caja para ligar la compra a su historial)
function textoQRCliente($c) {
    return textoQR(array(
        'Cliente: ' . $c->nombre,
        'Cliente desde: ' . date('d/m/Y', strtotime($c->creado)),
        'Código de cliente: ' . $c->codigo_cliente,
    ));
}

// Número de cliente leído del texto del QR de su ficha (la URL anterior la resuelve buscar.php)
function idClienteDeQR($texto) {
    return preg_match('/No\. de cliente:\s*(\d{1,9})(?!\d)/i', (string)$texto, $m) ? (int)$m[1] : null;
}

// El PDF de la ficha sí necesita conexión: este QR sigue siendo un enlace
function urlPdfRegistro($tipo, $id) {
    return urlBase() . '/registro_pdf.php?tipo=' . $tipo . '&id=' . (int)$id;
}

function matrizQR($texto) {
    return QRcode::text((string)$texto, false, QR_ECLEVEL_M);
}

function svgQR($texto, $margen = 2, $etiqueta = 'Código QR') {
    $matriz = matrizQR($texto);
    $n = count($matriz) + 2 * $margen;
    $trazo = '';
    foreach ($matriz as $y => $fila) {
        for ($x = 0; $x < strlen($fila); $x++) {
            if ($fila[$x] === '1') {
                $trazo .= 'M' . ($x + $margen) . ' ' . ($y + $margen) . 'h1v1h-1z';
            }
        }
    }
    return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $n . ' ' . $n . '" shape-rendering="crispEdges" role="img" aria-label="' . e($etiqueta) . '">'
        . '<rect width="' . $n . '" height="' . $n . '" fill="#fff"/><path d="' . $trazo . '" fill="#000"/></svg>';
}
