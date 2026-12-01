"""
Pruebas de extremo a extremo (Playwright) del sistema Ticket Supermercado.
Cada paso toma una captura en la carpeta evidencias/.

Requisitos:  pip install playwright pymupdf  &&  python -m playwright install chromium
Servidor:    C:\\xampp\\php\\php.exe -S 127.0.0.1:8090 -t "ticket supermercado"
Ejecutar:    python tests/test_e2e.py
"""
import re
import subprocess
import sys
from pathlib import Path

import pymupdf
from playwright.sync_api import sync_playwright, expect

BASE = "http://127.0.0.1:8090"
EVID = Path(__file__).resolve().parent.parent / "evidencias"
EVID.mkdir(exist_ok=True)
resultados = []
n = 0


def captura(page, nombre, completa=True):
    global n
    n += 1
    ruta = EVID / f"{n:02d}_{nombre}.png"
    page.screenshot(path=str(ruta), full_page=completa)
    return ruta.name


def paso(descripcion, fn):
    try:
        archivo = fn()
        resultados.append(("OK", descripcion, archivo))
        print(f"  [OK]    {descripcion}  -> {archivo}")
    except Exception as ex:  # se registra y se continúa con los demás pasos
        resultados.append(("FALLA", descripcion, str(ex).splitlines()[0]))
        print(f"  [FALLA] {descripcion}: {ex}")


def login(page, correo, password):
    page.goto(f"{BASE}/login.php")
    page.fill("#correo", correo)
    page.fill("#password", password)
    page.click("button[type=submit]")


def total_ticket(page):
    return page.locator("#t-total").inner_text()


# Base de datos limpia para que los totales y el stock esperados sean exactos
MYSQL = r"C:\xampp\mysql\bin\mysql.exe"
SQL = Path(__file__).resolve().parent.parent / "supermercado.sql"
subprocess.run([MYSQL, "-u", "root", "-e", "DROP DATABASE IF EXISTS supermercado"], check=True)
with open(SQL, "rb") as f:
    subprocess.run([MYSQL, "-u", "root"], stdin=f, check=True)
for viejo in EVID.glob("*.png"):
    viejo.unlink()

with sync_playwright() as p:
    navegador = p.chromium.launch()
    ctx = navegador.new_context(viewport={"width": 1440, "height": 900}, locale="es-MX")
    page = ctx.new_page()
    page.on("dialog", lambda d: d.accept())  # confirmaciones de eliminar

    print("== Inicio de sesión ==")

    def t_login_vista():
        page.goto(f"{BASE}/index.php")
        expect(page).to_have_url(re.compile(r"login\.php$"))  # sin sesión redirige
        expect(page.locator("h2")).to_have_text("Abrir caja")
        return captura(page, "login")
    paso("Sin sesión redirige al login", t_login_vista)

    def t_login_error():
        login(page, "admin@super.com", "incorrecta")
        expect(page.locator(".aviso-error")).to_contain_text("incorrectos")
        return captura(page, "login_error")
    paso("Contraseña incorrecta muestra error", t_login_error)

    def t_login_ok():
        login(page, "admin@super.com", "admin")
        expect(page).to_have_url(re.compile(r"index\.php$"))
        expect(page.locator(".chip")).to_have_text("admin")
        return captura(page, "caja_admin")
    paso("Login de administrador abre la caja", t_login_ok)

    print("== Caja / punto de venta ==")

    def t_filtro():
        page.click("#categorias button[data-cat='Lácteos']")
        visibles = page.locator(".producto:visible")
        expect(visibles).to_have_count(3)
        archivo = captura(page, "filtro_categoria_lacteos")
        page.click("#categorias button[data-cat='']")
        page.fill("#buscar", "arroz")
        expect(page.locator(".producto:visible")).to_have_count(1)
        page.fill("#buscar", "")
        page.dispatch_event("#buscar", "input")
        return archivo
    paso("Filtro por categoría y búsqueda", t_filtro)

    def t_carrito():
        page.click(".producto[data-nombre='Leche entera 1 L']")
        page.click(".producto[data-nombre='Leche entera 1 L']")
        page.click(".producto[data-nombre='Pan de caja blanco']")
        page.click(".producto[data-nombre='Aguacate Hass (kg)']")
        expect(page.locator(".linea")).to_have_count(3)
        # 2 x 28.50 + 46.00 + 69.00 = 172.00
        expect(page.locator("#t-total")).to_have_text("$172.00")
        expect(page.locator("#t-subtotal")).to_have_text("$148.28")
        expect(page.locator("#t-iva")).to_have_text("$23.72")
        return captura(page, "carrito_con_productos")
    paso("Agregar productos calcula subtotal, IVA y total", t_carrito)

    def t_cantidades():
        linea = page.locator(".linea", has_text="Aguacate")
        linea.locator(".mas").click()
        expect(page.locator("#t-total")).to_have_text("$241.00")
        linea.locator(".menos").click()
        expect(page.locator("#t-total")).to_have_text("$172.00")
        return captura(page, "cantidades_mas_menos", completa=False)
    paso("Botones + / − modifican la cantidad", t_cantidades)

    def t_pago_insuficiente():
        page.fill("#pago_con", "100")
        expect(page.locator("#cambio")).to_contain_text("Falta")
        expect(page.locator("#cambio")).to_contain_text("$72.00")
        expect(page.locator("#btn-cobrar")).to_be_disabled()
        return captura(page, "pago_insuficiente")
    paso("Pago insuficiente bloquea el cobro", t_pago_insuficiente)

    def t_pago_ok():
        page.fill("#pago_con", "200")
        expect(page.locator("#cambio")).to_contain_text("Cambio")
        expect(page.locator("#cambio")).to_contain_text("$28.00")
        expect(page.locator("#btn-cobrar")).to_be_enabled()
        return captura(page, "pago_con_cambio")
    paso("Pago suficiente calcula el cambio", t_pago_ok)

    ticket_url = {}

    def t_cobrar():
        page.click("#btn-cobrar")
        expect(page).to_have_url(re.compile(r"ticket\.php\?id=\d+&nuevo=1"))
        expect(page.locator(".aviso-ok")).to_contain_text("$28.00")
        expect(page.locator(".ticket")).to_contain_text("TOTAL:")
        expect(page.locator(".ticket .total")).to_contain_text("$172.00")
        expect(page.locator(".ticket svg")).to_be_visible()
        ticket_url["id"] = re.search(r"id=(\d+)", page.url).group(1)
        return captura(page, "ticket_generado")
    paso("Cobrar genera el ticket con QR", t_cobrar)

    def t_ticket_cerca():
        global n
        n += 1
        nombre = f"{n:02d}_ticket_detalle.png"
        page.locator(".ticket").screenshot(path=str(EVID / nombre))
        return nombre
    paso("Detalle del ticket (acercamiento)", t_ticket_cerca)

    def t_pdf():
        resp = page.request.get(f"{BASE}/ticket_pdf.php?id={ticket_url['id']}")
        assert resp.status == 200, resp.status
        assert resp.headers["content-type"].startswith("application/pdf")
        pdf_path = EVID / f"ticket_T-{int(ticket_url['id']):06d}.pdf"
        pdf_path.write_bytes(resp.body())
        doc = pymupdf.open(pdf_path)
        texto = doc[0].get_text()
        assert "TOTAL:" in texto and "$172.00" in texto, texto
        assert abs(doc[0].rect.width - 80 * 72 / 25.4) < 1, "el ancho debe ser 80 mm"
        global n
        n += 1
        nombre = f"{n:02d}_ticket_pdf_80mm.png"
        doc[0].get_pixmap(dpi=200).save(str(EVID / nombre))
        return nombre + " + " + pdf_path.name
    paso("Ticket PDF de 80 mm con total correcto", t_pdf)

    def t_codigo_barras():
        page.goto(f"{BASE}/index.php")
        page.fill("#buscar", "7501055363513")  # refresco de cola
        page.press("#buscar", "Enter")
        page.fill("#buscar", "7501055363513")
        page.press("#buscar", "Enter")
        expect(page.locator(".linea")).to_have_count(1)
        expect(page.locator(".linea .cantidad")).to_contain_text("2 ×")
        expect(page.locator("#t-total")).to_have_text("$72.00")
        return captura(page, "lector_codigo_barras")
    paso("Lector de código de barras (Enter) agrega el producto", t_codigo_barras)

    def t_tarjeta():
        page.click(".metodos label:has-text('Tarjeta')")
        expect(page.locator("input[value=tarjeta]")).to_be_checked()
        expect(page.locator("#campo-pago")).to_be_hidden()
        expect(page.locator("#btn-cobrar")).to_be_enabled()
        archivo = captura(page, "pago_con_tarjeta")
        page.click("#btn-cobrar")
        expect(page.locator(".ticket")).to_contain_text("tarjeta")
        expect(page.locator(".ticket")).to_contain_text("Cambio:")
        captura(page, "ticket_tarjeta")
        return archivo
    paso("Venta con tarjeta (sin cambio)", t_tarjeta)

    def t_stock_servidor():
        # Se altera el formulario para pedir más de lo que hay: el servidor debe rechazarlo
        page.goto(f"{BASE}/index.php")
        page.click(".producto[data-nombre='Queso panela 400 g']")
        page.fill("#pago_con", "999999")
        page.evaluate("document.querySelector('#campos-items input').value = '9999'")
        page.click("#btn-cobrar")
        expect(page.locator("#error-venta")).to_contain_text("Stock insuficiente")
        return captura(page, "validacion_stock_servidor")
    paso("El servidor rechaza una venta sin stock", t_stock_servidor)

    print("== Historial de tickets ==")

    def t_historial():
        page.click("nav a:has-text('Tickets')")
        expect(page.locator("tbody tr")).to_have_count(2)
        expect(page.locator("#r-total")).to_have_text("$244.00")  # 172 + 72
        return captura(page, "historial_tickets")
    paso("Historial muestra 2 tickets y venta total $244.00", t_historial)

    print("== Productos (CRUD) ==")

    def t_stock_descontado():
        page.click("nav a:has-text('Productos')")
        fila = page.locator("tr[data-codigo='7501055300075']")  # leche: 60 - 2
        expect(fila.locator("td").nth(4)).to_have_text("58")
        return captura(page, "productos_stock_descontado")
    paso("El stock se descontó tras la venta (leche 60 → 58)", t_stock_descontado)

    def t_agregar():
        page.fill("#codigo_barras", "7509999000017")
        page.fill("#nombre", "Café molido 400 g")
        page.fill("#categoria", "Abarrotes")
        page.fill("#precio", "89.90")
        page.fill("#stock", "15")
        archivo = captura(page, "producto_formulario_alta", completa=False)
        page.click("#form-producto button[type=submit]")
        expect(page.locator(".aviso-ok")).to_have_text("Producto agregado.")
        expect(page.locator("tr[data-codigo='7509999000017']")).to_be_visible()
        captura(page, "producto_agregado")
        return archivo
    paso("Agregar producto", t_agregar)

    def t_duplicado():
        page.fill("#codigo_barras", "7509999000017")
        page.fill("#nombre", "Duplicado")
        page.fill("#categoria", "Abarrotes")
        page.fill("#precio", "10")
        page.fill("#stock", "1")
        page.click("#form-producto button[type=submit]")
        expect(page.locator(".aviso-error")).to_contain_text("Ya existe")
        return captura(page, "producto_codigo_duplicado", completa=False)
    paso("Código de barras duplicado es rechazado", t_duplicado)

    def t_editar():
        page.goto(f"{BASE}/productos.php")
        page.locator("tr[data-codigo='7509999000017'] a:has-text('Editar')").click()
        expect(page.locator("#form-producto h2")).to_contain_text("Editar producto")
        page.fill("#precio", "94.50")
        archivo = captura(page, "producto_editar", completa=False)
        page.click("#form-producto button[type=submit]")
        expect(page.locator(".aviso-ok")).to_have_text("Producto actualizado.")
        expect(page.locator("tr[data-codigo='7509999000017'] td").nth(3)).to_have_text("$94.50")
        return archivo
    paso("Editar producto (precio 89.90 → 94.50)", t_editar)

    def t_en_caja():
        page.goto(f"{BASE}/index.php")
        page.fill("#buscar", "café")
        expect(page.locator(".producto:visible")).to_have_count(1)
        return captura(page, "producto_nuevo_en_caja", completa=False)
    paso("El producto nuevo aparece en la caja", t_en_caja)

    def t_eliminar():
        page.goto(f"{BASE}/productos.php")
        page.locator("tr[data-codigo='7509999000017'] button:has-text('Eliminar')").click()
        expect(page.locator(".aviso-ok")).to_have_text("Producto eliminado.")
        expect(page.locator("tr[data-codigo='7509999000017']")).to_have_count(0)
        return captura(page, "producto_eliminado", completa=False)
    paso("Eliminar producto", t_eliminar)

    print("== Roles ==")

    def t_cajero():
        page.click("a:has-text('Salir')")
        expect(page).to_have_url(re.compile(r"login\.php$"))
        login(page, "cajero@super.com", "cajero")
        expect(page.locator(".chip")).to_have_text("cajero")
        expect(page.locator("nav a:has-text('Productos')")).to_have_count(0)
        return captura(page, "caja_cajero", completa=False)
    paso("Cajero no ve el menú Productos", t_cajero)

    def t_cajero_bloqueado():
        page.goto(f"{BASE}/productos.php")
        expect(page).to_have_url(re.compile(r"msg=sinpermiso"))
        expect(page.locator(".aviso-error")).to_contain_text("Solo el administrador")
        return captura(page, "cajero_sin_permiso", completa=False)
    paso("Cajero no puede entrar a productos.php", t_cajero_bloqueado)

    def t_404():
        page.goto(f"{BASE}/ticket.php?id=999999")
        expect(page.locator(".aviso-error")).to_contain_text("No existe")
        return captura(page, "ticket_inexistente", completa=False)
    paso("Ticket inexistente muestra mensaje", t_404)

    print("== Responsivo ==")

    def t_movil():
        movil = navegador.new_context(viewport={"width": 390, "height": 844}, device_scale_factor=2,
                                      storage_state=ctx.storage_state())
        pm = movil.new_page()
        pm.goto(f"{BASE}/ticket.php?id={ticket_url['id']}")
        ancho = pm.evaluate("document.documentElement.scrollWidth")
        assert ancho <= 390, f"scroll horizontal: {ancho}px"
        archivo = captura(pm, "movil_ticket")
        pm.goto(f"{BASE}/index.php")
        captura(pm, "movil_caja", completa=False)
        movil.close()
        return archivo
    paso("Vista móvil sin scroll horizontal", t_movil)

    navegador.close()

ok = sum(1 for r in resultados if r[0] == "OK")
resumen = [f"Pruebas E2E: {ok} pasadas, {len(resultados) - ok} fallidas", ""]
resumen += [f"[{r[0]}] {r[1]}  ->  {r[2]}" for r in resultados]
(EVID / "resultado_pruebas_e2e.txt").write_text("\n".join(resumen), encoding="utf-8")
print("\n" + resumen[0])
sys.exit(0 if ok == len(resultados) else 1)
