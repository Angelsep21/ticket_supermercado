# Ticket Supermercado — "La Canasta"

Punto de venta en PHP + MySQL que registra la compra y genera el **ticket de venta**
(vista en pantalla estilo papel térmico, impresión y **PDF de 80 mm** con FPDF y código QR).

Reutiliza lo de la carpeta `programacion web`: **FPDF** (`fpdf/`), **phpqrcode** (`phpqrcode/`),
conexión **PDO**, login con sesión y roles. Las pruebas en el navegador usan **Playwright**.

## Funciones

### Rol administrador
| Módulo | Archivo | Qué hace |
|---|---|---|
| Caja | `index.php`, `js/caja.js`, `cobrar.php` | Catálogo, lector de código de barras / QR de producto; cliente opcional: se lee su QR o, si es nuevo, se registra al pagar (nombre, teléfono y correo opcionales) y el ticket muestra su QR; aplica la mejor oferta vigente por producto; efectivo o tarjeta. Si el cobro se rechaza, la caja recupera el carrito |
| Ofertas | `ofertas.php` | CRUD de ofertas: % de descuento, NxM (3x2, 2x1) o precio especial, por producto o categoría, con vigencia y activar/desactivar |
| Ticket + XML | `ticket.php`, `ticket_pdf.php`, `ticket_xml.php` | Ticket con descuentos, UUID y sello; PDF de 80 mm; descarga del **XML sellado** (HMAC-SHA256) |
| Validar | `validar.php` | Detecta tickets **apócrifos** leyendo el QR (cámara, imagen o texto), subiendo/pegando el XML, por folio o **todos los tickets** |
| Dashboard | `dashboard.php`, `dashboard_pdf.php` | Estadísticos en gráficas (Chart.js) y tablas por periodo o toda la BD; PDF del periodo y PDF de toda la BD con todos los registros |
| Productos | `productos.php`, `etiquetas.php` | CRUD con QR por producto y etiquetas QR para imprimir |
| Clientes | `clientes.php` | CRUD de clientes con su QR personal (regenerable); el correo y la contraseña son opcionales (sin ellos el cliente solo usa su QR) |
| Cajeros | `cajeros.php` | Perfiles de cajero (pestaña junto a Clientes): alta, edición, cambio de contraseña y baja; tickets cobrados y total vendido por cajero |
| Fichas | `registro.php`, `registro_pdf.php` | Ficha por producto/cliente: información, QR con sus datos (en Buscar QR abre la ficha), gráficas propias y PDF (uno o todos) |
| Buscar QR | `buscar.php` | Escanea cualquier QR (producto, cliente, ticket) o busca por texto y abre el registro |
| Tickets | `ventas.php` | Historial por día, por folio o todos; PDF, XML y validación |

### Rol cliente
| Módulo | Archivo | Qué hace |
|---|---|---|
| Comprar | `index.php` (autoservicio) | Escanea el QR de la etiqueta de cada producto, ofertas automáticas, paga con tarjeta |
| Mis tickets | `historial.php` | Historial de compras y su QR personal; el personal escanea ese QR (o abre `historial.php?c=<código>`) para ver el historial |
| Crear cuenta | `crear_cuenta.php` | Registro de cliente con QR |

### Cómo funciona el sello anti-apócrifos
Al cobrar se arma el XML del ticket y se calcula `Sello = HMAC-SHA256(cadena original, CLAVE_SELLO)`.
La cadena original une UUID, folio, fecha, totales, RFC y cada concepto. El QR impreso lleva en
texto el folio, la fecha, los artículos, el total, el UUID y los últimos 8 caracteres del sello. Al validar
se recalcula el sello: si alguien cambió un dato del XML, del QR o de la base de datos, deja de coincidir → **APÓCRIFO**.
Cambia la llave en producción con la variable de entorno `SELLO_CLAVE`.

### Contenido de los QR
Todos los QR llevan **texto** (no una URL), así que cualquier lector del celular muestra la información
básica **sin internet**:

| QR | Lo que ve el celular | Lo que hace el escáner del sistema |
|---|---|---|
| Ticket | Folio, fecha, artículos, total, pago, ahorro, UUID y sello | `validar.php` / Buscar QR: validación completa |
| Producto (etiqueta, ficha) | Nombre, categoría, precio y código de barras | Caja: lo agrega al ticket · Buscar QR: abre su ficha |
| Ficha de cliente | Nombre, correo, teléfono, cliente desde y número de cliente | Buscar QR: abre su ficha |
| QR personal del cliente | Nombre, cliente desde y código de cliente | Caja: liga la compra · Historial / Buscar QR |

Los QR anteriores con URL (tickets o etiquetas ya impresos) se siguen aceptando. El único QR que sigue
siendo enlace es el mini QR «PDF» de la ficha (descargar un PDF requiere conexión); para él se usa `APP_URL`
(p. ej. `http://192.168.1.50/ticket_supermercado`). Para usar la cámara desde el navegador del celular
se requiere **https o localhost**; también se puede leer el QR desde una foto o escribir el código.

## Instalación (XAMPP)
1. Copiar la carpeta a `C:\xampp\htdocs\ticket_supermercado` (o usar el servidor de PHP, abajo).
2. Iniciar MySQL e importar `supermercado.sql` en phpMyAdmin (o `mysql -u root < supermercado.sql`).
   Si ya tenías la BD instalada: `C:\xampp\php\php.exe instalar\migrar_v3.php` (permite clientes sin correo,
   registrados en caja). Si aún es la versión 1 con ventas, antes: `C:\xampp\php\php.exe instalar\migrar_v2.php`
   (agrega lo nuevo y sella los tickets anteriores).
3. Copiar `model/config.ejemplo.php` como `model/config.php` y escribir una llave del sello propia
   (`model/config.php` guarda la llave y las contraseñas; **no se sube a GitHub**).
4. Abrir `http://localhost/ticket_supermercado/login.php`.

Sin Apache: `C:\xampp\php\php.exe -S 127.0.0.1:8090 -t "ticket supermercado"` → `http://127.0.0.1:8090`

| Usuario | Contraseña | Rol |
|---|---|---|
| admin@super.com | admin | Administrador (todo) |
| cajero@super.com | cajero | Cajero (caja, tickets, historial de cliente, validar) |
| cliente@super.com | cliente | Cliente (comprar por QR, mis tickets) |

Cada usuario cambia su contraseña en **Mi cuenta** (clic en su nombre, arriba a la derecha).

## Publicar en internet (GitHub + hosting gratis)
GitHub Pages solo sirve páginas estáticas (HTML, CSS y JS) y este sistema necesita PHP y MySQL, así que
el **código** va en GitHub y el **sistema** funciona en un hosting gratuito con PHP y MySQL (p. ej. InfinityFree).

1. Preparar el paquete (queda en `publicar/`, que no se sube a GitHub):
   `powershell -ExecutionPolicy Bypass -File instalar\preparar_hosting.ps1`
   - `publicar/supermercado_hosting.sql`: la base de datos sin `CREATE DATABASE` (el hosting ya te da una).
   - `publicar/ticket_supermercado.zip`: el sistema, con `model/config.php` y una llave del sello nueva.
2. En el hosting crea tu cuenta y tu sitio (subdominio gratis), y en **MySQL Databases** crea una base de datos.
   Anota el servidor MySQL, el nombre de la base, el usuario y la contraseña.
3. Abre **phpMyAdmin** desde el panel, entra a esa base y en **Importar** sube `supermercado_hosting.sql`.
4. En el **administrador de archivos**, entra a `htdocs`, sube `ticket_supermercado.zip` y descomprímelo ahí
   (o sube con FileZilla el contenido del ZIP ya descomprimido).
5. Edita `htdocs/model/config.php` y escribe los 4 datos de la base de datos.
6. Abre tu sitio, entra como administrador y **cambia la contraseña en Mi cuenta**. Cambia también la del
   cajero (Clientes → Cajeros) y la del cliente de prueba (Clientes): sus contraseñas están en este README público.
7. Activa el certificado SSL gratis del hosting (https): la cámara del celular solo funciona con https.

En internet la pantalla de inicio de sesión no muestra los usuarios de prueba (`mostrar_usuarios_prueba` en `model/config.php`).

## Pruebas
```
C:\xampp\php\php.exe tests\test_unitarias.php      # 74 pruebas de la lógica, los QR y el cliente nuevo en caja (BD supermercado_test)
python tests\test_e2e.py                            # 25 pruebas en el navegador + capturas
```
> `test_e2e.py` **reinicia la BD `supermercado`** para que los totales esperados sean exactos.
> Es de la versión 1: con las ofertas de ejemplo algunos totales esperados cambian.

Resultados y capturas en `evidencias/` (`resultado_pruebas_*.txt`, `01_…png` a `28_…png`, PDF del ticket).
