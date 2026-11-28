// Panel de Secretaría: menú lateral contraíble (escritorio) y deslizable (móvil).
// Adaptado de scripts/components/sidebar.js de Metis (MIT, ver resources/css/vendor/METIS-LICENSE.md), sin Alpine.
// Los estilos se cargan como entrada propia (resources/css/parroquia-admin.css) en el <head> del layout.

const MOBILE_BREAKPOINT_PX = 992;
const STORAGE_KEY = 'sis-sidebar-collapsed';

// localStorage puede no existir o lanzar errores (modo privado, datos bloqueados): la preferencia es opcional.
function readPreference() {
    try {
        return window.localStorage.getItem(STORAGE_KEY) === 'true';
    } catch {
        return false;
    }
}

function savePreference(collapsed) {
    try {
        window.localStorage.setItem(STORAGE_KEY, String(collapsed));
    } catch {
        // Sin almacenamiento: el menú funciona igual, solo no recuerda la preferencia.
    }
}

function initSidebar() {
    const wrapper = document.getElementById('admin-wrapper');
    const sidebar = document.getElementById('admin-sidebar');
    const toggle = document.querySelector('[data-sidebar-toggle]');
    const backdrop = document.querySelector('.sidebar-backdrop');
    if (!wrapper || !sidebar || !toggle || !backdrop) return;

    const isMobile = () => window.innerWidth < MOBILE_BREAKPOINT_PX;
    const syncAria = () => {
        const expanded = isMobile() ? sidebar.classList.contains('show') : !wrapper.classList.contains('sidebar-collapsed');
        toggle.setAttribute('aria-expanded', String(expanded));
    };
    const setCollapsed = (collapsed) => {
        wrapper.classList.toggle('sidebar-collapsed', collapsed);
        toggle.classList.toggle('is-active', collapsed);
    };
    const closeMobile = () => {
        sidebar.classList.remove('show');
        backdrop.classList.remove('show');
        document.body.style.overflow = '';
        syncAria();
    };
    const openMobile = () => {
        sidebar.classList.add('show');
        backdrop.classList.add('show');
        document.body.style.overflow = 'hidden';
        syncAria();
    };

    if (!isMobile()) setCollapsed(readPreference());

    toggle.addEventListener('click', () => {
        if (isMobile()) {
            sidebar.classList.contains('show') ? closeMobile() : openMobile();
            return;
        }
        const collapsed = !wrapper.classList.contains('sidebar-collapsed');
        setCollapsed(collapsed);
        savePreference(collapsed);
        syncAria();
    });
    backdrop.addEventListener('click', closeMobile);
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && isMobile() && sidebar.classList.contains('show')) closeMobile();
    });

    let resizeTimer;
    window.addEventListener('resize', () => {
        clearTimeout(resizeTimer);
        resizeTimer = setTimeout(() => {
            closeMobile();
            setCollapsed(!isMobile() && readPreference());
            syncAria();
        }, 150);
    });

    syncAria();
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initSidebar);
} else {
    initSidebar();
}
