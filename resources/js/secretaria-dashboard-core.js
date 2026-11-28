// Funciones puras del dashboard de Secretaría (sin DOM ni Chart.js), probadas en tests/js/secretaria-dashboard.test.mjs.
// Estilo de las gráficas tomado de scripts/utils/charts.js y chart-palette.js de Metis (MIT, ver
// resources/css/vendor/METIS-LICENSE.md). Las etiquetas se dibujan en el canvas como texto, nunca como HTML.

export const PERIODOS = Object.freeze({ '7d': '7D', '30d': '30D', '90d': '90D', '1y': '1Y' });

// Respaldo de la paleta (la buena se lee de --sis-palette-2…6 en parroquia-admin.css, la misma que usan las tarjetas).
const CATEGORICOS = ['#0d9488', '#d97706', '#7c3aed', '#db2777', '#0891b2'];

// Saludo según la hora local del navegador (la aplicación trabaja en UTC).
export function saludo(hora) {
    if (hora >= 5 && hora < 12) return 'Buenos días';
    if (hora >= 12 && hora < 19) return 'Buenas tardes';
    return 'Buenas noches';
}

export function serieDelPeriodo(series, periodo) {
    if (!Object.hasOwn(PERIODOS, periodo) || !series?.[periodo]) {
        throw new Error(`Periodo desconocido: ${periodo}`);
    }
    return { labels: [...series[periodo].labels], values: [...series[periodo].values] };
}

export function hayDatos(values) {
    return Array.isArray(values) && values.some((value) => Number(value) > 0);
}

export function paleta(primario, resto = CATEGORICOS) {
    const otros = resto.filter(Boolean);
    return [primario, ...(otros.length ? otros : CATEGORICOS)];
}

export function alpha(hex, a) {
    const match = /^#([0-9a-f]{6})$/i.exec(hex);
    if (!match) return hex;
    const n = parseInt(match[1], 16);
    return `rgba(${(n >> 16) & 255}, ${(n >> 8) & 255}, ${n & 255}, ${a})`;
}

const numero = new Intl.NumberFormat('es-MX');
const decimal = new Intl.NumberFormat('es-ES', { minimumFractionDigits: 1, maximumFractionDigits: 1 });

export function formatearNumero(value) {
    return numero.format(value);
}

export function formatearPorcentaje(value) {
    return `${decimal.format(value)} %`;
}

// Escalas cartesianas de Metis: sin rejilla en la categoría, rejilla suave y hasta 6 marcas en el valor.
function escalas() {
    return {
        x: { grid: { display: false }, ticks: { maxRotation: 0, autoSkipPadding: 12 } },
        y: { beginAtZero: true, grid: { display: true }, ticks: { maxTicksLimit: 6, precision: 0 } },
    };
}

// Relleno con degradado vertical, como areaGradient de Metis.
function degradado(color) {
    return ({ chart }) => {
        const area = chart.chartArea;
        if (!area) return alpha(color, 0.3);
        const gradient = chart.ctx.createLinearGradient(0, area.top, 0, area.bottom);
        gradient.addColorStop(0, alpha(color, 0.3));
        gradient.addColorStop(1, alpha(color, 0.02));
        return gradient;
    };
}

export function configLinea(serie, { primario }) {
    return {
        type: 'line',
        data: {
            labels: serie.labels,
            datasets: [{
                label: 'Inscripciones',
                data: serie.values,
                borderColor: primario,
                pointBackgroundColor: primario,
                backgroundColor: degradado(primario),
                fill: true,
            }],
        },
        options: {
            interaction: { mode: 'index', intersect: false },
            scales: escalas(),
            plugins: { legend: { display: false }, tooltip: {} },
        },
    };
}

export function configBarras(serie, { primario }) {
    return {
        type: 'bar',
        data: {
            labels: serie.labels,
            datasets: [{
                label: 'Altas', data: serie.values, backgroundColor: primario, hoverBackgroundColor: alpha(primario, 0.85),
                borderRadius: 8, borderSkipped: false, categoryPercentage: 0.6,
            }],
        },
        options: { scales: escalas(), plugins: { legend: { display: false } } },
    };
}

// Barras horizontales (p. ej. alumnos inscritos por comunidad): la categoría va en el eje Y y el valor en el X.
export function configBarrasHorizontales(serie, { primario }, etiqueta = 'Alumnos inscritos') {
    const ejes = escalas();
    return {
        type: 'bar',
        data: {
            labels: serie.labels,
            datasets: [{
                label: etiqueta, data: serie.values, backgroundColor: primario, hoverBackgroundColor: alpha(primario, 0.85),
                borderRadius: 8, borderSkipped: false, categoryPercentage: 0.6, maxBarThickness: 28,
            }],
        },
        options: {
            indexAxis: 'y',
            maintainAspectRatio: false,
            scales: { x: { ...ejes.y }, y: { ...ejes.x, ticks: { autoSkip: false } } },
            plugins: { legend: { display: false } },
        },
    };
}

export function configDona(datos, { primario, paleta: colores }) {
    return {
        type: 'doughnut',
        data: {
            labels: datos.labels,
            datasets: [{ data: datos.values, backgroundColor: (colores ?? paleta(primario)).slice(0, datos.values.length), hoverOffset: 6 }],
        },
        options: {
            cutout: '64%',
            plugins: {
                legend: { position: 'bottom' },
                textoCentral: { etiqueta: 'Alumnos', valor: formatearNumero(datos.total) },
            },
        },
    };
}

export function configProgreso(datos, { primario, pista }) {
    return {
        type: 'doughnut',
        data: {
            labels: ['Con grupo', 'Sin grupo'],
            datasets: [{
                data: [datos.conGrupo, datos.total - datos.conGrupo],
                backgroundColor: [primario, pista],
                hoverBackgroundColor: [primario, pista],
                borderWidth: 0,
                borderRadius: [{ outerStart: 12, outerEnd: 12, innerStart: 12, innerEnd: 12 }, 0],
            }],
        },
        options: {
            cutout: '78%',
            layout: { padding: 24 },
            plugins: {
                legend: { display: false },
                textoCentral: { etiqueta: 'Con grupo', valor: formatearPorcentaje(datos.porcentaje) },
            },
        },
    };
}

// Texto en el centro de las donas (centerTextPlugin de Metis).
export const pluginTextoCentral = {
    id: 'textoCentral',
    afterDatasetsDraw(chart, _args, opciones) {
        const arco = chart.getDatasetMeta(0)?.data?.[0];
        if (!arco || !opciones?.valor) return;
        const { ctx } = chart;
        const familia = chart.options.font?.family ?? 'sans-serif';
        ctx.save();
        ctx.textAlign = 'center';
        ctx.textBaseline = 'middle';
        if (opciones.etiqueta) {
            ctx.font = `500 12px ${familia}`;
            ctx.fillStyle = opciones.colorEtiqueta ?? '#71717a';
            ctx.fillText(opciones.etiqueta, arco.x, arco.y - 16);
        }
        ctx.font = `600 24px ${familia}`;
        ctx.fillStyle = opciones.colorValor ?? '#18181b';
        ctx.fillText(opciones.valor, arco.x, arco.y + (opciones.etiqueta ? 8 : 0));
        ctx.restore();
    },
};

// Valores por defecto de Chart.js con el estilo de Metis (applyChartTheme).
export function aplicarTema(defaults, { familia, tinta, tintaSecundaria, tintaPrincipal, borde, panel, cuadricula = borde }) {
    defaults.font.family = familia;
    defaults.font.size = 12;
    defaults.color = tinta;
    defaults.borderColor = borde;
    defaults.responsive = true;
    defaults.maintainAspectRatio = false;
    defaults.animation.duration = 500;
    defaults.elements.line.tension = 0.4;
    defaults.elements.line.borderWidth = 2;
    defaults.elements.point.radius = 0;
    defaults.elements.point.hoverRadius = 5;
    defaults.elements.point.hitRadius = 10;
    defaults.elements.bar.borderRadius = 6;
    defaults.datasets.bar.maxBarThickness = 48;
    defaults.elements.arc.borderWidth = 2;
    defaults.elements.arc.borderColor = panel;
    defaults.scale.grid.color = cuadricula;
    defaults.scale.grid.drawTicks = false;
    defaults.scale.border.display = false;
    defaults.scale.ticks.padding = 8;
    defaults.scale.ticks.color = tinta;
    Object.assign(defaults.plugins.legend.labels, {
        usePointStyle: true, pointStyle: 'circle', boxWidth: 8, boxHeight: 8, padding: 16, color: tintaSecundaria,
    });
    Object.assign(defaults.plugins.tooltip, {
        backgroundColor: panel, borderColor: borde, borderWidth: 1, cornerRadius: 8, padding: { x: 12, y: 10 },
        caretSize: 5, titleColor: tintaPrincipal, titleFont: { weight: '600' }, bodyColor: tintaSecundaria,
        usePointStyle: true, boxWidth: 8, boxHeight: 8,
    });
}
