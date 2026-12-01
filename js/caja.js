// Carrito de la caja. Los importes se calculan en centavos para evitar errores de redondeo.
// Las ofertas se aplican igual que en el servidor (la mejor de cada producto, sin acumular);
// el servidor vuelve a calcular todo con los precios y ofertas de la BD (cobrar.php).
(function () {
    const IVA = 0.16;
    const carrito = new Map(); // id -> {id, nombre, precio(centavos), stock, cantidad, ofertas}

    const $ = (s) => document.querySelector(s);
    const lineas = $('#lineas');
    const camposItems = $('#campos-items');
    const pagoCon = $('#pago_con');
    const btnCobrar = $('#btn-cobrar');
    const cambio = $('#cambio');

    const dinero = (c) => '$' + (c / 100).toLocaleString('es-MX', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const metodo = () => document.querySelector('input[name="metodo_pago"]:checked').value;

    // Descuento en centavos de una oferta para un renglón (mismo cálculo que descuentoOferta() en PHP)
    function descuentoOferta(o, precio, cantidad) {
        const bruto = precio * cantidad;
        let d = 0;
        if (o.tipo === 'porcentaje') d = Math.round(bruto * Math.min(100, Math.max(0, o.valor)) / 100);
        else if (o.tipo === 'nxm' && o.lleva >= 2 && o.paga >= 1 && o.paga < o.lleva) d = Math.floor(cantidad / o.lleva) * (o.lleva - o.paga) * precio;
        else if (o.tipo === 'precio') {
            const especial = Math.round(o.valor * 100);
            if (especial > 0 && especial < precio) d = (precio - especial) * cantidad;
        }
        return Math.min(d, bruto);
    }

    function mejorOferta(p) {
        let mejor = { d: 0, o: null };
        p.ofertas.forEach((o) => {
            const d = descuentoOferta(o, p.precio, p.cantidad);
            if (d > mejor.d) mejor = { d, o };
        });
        return mejor;
    }

    function agregar(btn) {
        const id = btn.dataset.id;
        const actual = carrito.get(id);
        const stock = parseInt(btn.dataset.stock, 10);
        if (actual) {
            if (actual.cantidad < stock) actual.cantidad++;
        } else {
            carrito.set(id, {
                id, stock, cantidad: 1,
                nombre: btn.dataset.nombre,
                precio: Math.round(parseFloat(btn.dataset.precio) * 100),
                ofertas: JSON.parse(btn.dataset.ofertas || '[]'),
            });
        }
        render();
    }

    function totales() {
        let bruto = 0, descuento = 0;
        carrito.forEach((p) => { bruto += p.precio * p.cantidad; descuento += mejorOferta(p).d; });
        return { bruto, descuento, total: bruto - descuento };
    }

    function render() {
        lineas.innerHTML = '';
        camposItems.innerHTML = '';
        let articulos = 0;

        if (carrito.size === 0) {
            const li = document.createElement('li');
            li.className = 'vacio';
            li.textContent = 'Aún no hay productos.';
            lineas.appendChild(li);
        }

        carrito.forEach((p) => {
            articulos += p.cantidad;
            const li = document.createElement('li');
            li.className = 'linea';
            li.dataset.id = p.id;

            const nombre = document.createElement('span');
            nombre.className = 'ln-nombre';
            nombre.textContent = p.nombre;
            const importe = document.createElement('span');
            importe.className = 'ln-importe';
            importe.textContent = dinero(p.precio * p.cantidad);

            const ctrl = document.createElement('span');
            ctrl.className = 'ln-ctrl';
            const menos = document.createElement('button');
            menos.type = 'button'; menos.textContent = '−'; menos.className = 'menos'; menos.setAttribute('aria-label', 'Quitar uno');
            menos.onclick = () => { p.cantidad--; if (p.cantidad < 1) carrito.delete(p.id); render(); };
            const cant = document.createElement('span');
            cant.className = 'cantidad';
            cant.textContent = p.cantidad + ' × ' + dinero(p.precio);
            const mas = document.createElement('button');
            mas.type = 'button'; mas.textContent = '+'; mas.className = 'mas'; mas.setAttribute('aria-label', 'Agregar uno');
            mas.disabled = p.cantidad >= p.stock;
            mas.onclick = () => { if (p.cantidad < p.stock) { p.cantidad++; render(); } };
            const quitar = document.createElement('button');
            quitar.type = 'button'; quitar.textContent = 'quitar'; quitar.className = 'quitar';
            quitar.onclick = () => { carrito.delete(p.id); render(); };
            ctrl.append(menos, cant, mas, quitar);

            li.append(nombre, importe, ctrl);

            const m = mejorOferta(p);
            if (m.d > 0) {
                const of = document.createElement('span');
                of.className = 'ln-oferta';
                of.textContent = m.o.etiqueta;
                const d = document.createElement('span');
                d.className = 'ln-oferta ln-importe';
                d.textContent = '-' + dinero(m.d);
                li.append(of, d);
            } else if (p.ofertas.length) {
                const pista = document.createElement('span');
                pista.className = 'ln-pista';
                pista.textContent = 'Oferta disponible: ' + p.ofertas.map((o) => o.texto).join(', ');
                li.append(pista);
            }
            lineas.appendChild(li);

            const oculto = document.createElement('input');
            oculto.type = 'hidden';
            oculto.name = 'items[' + p.id + ']';
            oculto.value = p.cantidad;
            camposItems.appendChild(oculto);
        });

        const t = totales();
        const subtotal = Math.round(t.total / (1 + IVA));
        $('#t-bruto').textContent = dinero(t.bruto);
        $('#t-descuento').textContent = '-' + dinero(t.descuento);
        $('#t-descuento').parentElement.classList.toggle('activo', t.descuento > 0);
        $('#t-subtotal').textContent = dinero(subtotal);
        $('#t-iva').textContent = dinero(t.total - subtotal);
        $('#t-total').textContent = dinero(t.total);
        $('#num-articulos').textContent = articulos + ' art.';
        actualizarPago();
    }

    function actualizarPago() {
        const total = totales().total;
        const esEfectivo = metodo() === 'efectivo';
        $('#campo-pago').style.display = esEfectivo ? '' : 'none';
        pagoCon.required = esEfectivo;

        let ok = total > 0;
        if (esEfectivo) {
            const pago = Math.round((parseFloat(pagoCon.value) || 0) * 100);
            const diferencia = pago - total;
            cambio.style.display = '';
            cambio.classList.toggle('falta', diferencia < 0);
            cambio.firstElementChild.textContent = diferencia < 0 ? 'Falta' : 'Cambio';
            cambio.lastElementChild.textContent = dinero(Math.abs(diferencia));
            ok = ok && diferencia >= 0;
        } else {
            cambio.style.display = 'none';
        }
        btnCobrar.disabled = !ok;
    }

    // Agrega por código de barras o por el texto del QR del producto
    // ("Código de barras: …", o la URL anterior con ?codigo=)
    function codigoDe(texto) {
        texto = texto.trim();
        const m = texto.match(/barras:\s*(\d{4,20})(?!\d)/i);
        if (m) return m[1];
        try {
            const u = new URL(texto);
            if (u.searchParams.get('codigo')) return u.searchParams.get('codigo');
        } catch (e) { /* no es URL */ }
        return texto;
    }
    const aviso = $('#aviso-escaneo');
    function agregarPorCodigo(texto) {
        const codigo = codigoDe(texto);
        const btn = document.querySelector('.producto[data-codigo="' + CSS.escape(codigo) + '"]');
        if (!btn) { mostrarAviso('El código "' + codigo + '" no corresponde a ningún producto.'); return false; }
        if (btn.disabled) { mostrarAviso(btn.dataset.nombre + ' está agotado.'); return false; }
        aviso.hidden = true;
        agregar(btn);
        return true;
    }
    function mostrarAviso(t) { aviso.textContent = t; aviso.hidden = false; }

    // Clic en un producto
    document.querySelectorAll('.producto').forEach((b) => b.addEventListener('click', () => agregar(b)));

    // Filtro por texto y categoría
    let categoria = '';
    function filtrar() {
        const q = $('#buscar').value.trim().toLowerCase();
        document.querySelectorAll('.producto').forEach((b) => {
            const coincide = (!q || b.dataset.nombre.toLowerCase().includes(q) || b.dataset.codigo.includes(q))
                && (!categoria || b.dataset.cat === categoria);
            b.style.display = coincide ? '' : 'none';
        });
    }
    $('#buscar').addEventListener('input', filtrar);
    // Enter con un código de barras exacto (o la URL del QR) = lector de código de barras
    $('#buscar').addEventListener('keydown', (ev) => {
        if (ev.key !== 'Enter') return;
        ev.preventDefault();
        if (ev.target.value.trim() && agregarPorCodigo(ev.target.value)) {
            ev.target.value = '';
            filtrar();
        }
    });
    document.querySelectorAll('#categorias button').forEach((b) => b.addEventListener('click', () => {
        document.querySelectorAll('#categorias button').forEach((x) => x.classList.remove('activo'));
        b.classList.add('activo');
        categoria = b.dataset.cat;
        filtrar();
    }));

    $('#btn-escanear-producto').addEventListener('click', () => {
        if (!window.Escaner) { mostrarAviso('El lector de QR no se pudo cargar.'); return; }
        Escaner.abrir({
            titulo: 'QR del producto',
            ayuda: 'Escanea la etiqueta QR del producto para agregarlo al ticket.',
            alLeer: (texto) => {
                // en pantallas angostas el ticket queda debajo del catálogo: se muestra tras escanear
                if (agregarPorCodigo(texto) && window.innerWidth < 980) {
                    $('#form-venta').scrollIntoView({ behavior: 'smooth', block: 'start' });
                }
            },
        });
    });

    document.querySelectorAll('input[name="metodo_pago"]').forEach((r) => r.addEventListener('change', actualizarPago));
    pagoCon.addEventListener('input', actualizarPago);
    $('#btn-vaciar').addEventListener('click', () => { carrito.clear(); if (pagoCon.type !== 'hidden') pagoCon.value = ''; render(); });
    $('#form-venta').addEventListener('submit', (ev) => {
        if (btnCobrar.disabled) ev.preventDefault();
        else btnCobrar.disabled = true; // evita doble cobro
    });

    // Cliente: leer su QR o registrarlo como cliente nuevo con esta compra.
    // El bloque oculto queda deshabilitado: no se valida ni se envía.
    const bloqueQR = $('#bloque-cliente-qr');
    const bloqueNuevo = $('#bloque-cliente-nuevo');
    function modoClienteNuevo(nuevo) {
        if (!bloqueQR || !bloqueNuevo) return;
        bloqueQR.hidden = nuevo;
        $('#cliente').disabled = nuevo;
        bloqueNuevo.hidden = !nuevo;
        bloqueNuevo.disabled = !nuevo;
        (nuevo ? $('#nuevo_nombre') : $('#cliente')).focus();
    }
    if (bloqueQR) {
        $('#btn-cliente-nuevo').addEventListener('click', () => modoClienteNuevo(true));
        $('#btn-cliente-qr').addEventListener('click', () => modoClienteNuevo(false));
    }

    // Cobro rechazado por el servidor: se recupera el carrito y lo que se había capturado
    const previa = $('#form-venta').dataset.previa ? JSON.parse($('#form-venta').dataset.previa) : null;
    if (previa) {
        Object.entries(previa.items || {}).forEach(([id, cantidad]) => {
            const btn = document.querySelector('.producto[data-id="' + CSS.escape(id) + '"]');
            if (!btn || btn.disabled) return;
            for (let i = 0; i < cantidad; i++) agregar(btn);
        });
        const radio = document.querySelector('input[name="metodo_pago"][value="' + CSS.escape(previa.metodo || '') + '"]');
        if (radio) radio.checked = true;
        if (pagoCon.type !== 'hidden' && previa.pago_con) pagoCon.value = previa.pago_con;
        if (previa.cliente && $('#cliente')) $('#cliente').value = previa.cliente;
    }

    window.Caja = { agregarPorCodigo };
    render();
})();
