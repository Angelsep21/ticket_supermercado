-- ============================================================
-- Base de datos: supermercado  -  Sistema de Ticket de venta (v2)
-- Tablas: usuarios, productos, ofertas, ventas, venta_detalle
-- Importar en phpMyAdmin (pestaña Importar) o con:
--   mysql -u root < supermercado.sql
-- Si ya tienes la versión 1 con ventas registradas usa en su lugar:
--   C:\xampp\php\php.exe instalar\migrar_v2.php
--
-- Usuarios de prueba:
--   admin@super.com   / admin    -> rol admin   (caja, dashboard, CRUD, ofertas, validación)
--   cajero@super.com  / cajero   -> rol cajero  (caja, tickets, validación)
--   cliente@super.com / cliente  -> rol cliente (comprar por QR, historial de tickets)
-- ============================================================
SET NAMES utf8mb4;

CREATE DATABASE IF NOT EXISTS `supermercado` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
USE `supermercado`;

CREATE TABLE IF NOT EXISTS `usuarios` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `nombre` varchar(100) NOT NULL,
  `correo` varchar(120) DEFAULT NULL,          -- NULL: cliente registrado en caja sin correo (solo usa su QR)
  `password` varchar(255) NOT NULL,
  `rol` enum('admin','cajero','cliente') NOT NULL DEFAULT 'cajero',
  `telefono` varchar(20) DEFAULT NULL,
  `codigo_cliente` char(32) DEFAULT NULL,      -- va dentro del QR del cliente (historial de tickets)
  `creado` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `correo` (`correo`),
  UNIQUE KEY `codigo_cliente` (`codigo_cliente`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `productos` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `codigo_barras` varchar(20) NOT NULL,       -- también va dentro del QR del producto
  `nombre` varchar(120) NOT NULL,
  `categoria` varchar(40) NOT NULL,
  `precio` decimal(10,2) NOT NULL,          -- precio al público (IVA incluido)
  `stock` int(11) NOT NULL DEFAULT 0,
  `activo` tinyint(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  UNIQUE KEY `codigo_barras` (`codigo_barras`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Ofertas que la caja aplica automáticamente.
--   porcentaje: `valor` = % de descuento
--   nxm:        lleva `lleva` paga `paga` (3x2, 2x1...)
--   precio:     `valor` = precio especial por pieza
-- Se aplica a un producto (id_producto) o a toda una categoría (categoria).
CREATE TABLE IF NOT EXISTS `ofertas` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `nombre` varchar(80) NOT NULL,
  `tipo` enum('porcentaje','nxm','precio') NOT NULL,
  `valor` decimal(10,2) NOT NULL DEFAULT 0,
  `lleva` int(11) DEFAULT NULL,
  `paga` int(11) DEFAULT NULL,
  `id_producto` int(11) DEFAULT NULL,
  `categoria` varchar(40) DEFAULT NULL,
  `fecha_inicio` date NOT NULL,
  `fecha_fin` date NOT NULL,
  `activo` tinyint(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`),
  KEY `id_producto` (`id_producto`),
  CONSTRAINT `fk_oferta_producto` FOREIGN KEY (`id_producto`) REFERENCES `productos` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `ventas` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `uuid` char(36) DEFAULT NULL,             -- folio fiscal del ticket (va en el QR)
  `fecha` datetime NOT NULL,
  `id_usuario` int(11) NOT NULL,            -- quién atendió (cajero, admin o el cliente en autoservicio)
  `id_cliente` int(11) DEFAULT NULL,        -- cliente registrado (para su historial)
  `subtotal` decimal(10,2) NOT NULL,
  `descuento` decimal(10,2) NOT NULL DEFAULT 0,
  `iva` decimal(10,2) NOT NULL,
  `total` decimal(10,2) NOT NULL,
  `metodo_pago` enum('efectivo','tarjeta') NOT NULL,
  `pago_con` decimal(10,2) NOT NULL,
  `cambio` decimal(10,2) NOT NULL,
  `articulos` int(11) NOT NULL,
  `xml` mediumtext DEFAULT NULL,            -- cadena XML sellada del ticket
  `sello` char(64) DEFAULT NULL,            -- HMAC-SHA256 de la cadena original
  PRIMARY KEY (`id`),
  UNIQUE KEY `uuid` (`uuid`),
  KEY `id_usuario` (`id_usuario`),
  KEY `id_cliente` (`id_cliente`),
  KEY `fecha` (`fecha`),
  CONSTRAINT `fk_venta_usuario` FOREIGN KEY (`id_usuario`) REFERENCES `usuarios` (`id`),
  CONSTRAINT `fk_venta_cliente` FOREIGN KEY (`id_cliente`) REFERENCES `usuarios` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Se guarda el nombre, categoría y precio del producto en el momento de la venta,
-- así el ticket no cambia aunque después se edite el producto.
CREATE TABLE IF NOT EXISTS `venta_detalle` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `id_venta` int(11) NOT NULL,
  `id_producto` int(11) DEFAULT NULL,
  `codigo_barras` varchar(20) NOT NULL,
  `nombre` varchar(120) NOT NULL,
  `categoria` varchar(40) DEFAULT NULL,
  `precio` decimal(10,2) NOT NULL,
  `cantidad` int(11) NOT NULL,
  `importe` decimal(10,2) NOT NULL,         -- precio x cantidad (antes de descuento)
  `descuento` decimal(10,2) NOT NULL DEFAULT 0,
  `id_oferta` int(11) DEFAULT NULL,
  `oferta` varchar(120) DEFAULT NULL,       -- texto de la oferta aplicada
  PRIMARY KEY (`id`),
  KEY `id_venta` (`id_venta`),
  KEY `id_producto` (`id_producto`),
  CONSTRAINT `fk_detalle_venta` FOREIGN KEY (`id_venta`) REFERENCES `ventas` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_detalle_producto` FOREIGN KEY (`id_producto`) REFERENCES `productos` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Contraseñas con password_hash() (bcrypt): admin / cajero / cliente
INSERT IGNORE INTO `usuarios` (`nombre`, `correo`, `password`, `rol`, `telefono`, `codigo_cliente`) VALUES
('Angel Gabriel', 'admin@super.com',   '$2y$10$6ZhKVGMto.24xykmDokOhOh2D2mBCFzQQV.1ivBVzbcjoF3GfukPS', 'admin',   NULL, NULL),
('Caja 01',       'cajero@super.com',  '$2y$10$VRvPv.JG/hE2rvMfOQpOWO9hI3gDCqoif5dQNUIqjgIPRh8EbnOpW', 'cajero',  NULL, NULL),
('María López',   'cliente@super.com', '$2y$10$BHdU7Gm1ziP/yebegjBfFuOvLze3jXXpwvmPBXuCYHQIJaVu3xeHC', 'cliente', '443 123 4567', '944fea4c47c357f33f949882d47dd21e');

INSERT IGNORE INTO `productos` (`codigo_barras`, `nombre`, `categoria`, `precio`, `stock`) VALUES
('7501055300075', 'Leche entera 1 L',            'Lácteos',     28.50, 60),
('7501020515343', 'Yogurt natural 1 kg',         'Lácteos',     42.00, 25),
('7501040090028', 'Queso panela 400 g',          'Lácteos',     79.90, 18),
('7501000111206', 'Pan de caja blanco',          'Panadería',   46.00, 30),
('7501000112456', 'Bolillo (pieza)',             'Panadería',    3.50, 200),
('7501030411123', 'Huevo blanco 18 pzas',        'Abarrotes',   64.00, 40),
('7501058613011', 'Arroz súper extra 1 kg',      'Abarrotes',   32.90, 50),
('7501058614025', 'Frijol negro 1 kg',           'Abarrotes',   38.50, 45),
('7501003150028', 'Aceite vegetal 1 L',          'Abarrotes',   44.90, 35),
('7501055363513', 'Refresco de cola 2 L',        'Bebidas',     36.00, 70),
('7501086801046', 'Agua natural 1.5 L',          'Bebidas',     14.50, 90),
('7501052472012', 'Jugo de naranja 1 L',         'Bebidas',     29.90, 30),
('2000000000011', 'Plátano (kg)',                'Frutas y verduras', 24.90, 80),
('2000000000028', 'Jitomate saladet (kg)',       'Frutas y verduras', 32.00, 60),
('2000000000035', 'Aguacate Hass (kg)',          'Frutas y verduras', 69.00, 25),
('7501026005688', 'Detergente en polvo 1 kg',    'Limpieza',    48.00, 20),
('7501035910119', 'Papel higiénico 4 rollos',    'Limpieza',    39.90, 40),
('7501199413020', 'Jabón de tocador 3 pzas',     'Limpieza',    35.50, 28);

-- Ofertas de ejemplo (vigentes todo 2026-2027)
INSERT INTO `ofertas` (`nombre`, `tipo`, `valor`, `lleva`, `paga`, `id_producto`, `categoria`, `fecha_inicio`, `fecha_fin`)
SELECT * FROM (
  SELECT 'Agua 3x2' AS n, 'nxm' AS t, 0 AS v, 3 AS l, 2 AS p,
         (SELECT id FROM productos WHERE codigo_barras = '7501086801046') AS ip, NULL AS c, '2026-01-01' AS fi, '2027-12-31' AS ff
  UNION ALL SELECT 'Martes de limpieza -15%', 'porcentaje', 15, NULL, NULL, NULL, 'Limpieza', '2026-01-01', '2027-12-31'
  UNION ALL SELECT 'Aguacate a precio especial', 'precio', 59.00, NULL, NULL,
         (SELECT id FROM productos WHERE codigo_barras = '2000000000035'), NULL, '2026-01-01', '2027-12-31'
  UNION ALL SELECT 'Lácteos -10%', 'porcentaje', 10, NULL, NULL, NULL, 'Lácteos', '2026-01-01', '2027-12-31'
) AS semilla
WHERE NOT EXISTS (SELECT 1 FROM `ofertas`);
