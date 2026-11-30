/**
 * Gráficos de reportes (Paso 8).
 * Cada <canvas data-grafico='{"tipo":"barras-h","etiquetas":[...],"valores":[...],"formato":"unidades|pesos"}'>
 * se dibuja con el mismo estilo: una sola serie, barras delgadas con punta redondeada,
 * grilla tenue y tooltip al pasar el mouse.
 */
import {
    BarController, BarElement, CategoryScale, Chart, LinearScale, Tooltip,
} from 'chart.js';

Chart.register(BarController, BarElement, CategoryScale, LinearScale, Tooltip);

const COLOR = {
    serie: '#257de0',      // azul (slot 1 de la paleta validada)
    serieHover: '#1b64be',
    grilla: '#e5e7eb',
    texto: '#374151',
    textoSecundario: '#6b7280',
};

const enteros = new Intl.NumberFormat('es-CL', { maximumFractionDigits: 0 });
const compacto = new Intl.NumberFormat('es-CL', { notation: 'compact', maximumFractionDigits: 1 });

function formatear(valor, formato, corto = false) {
    if (formato === 'pesos') {
        return '$ ' + (corto && Math.abs(valor) >= 10000 ? compacto.format(valor) : enteros.format(valor));
    }
    return corto && Math.abs(valor) >= 10000 ? compacto.format(valor) : enteros.format(valor);
}

function crear(canvas) {
    const cfg = JSON.parse(canvas.dataset.grafico);
    const horizontal = cfg.tipo === 'barras-h';
    const formato = cfg.formato || 'unidades';
    const unidad = formato === 'pesos' ? '' : ` ${cfg.unidad || 'unid.'}`;

    const ejeValor = {
        beginAtZero: true,
        border: { display: false },
        grid: { color: COLOR.grilla, lineWidth: 1, drawTicks: false },
        ticks: {
            color: COLOR.textoSecundario,
            padding: 6,
            precision: 0,
            maxTicksLimit: 6,
            callback: (v) => formatear(v, formato, true),
        },
    };
    const ejeCategoria = {
        border: { color: COLOR.grilla },
        grid: { display: false },
        ticks: { color: COLOR.texto, autoSkip: !horizontal, maxRotation: 0 },
    };

    new Chart(canvas, {
        type: 'bar',
        data: {
            labels: cfg.etiquetas,
            datasets: [{
                data: cfg.valores,
                backgroundColor: COLOR.serie,
                hoverBackgroundColor: COLOR.serieHover,
                borderRadius: 4,
                borderSkipped: 'start', // punta redondeada, base recta
                maxBarThickness: 24,
                categoryPercentage: 0.8,
                barPercentage: 0.9,
            }],
        },
        options: {
            indexAxis: horizontal ? 'y' : 'x',
            responsive: true,
            maintainAspectRatio: false,
            animation: false,
            interaction: { mode: 'index', intersect: false, axis: horizontal ? 'y' : 'x' },
            scales: horizontal ? { x: ejeValor, y: ejeCategoria } : { x: ejeCategoria, y: ejeValor },
            plugins: {
                legend: { display: false },
                tooltip: {
                    backgroundColor: '#111827',
                    padding: 10,
                    displayColors: false,
                    callbacks: {
                        label: (ctx) => formatear(ctx.parsed[horizontal ? 'x' : 'y'], formato) + unidad,
                    },
                },
            },
        },
    });
}

export function iniciarGraficos(raiz = document) {
    raiz.querySelectorAll('canvas[data-grafico]').forEach(crear);
}
