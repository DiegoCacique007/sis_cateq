import { test } from 'node:test';
import assert from 'node:assert/strict';
import { configBarrasHorizontales, configBarras } from '../../resources/js/secretaria-dashboard-core.js';

test('alumnos por comunidad: barras horizontales con los datos exactos del servidor', () => {
    const serie = { labels: ['Centro', 'Norte', '<b>Sur</b> "x"'], values: [4, 2, 1] };
    const config = configBarrasHorizontales(serie, { primario: '#0056b3' });

    assert.equal(config.type, 'bar');
    assert.equal(config.options.indexAxis, 'y', 'horizontales');
    assert.deepEqual(config.data.labels, serie.labels, 'las etiquetas no se alteran');
    assert.deepEqual(config.data.datasets[0].data, [4, 2, 1]);
    assert.equal(config.data.datasets[0].label, 'Alumnos inscritos');
    assert.equal(config.options.plugins.legend.display, false);
});

test('mismo estilo que las barras del dashboard, con el valor en el eje X', () => {
    const horizontal = configBarrasHorizontales({ labels: ['A'], values: [1] }, { primario: '#0056b3' });
    const vertical = configBarras({ labels: ['A'], values: [1] }, { primario: '#0056b3' });
    const [h, v] = [horizontal.data.datasets[0], vertical.data.datasets[0]];

    for (const clave of ['backgroundColor', 'hoverBackgroundColor', 'borderRadius', 'borderSkipped', 'categoryPercentage']) {
        assert.deepEqual(h[clave], v[clave], clave);
    }
    assert.deepEqual(horizontal.options.scales.x.beginAtZero, true);
    assert.deepEqual(horizontal.options.scales.x.ticks, vertical.options.scales.y.ticks, 'marcas enteras, hasta 6');
    assert.equal(horizontal.options.scales.y.grid.display, false, 'sin rejilla en la categoría');
    assert.equal(horizontal.options.scales.y.ticks.autoSkip, false, 'se ven todas las comunidades');
});
