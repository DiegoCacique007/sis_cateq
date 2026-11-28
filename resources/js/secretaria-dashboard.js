// Gráficas del dashboard de Secretaría con Chart.js. Los datos vienen del servidor en #dashboard-data
// (JSON escapado); aquí no se inventa ni se genera ninguna cifra.
import {
    Chart, LineController, BarController, DoughnutController, LineElement, PointElement, BarElement, ArcElement,
    CategoryScale, LinearScale, Filler, Legend, Tooltip,
} from 'chart.js';
import {
    aplicarTema, configBarras, configDona, configLinea, configProgreso, hayDatos, paleta, pluginTextoCentral, saludo, serieDelPeriodo,
} from './secretaria-dashboard-core.js';

Chart.register(LineController, BarController, DoughnutController, LineElement, PointElement, BarElement, ArcElement,
    CategoryScale, LinearScale, Filler, Legend, Tooltip, pluginTextoCentral);

function token(nombre, respaldo) {
    return getComputedStyle(document.documentElement).getPropertyValue(nombre).trim() || respaldo;
}

function crearGrafica(contenedor, config, alto) {
    if (!contenedor) return null;
    const envoltura = document.createElement('div');
    envoltura.className = 'chart-canvas-wrap';
    envoltura.style.height = `${alto}px`;
    const canvas = document.createElement('canvas');
    canvas.setAttribute('role', 'img');
    canvas.setAttribute('aria-label', contenedor.getAttribute('aria-label') || '');
    envoltura.appendChild(canvas);
    contenedor.replaceChildren(envoltura);
    return new Chart(canvas, config);
}

function iniciar() {
    const saludoActual = saludo(new Date().getHours());
    document.querySelectorAll('[data-greeting]').forEach((elemento) => { elemento.textContent = saludoActual; });

    const fuente = document.getElementById('dashboard-data');
    if (!fuente) return;
    const datos = JSON.parse(fuente.textContent);
    const primario = token('--sis-primary', '#0056b3');
    // Misma paleta que las tarjetas: --sis-palette-1…6.
    const colores = {
        primario,
        pista: token('--bs-border-color', '#e4e4e7'),
        paleta: paleta(primario, [2, 3, 4, 5, 6].map((n) => token(`--sis-palette-${n}`, ''))),
    };

    aplicarTema(Chart.defaults, {
        familia: getComputedStyle(document.body).fontFamily,
        tinta: token('--ink-muted', '#71717a'),
        tintaSecundaria: token('--ink-secondary', '#52525b'),
        tintaPrincipal: token('--ink-primary', '#18181b'),
        borde: token('--bs-border-color', '#e4e4e7'),
        panel: token('--surface-panel', '#ffffff'),
        cuadricula: token('--sis-chart-grid', '#eef0f3'),
    });

    const contenedorLinea = document.getElementById('inscripcionesChart');
    let linea = null;
    if (contenedorLinea && Object.values(datos.inscripcionesPorFecha).some((serie) => hayDatos(serie.values))) {
        const inicial = document.querySelector('[data-chart-period].active')?.dataset.chartPeriod ?? '7d';
        linea = crearGrafica(contenedorLinea, configLinea(serieDelPeriodo(datos.inscripcionesPorFecha, inicial), colores), 320);
    }
    document.querySelectorAll('[data-chart-period]').forEach((boton) => {
        boton.addEventListener('click', () => {
            document.querySelectorAll('[data-chart-period]').forEach((otro) => {
                otro.classList.toggle('active', otro === boton);
                otro.setAttribute('aria-pressed', String(otro === boton));
            });
            if (!linea) return;
            const serie = serieDelPeriodo(datos.inscripcionesPorFecha, boton.dataset.chartPeriod);
            linea.data.labels = serie.labels;
            linea.data.datasets[0].data = serie.values;
            linea.update();
        });
    });

    if (hayDatos(datos.altas7Dias.values)) {
        crearGrafica(document.getElementById('altasChart'), configBarras(datos.altas7Dias, colores), 280);
    }
    if (hayDatos(datos.alumnosPorComunidad.values)) {
        const dona = configDona(datos.alumnosPorComunidad, colores);
        Object.assign(dona.options.plugins.textoCentral, { colorEtiqueta: token('--ink-muted', '#71717a'), colorValor: token('--ink-primary', '#18181b') });
        crearGrafica(document.getElementById('comunidadesChart'), dona, 280);
    }
    if (datos.inscripcionesConGrupo.total > 0) {
        const progreso = configProgreso(datos.inscripcionesConGrupo, colores);
        Object.assign(progreso.options.plugins.textoCentral, { colorEtiqueta: token('--ink-muted', '#71717a'), colorValor: token('--ink-primary', '#18181b') });
        crearGrafica(document.getElementById('conGrupoChart'), progreso, 260);
    }
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', iniciar);
} else {
    iniciar();
}
