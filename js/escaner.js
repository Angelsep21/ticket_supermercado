// Lector de códigos QR reutilizable: cámara, imagen o texto escrito.
// Uso:  Escaner.abrir({ titulo: 'Escanear producto', ayuda: '...', alLeer: (texto) => {...} })
// Botones automáticos: <button data-escanear="destino"> llena el input #destino y, si tiene
// data-enviar, envía su formulario.
window.Escaner = (function () {
    let dlg = null;
    let lector = null;
    let alLeer = null;

    const Lib = () => window.Html5Qrcode || (window.__Html5QrcodeLibrary__ && window.__Html5QrcodeLibrary__.Html5Qrcode);

    function crear() {
        dlg = document.createElement('dialog');
        dlg.className = 'escaner';
        dlg.setAttribute('aria-labelledby', 'escaner-titulo');
        dlg.innerHTML =
            '<div class="escaner-cabeza"><h2 id="escaner-titulo">Escanear QR</h2>' +
            '<button type="button" class="btn btn-sm btn-fantasma" data-cerrar>Cerrar</button></div>' +
            '<p class="escaner-ayuda"></p>' +
            '<div id="escaner-video" class="escaner-video"></div>' +
            '<p class="escaner-estado" role="status">Iniciando cámara…</p>' +
            '<div class="escaner-alternativas">' +
            '  <label class="btn btn-sm btn-fantasma">Leer desde una imagen<input type="file" accept="image/*" hidden></label>' +
            '  <form class="escaner-manual"><label for="escaner-texto" class="sr">Código</label>' +
            '    <input id="escaner-texto" placeholder="…o escribe / pega el código" autocomplete="off">' +
            '    <button class="btn btn-sm" type="submit">Usar</button></form>' +
            '</div>' +
            '<div id="escaner-archivo" hidden></div>';
        document.body.appendChild(dlg);

        dlg.querySelector('[data-cerrar]').addEventListener('click', () => dlg.close());
        dlg.addEventListener('close', detener);
        dlg.querySelector('.escaner-manual').addEventListener('submit', (ev) => {
            ev.preventDefault();
            const t = dlg.querySelector('#escaner-texto').value.trim();
            if (t) entregar(t);
        });
        dlg.querySelector('input[type=file]').addEventListener('change', async (ev) => {
            const archivo = ev.target.files[0];
            ev.target.value = '';
            if (!archivo) return;
            const L = Lib();
            if (!L) { estado('No se pudo cargar el lector de QR.'); return; }
            await detener();
            try {
                const texto = await new L('escaner-archivo').scanFile(archivo, false);
                entregar(texto);
            } catch (e) {
                estado('No se encontró un QR legible en la imagen.');
            }
        });
    }

    function estado(t) { dlg.querySelector('.escaner-estado').textContent = t; }

    async function detener() {
        if (lector) {
            const l = lector;
            lector = null;
            try { if (l.isScanning) await l.stop(); l.clear(); } catch (e) { /* ya estaba detenido */ }
        }
    }

    function entregar(texto) {
        const cb = alLeer;
        dlg.close();
        if (cb) cb(texto.trim());
    }

    function iniciarCamara() {
        const L = Lib();
        if (!L) { estado('No se pudo cargar el lector de cámara. Usa una imagen o escribe el código.'); return; }
        lector = new L('escaner-video');
        lector.start({ facingMode: 'environment' }, { fps: 10, qrbox: { width: 230, height: 230 } },
            (texto) => entregar(texto), () => {})
            .then(() => estado('Apunta la cámara al código QR.'))
            .catch(() => {
                lector = null;
                estado('Sin acceso a la cámara (requiere permiso y abrir el sitio en https o localhost). Usa una imagen o escribe el código.');
            });
    }

    function abrir(opciones) {
        if (!dlg) crear();
        alLeer = opciones.alLeer;
        dlg.querySelector('#escaner-titulo').textContent = opciones.titulo || 'Escanear QR';
        dlg.querySelector('.escaner-ayuda').textContent = opciones.ayuda || '';
        dlg.querySelector('#escaner-texto').value = '';
        estado('Iniciando cámara…');
        dlg.showModal();
        iniciarCamara();
    }

    document.addEventListener('click', (ev) => {
        const b = ev.target.closest('[data-escanear]');
        if (!b) return;
        ev.preventDefault();
        const destino = document.getElementById(b.dataset.escanear);
        abrir({
            titulo: b.dataset.titulo || 'Escanear QR',
            ayuda: b.dataset.ayuda || '',
            alLeer: (texto) => {
                if (!destino) return;
                destino.value = texto;
                destino.dispatchEvent(new Event('input', { bubbles: true }));
                if (b.hasAttribute('data-enviar') && destino.form) destino.form.requestSubmit();
            },
        });
    });

    return { abrir };
})();
