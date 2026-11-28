import { test } from 'node:test';
import assert from 'node:assert/strict';
import {
    PERIODOS, serieDelPeriodo, hayDatos, paleta, alpha, configLinea, configBarras, configDona, configProgreso, saludo, aplicarTema,
} from '../../resources/js/secretaria-dashboard-core.js';

test('el saludo depende de la hora local del navegador', () => {
    for (const hora of [5, 8, 11]) assert.equal(saludo(hora), 'Buenos días', `${hora} h`);
    for (const hora of [12, 15, 18]) assert.equal(saludo(hora), 'Buenas tardes', `${hora} h`);
    for (const hora of [19, 23, 0, 4]) assert.equal(saludo(hora), 'Buenas noches', `${hora} h`);
});

test('la paleta de las gráficas es la de las tarjetas (variables CSS) y la cuadrícula es tenue', () => {
    const tokens = ['#0056b3', '#111111', '#222222', '#333333', '#444444', '#555555'];
    assert.deepEqual(paleta('#0056b3', tokens.slice(1)), tokens);
    const dona = configDona({ labels: ['A', 'B', 'C'], values: [1, 2, 3], total: 6 }, { primario: '#0056b3', paleta: tokens });
    assert.deepEqual(dona.data.datasets[0].backgroundColor, tokens.slice(0, 3));

    const barras = configBarras({ labels: ['16/11'], values: [2] }, { primario: '#0056b3' });
    assert.equal(barras.data.datasets[0].borderRadius, 8, 'esquinas redondeadas');
    assert.equal(barras.data.datasets[0].borderSkipped, false, 'redondeadas también abajo');

    const linea = configLinea({ labels: ['a'], values: [1] }, { primario: '#0056b3' });
    assert.equal(linea.data.datasets[0].fill, true);
    assert.equal(typeof linea.data.datasets[0].backgroundColor, 'function', 'degradado bajo el área');

    const defaults = {
        font: {}, animation: {}, elements: { line: {}, point: {}, bar: {}, arc: {} }, datasets: { bar: {} },
        scale: { grid: {}, border: {}, ticks: {} }, plugins: { legend: { labels: {} }, tooltip: {} },
    };
    aplicarTema(defaults, { familia: 'x', tinta: '#71717a', tintaSecundaria: '#52525b', tintaPrincipal: '#18181b', borde: '#e4e4e7', panel: '#fff', cuadricula: '#eef0f3' });
    assert.equal(defaults.scale.grid.color, '#eef0f3');
    assert.equal(defaults.plugins.legend.labels.usePointStyle, true);
    assert.equal(defaults.plugins.legend.labels.pointStyle, 'circle');
});

const series = {
    '7d': { labels: ['16/11', '22/11'], values: [1, 2] },
    '30d': { labels: ['24/10'], values: [3] },
    '90d': { labels: ['24/08'], values: [4] },
    '1y': { labels: ['dic 2025'], values: [5] },
};

test('los botones 7D/30D/90D/1Y eligen la serie correcta sin modificar los datos', () => {
    assert.deepEqual(Object.keys(PERIODOS), ['7d', '30d', '90d', '1y']);
    for (const periodo of Object.keys(PERIODOS)) {
        const serie = serieDelPeriodo(series, periodo);
        assert.deepEqual(serie, series[periodo]);
        serie.values.push(99);
        assert.notEqual(series[periodo].values.at(-1), 99, 'devuelve una copia');
    }
    assert.throws(() => serieDelPeriodo(series, '5y'), /Periodo desconocido/);
});

test('hayDatos distingue una serie vacía de una con registros', () => {
    assert.equal(hayDatos([0, 0, 0]), false);
    assert.equal(hayDatos([]), false);
    assert.equal(hayDatos([0, 2]), true);
});

test('la paleta empieza por el azul principal y alpha convierte a rgba', () => {
    assert.equal(paleta('#0056b3')[0], '#0056b3');
    assert.equal(paleta('#0056b3').length, 6);
    assert.equal(alpha('#0056b3', 0.3), 'rgba(0, 86, 179, 0.3)');
});

test('las gráficas usan el color principal y tratan las etiquetas como texto', () => {
    const etiqueta = '<img src=x onerror=alert(1)>';
    const linea = configLinea({ labels: [etiqueta], values: [1] }, { primario: '#0056b3' });
    assert.equal(linea.type, 'line');
    assert.equal(linea.data.datasets[0].borderColor, '#0056b3');
    assert.deepEqual(linea.data.labels, [etiqueta]);
    assert.equal(linea.options.plugins.tooltip.external, undefined, 'sin tooltips HTML');

    const barras = configBarras({ labels: ['16/11'], values: [2] }, { primario: '#0056b3' });
    assert.equal(barras.type, 'bar');
    assert.equal(barras.data.datasets[0].backgroundColor, '#0056b3');

    const dona = configDona({ labels: [etiqueta, 'Norte'], values: [3, 1], total: 4 }, { primario: '#0056b3' });
    assert.equal(dona.type, 'doughnut');
    assert.deepEqual(dona.data.labels, [etiqueta, 'Norte']);
    assert.deepEqual(dona.data.datasets[0].backgroundColor, ['#0056b3', '#0d9488']);
    assert.equal(dona.options.plugins.textoCentral.valor, '4');

    const progreso = configProgreso({ conGrupo: 8, total: 9, porcentaje: 88.9 }, { primario: '#0056b3', pista: '#e4e4e7' });
    assert.deepEqual(progreso.data.datasets[0].data, [8, 1]);
    assert.deepEqual(progreso.data.datasets[0].backgroundColor, ['#0056b3', '#e4e4e7']);
    assert.equal(progreso.options.plugins.textoCentral.valor, '88,9 %');
});
