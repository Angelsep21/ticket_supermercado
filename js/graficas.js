// Gráficas con Chart.js a partir del atributo data-grafica de cada <canvas>:
//   {"tipo":"barras"|"linea", "etiquetas":[...], "valores":[...], "formato":"dinero"|"numero",
//    "horizontal":bool, "colores":"categorico"|undefined, "nombre":"Serie"}
// Una sola serie usa el verde de góndola; "categorico" usa la paleta fija (orden, nunca cíclica).
(function () {
    const VERDE = '#0d5137';
    const CATEGORICO = ['#2a78d6', '#eb6834', '#1baf7a', '#eda100', '#e87ba4', '#008300', '#6250d6', '#e34948'];
    const TINTA_2 = '#4f6157';
    const REJILLA = '#e3e9e5';

    const fmt = {
        dinero: (v) => '$' + Number(v).toLocaleString('es-MX', { minimumFractionDigits: 2, maximumFractionDigits: 2 }),
        dineroCorto: (v) => '$' + Number(v).toLocaleString('es-MX', { maximumFractionDigits: 0 }),
        numero: (v) => Number(v).toLocaleString('es-MX'),
    };

    function dibujar(canvas) {
        const cfg = JSON.parse(canvas.dataset.grafica);
        const esDinero = cfg.formato === 'dinero';
        const horizontal = !!cfg.horizontal;
        // colores: arreglo fijo por entidad (p. ej. efectivo/tarjeta) o un solo verde
        const colores = Array.isArray(cfg.colores) ? cfg.colores
            : cfg.colores === 'categorico' ? cfg.etiquetas.map((_, i) => CATEGORICO[i % CATEGORICO.length])
            : VERDE;

        if (!cfg.valores.length || cfg.valores.every((v) => Number(v) === 0)) {
            canvas.replaceWith(Object.assign(document.createElement('p'), { className: 'sin-datos', textContent: 'Sin datos en este periodo.' }));
            return;
        }

        const ejeValor = {
            beginAtZero: true,
            grid: { color: REJILLA, drawTicks: false },
            border: { display: false },
            ticks: { color: TINTA_2, padding: 6, precision: esDinero ? undefined : 0, callback: (v) => (esDinero ? fmt.dineroCorto(v) : fmt.numero(v)) },
        };
        const ejeCategoria = {
            grid: { display: false },
            border: { color: '#cdd7d0' },
            ticks: { color: TINTA_2, autoSkip: true, maxRotation: 0 },
        };

        const linea = cfg.tipo === 'linea';
        new Chart(canvas, {
            type: linea ? 'line' : 'bar',
            data: {
                labels: cfg.etiquetas,
                datasets: [{
                    label: cfg.nombre || '',
                    data: cfg.valores,
                    backgroundColor: linea ? 'rgba(13, 81, 55, .08)' : colores,
                    borderColor: linea ? VERDE : '#fff',
                    borderWidth: linea ? 2 : 0,
                    borderRadius: linea ? 0 : 4,
                    borderSkipped: 'start',
                    maxBarThickness: 32,
                    categoryPercentage: 0.8,
                    fill: linea,
                    tension: 0.25,
                    pointRadius: linea ? 0 : undefined,
                    pointHoverRadius: 5,
                    pointHitRadius: 12,
                }],
            },
            options: {
                indexAxis: horizontal ? 'y' : 'x',
                responsive: true,
                maintainAspectRatio: false,
                interaction: { mode: 'index', intersect: false },
                animation: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? false : { duration: 400 },
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        backgroundColor: '#13241b',
                        padding: 10,
                        displayColors: false,
                        callbacks: { label: (c) => (cfg.nombre ? cfg.nombre + ': ' : '') + (esDinero ? fmt.dinero(c.raw) : fmt.numero(c.raw)) },
                    },
                },
                scales: horizontal ? { x: ejeValor, y: ejeCategoria } : { x: ejeCategoria, y: ejeValor },
                font: { family: "'Bricolage Grotesque', system-ui, sans-serif" },
            },
        });
    }

    function iniciar() {
        const lienzos = document.querySelectorAll('canvas[data-grafica]');
        if (!window.Chart) {
            lienzos.forEach((c) => c.replaceWith(Object.assign(document.createElement('p'), {
                className: 'sin-datos', textContent: 'No se pudo cargar la librería de gráficas (sin internet). Los datos están en las tablas.',
            })));
            return;
        }
        Chart.defaults.font.family = "'Bricolage Grotesque', system-ui, sans-serif";
        lienzos.forEach(dibujar);
    }

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', iniciar);
    else iniciar();
})();
