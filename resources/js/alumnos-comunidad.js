// Gráfica «Alumnos inscritos por comunidad» (solo Secretaría) con el estilo del dashboard. Los datos vienen del
// servidor en #datos-comunidades (JSON escapado); aquí no se genera ninguna cifra ni se escribe ningún nombre.
import { Chart, BarController, BarElement, CategoryScale, LinearScale, Tooltip } from 'chart.js';
import { aplicarTema, configBarrasHorizontales, hayDatos } from './secretaria-dashboard-core.js';

Chart.register(BarController, BarElement, CategoryScale, LinearScale, Tooltip);

function token(nombre, respaldo) {
    return getComputedStyle(document.documentElement).getPropertyValue(nombre).trim() || respaldo;
}

function iniciar() {
    const fuente = document.getElementById('datos-comunidades');
    const contenedor = document.getElementById('alumnosComunidadChart');
    if (!fuente || !contenedor) return;
    const datos = JSON.parse(fuente.textContent);
    if (!hayDatos(datos.values)) return;

    aplicarTema(Chart.defaults, {
        familia: getComputedStyle(document.body).fontFamily,
        tinta: token('--ink-muted', '#71717a'),
        tintaSecundaria: token('--ink-secondary', '#52525b'),
        tintaPrincipal: token('--ink-primary', '#18181b'),
        borde: token('--bs-border-color', '#e4e4e7'),
        panel: token('--surface-panel', '#ffffff'),
        cuadricula: token('--sis-chart-grid', '#eef0f3'),
    });

    const envoltura = document.createElement('div');
    envoltura.className = 'chart-canvas-wrap';
    envoltura.style.height = `${Math.max(160, datos.labels.length * 44 + 40)}px`;
    const canvas = document.createElement('canvas');
    canvas.setAttribute('role', 'img');
    canvas.setAttribute('aria-label', contenedor.getAttribute('aria-label') || '');
    envoltura.appendChild(canvas);
    contenedor.replaceChildren(envoltura);
    new Chart(canvas, configBarrasHorizontales(datos, { primario: token('--sis-primary', '#0056b3') }));
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', iniciar);
} else {
    iniciar();
}
