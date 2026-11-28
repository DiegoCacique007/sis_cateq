<!doctype html>
{{-- Diseño basado en la plantilla Metis (MIT, Colorlib): estilos en resources/css/parroquia-admin.css y licencia en
     resources/css/vendor/METIS-LICENSE.md. Bootstrap 5.3.3 y Bootstrap Icons se cargan una sola vez, por CDN. --}}
<html lang="es">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'SIS_CATEQ')</title>

    {{-- Favicon institucional para todos los roles que usan este layout. --}}
    <link rel="icon" type="image/png" href="{{ asset('logos/logo_asuncion_de_maria.png') }}">
    <link rel="shortcut icon" type="image/png" href="{{ asset('logos/logo_asuncion_de_maria.png') }}">

    <meta name="csrf-token" content="{{ csrf_token() }}">

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    {{-- Mismas fuentes que la pantalla de acceso (auth/login.blade.php). --}}
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cinzel:wght@600;700&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    @vite(['resources/css/parroquia-admin.css'])
    {{-- Permite mostrar el nombre completo sin desbordar en pantallas compactas. --}}
    <style>
        .admin-header .header-brand .brand-text {
            font-size: clamp(.78rem, 1.2vw, .98rem);
            line-height: 1.25;
            white-space: normal;
            overflow-wrap: break-word;
        }
    </style>

    @stack('styles')
</head>

<body class="admin-layout">
<a href="#main-content" class="skip-link">Saltar al contenido</a>
@php
    $esSecretaria = auth()->check() && auth()->user()->role === 'secretaria';
    $esCatequista = auth()->check() && auth()->user()->role === 'catequista';
    $esParroco = auth()->check() && auth()->user()->role === 'parroco';
    $esCoordinadorGeneral = auth()->check() && auth()->user()->role === 'coordinador_general';
    $esCoordinadorComunidades = auth()->check() && auth()->user()->role === 'coordinador_comunidades';

    // Un único layout con un menú distinto por rol.
    // Elemento: [texto, ícono, nombre de ruta, patrón de ruta activa].
    $menuSecciones = [];

    if ($esSecretaria) {
        $menuSecciones = [
            ['titulo' => null, 'elementos' => [
                ['Inicio', 'bi-speedometer2', 'secretaria.dashboard', 'secretaria.dashboard'],
            ]],
            ['titulo' => 'Usuarios', 'elementos' => [
                ['Gestión de usuarios', 'bi-people', 'secretaria.usuarios.index', 'secretaria.usuarios.*'],
            ]],
            ['titulo' => 'Gestión escolar', 'elementos' => [
                ['Alumnos', 'bi-person-vcard', 'secretaria.alumnos.index', 'secretaria.alumnos.*'],
                ['Tutores', 'bi-person-badge', 'secretaria.tutores.index', 'secretaria.tutores.*'],
                ['Inscripciones', 'bi-card-checklist', 'secretaria.inscripciones.index', 'secretaria.inscripciones.*'],
                ['Asignar grupos', 'bi-diagram-3', 'secretaria.asigna_grupo.index', 'secretaria.asigna_grupo.*'],
                ['Alumnos por comunidad', 'bi-geo-alt', 'secretaria.alumnos_comunidades.index', 'secretaria.alumnos_comunidades.*'],
            ]],
            ['titulo' => 'Evaluación', 'elementos' => [
                ['Boletas', 'bi-printer', 'secretaria.boletas.index', 'secretaria.boletas.*'],
                ['Evaluaciones', 'bi-clipboard-data', 'secretaria.evaluaciones.index', 'secretaria.evaluaciones.*'],
            ]],
        ];
    } elseif ($esCatequista) {
        $menuSecciones = [
            ['titulo' => null, 'elementos' => [
                ['Inicio', 'bi-speedometer2', 'catequista.dashboard', 'catequista.dashboard'],
            ]],
            ['titulo' => 'Mi clase', 'elementos' => [
                ['Lista de grupo', 'bi-people', 'catequista.mi_grupo', 'catequista.mi_grupo'],
            ]],
            ['titulo' => 'Evaluaciones', 'elementos' => [
                ['Captura de calificaciones', 'bi-clipboard-check', 'catequista.evaluaciones.index', 'catequista.evaluaciones.*'],
            ]],
        ];
    } elseif ($esParroco) {
        // El menu muestra solo rutas que existen y no cambia los permisos.
        // El acceso a cada ruta sigue protegido por sus middlewares.
        $seccionesParroco = [
            ['titulo' => null, 'elementos' => [
                ['Inicio', 'bi-speedometer2', ['parroco.dashboard'], 'parroco.dashboard'],
            ]],
            ['titulo' => 'Supervisión', 'elementos' => [
                ['Comunidades', 'bi-geo-alt', ['parroco.comunidades.index'], 'parroco.comunidades.*'],
                ['Alumnos', 'bi-people', ['parroco.alumnos.index'], 'parroco.alumnos.*'],
                ['Grupos', 'bi-collection', ['parroco.grupos.index'], 'parroco.grupos.*'],
                ['Catequistas', 'bi-person-badge', ['parroco.catequistas.index', 'parroco.catequistas'], 'parroco.catequistas*'],
                ['Inscripciones', 'bi-card-checklist', ['parroco.inscripciones.index'], 'parroco.inscripciones.*'],
            ]],
            ['titulo' => 'Resultados', 'elementos' => [
                ['Evaluaciones', 'bi-clipboard-check', ['parroco.evaluaciones.index', 'parroco.evaluaciones'], 'parroco.evaluaciones*'],
                ['Boletas', 'bi-printer', ['parroco.boletas.index'], 'parroco.boletas.*'],
            ]],
        ];
        $menuSecciones = [];
        foreach ($seccionesParroco as $seccion) {
            $elementos = [];
            foreach ($seccion['elementos'] as [$texto, $icono, $rutas, $patron]) {
                $ruta = null;
                foreach ($rutas as $candidata) {
                    if (\Illuminate\Support\Facades\Route::has($candidata)) {
                        $ruta = $candidata;
                        break;
                    }
                }
                if ($ruta !== null) {
                    $elementos[] = [$texto, $icono, $ruta, $patron];
                }
            }
            if ($elementos !== []) {
                $menuSecciones[] = ['titulo' => $seccion['titulo'], 'elementos' => $elementos];
            }
        }
    }

    // Coordinador General: seguimiento académico de todo el sistema.
    // Estas rutas fueron verificadas en php artisan route:list --name=coordinador_general.
    if ($esCoordinadorGeneral) {
        $menuSecciones = [
            ['titulo' => null, 'elementos' => [
                ['Inicio', 'bi-speedometer2', 'coordinador_general.dashboard', 'coordinador_general.dashboard'],
            ]],
            ['titulo' => 'Gestión escolar', 'elementos' => [
                ['Comunidades', 'bi-geo-alt', 'coordinador_general.comunidades.index', 'coordinador_general.comunidades.*'],
                ['Alumnos', 'bi-person-vcard', 'coordinador_general.alumnos.index', 'coordinador_general.alumnos.*'],
                ['Tutores', 'bi-person-badge', 'coordinador_general.tutores.index', 'coordinador_general.tutores.*'],
                ['Inscripciones', 'bi-card-checklist', 'coordinador_general.inscripciones.index', 'coordinador_general.inscripciones.*'],
                ['Grupos', 'bi-collection', 'coordinador_general.grupos.index', 'coordinador_general.grupos.*'],
                ['Niveles', 'bi-layers', 'coordinador_general.niveles.index', 'coordinador_general.niveles.*'],
            ]],
            ['titulo' => 'Evaluación', 'elementos' => [
                ['Evaluaciones', 'bi-clipboard-data', 'coordinador_general.evaluaciones.index', 'coordinador_general.evaluaciones.*'],
                ['Boletas', 'bi-printer', 'coordinador_general.boletas.index', 'coordinador_general.boletas.*'],
            ]],
        ];
    } elseif ($esCoordinadorComunidades) {
        // Coordinador de Comunidades: consulta comunitaria y seguimiento de grupos.
        // Rutas verificadas con php artisan route:list --name=coordinador_comunidades.
        $menuSecciones = [
            ['titulo' => null, 'elementos' => [
                ['Inicio', 'bi-speedometer2', 'coordinador_comunidades.dashboard', 'coordinador_comunidades.dashboard'],
            ]],
            ['titulo' => 'Comunidades', 'elementos' => [
                ['Comunidades', 'bi-geo-alt', 'coordinador_comunidades.comunidades.index', 'coordinador_comunidades.comunidades.*'],
                ['Alumnos por comunidad', 'bi-people', 'coordinador_comunidades.alumnos_comunidad.index', 'coordinador_comunidades.alumnos_comunidad.*'],
                ['Grupos', 'bi-collection', 'coordinador_comunidades.grupos.index', 'coordinador_comunidades.grupos.*'],
                ['Catequistas', 'bi-person-badge', 'coordinador_comunidades.catequistas.index', 'coordinador_comunidades.catequistas.*'],
            ]],
            ['titulo' => 'Evaluación', 'elementos' => [
                ['Evaluaciones', 'bi-clipboard-data', 'coordinador_comunidades.evaluaciones.index', 'coordinador_comunidades.evaluaciones.*'],
                ['Boletas', 'bi-printer', 'coordinador_comunidades.boletas.index', 'coordinador_comunidades.boletas.*'],
            ]],
        ];
    }

    $menuCatalogos = [
        ['Comunidades', 'bi-geo', 'secretaria.comunidades.index', 'secretaria.comunidades.*'],
        ['Niveles', 'bi-layers', 'secretaria.niveles.index', 'secretaria.niveles.*'],
        ['Grupos', 'bi-collection', 'secretaria.grupos.index', 'secretaria.grupos.*'],
        ['Periodos', 'bi-calendar-range', 'secretaria.periodos.index', 'secretaria.periodos.*'],
        ['Unidades', 'bi-book', 'secretaria.unidades.index', 'secretaria.unidades.*'],
        ['Rubros', 'bi-ui-checks-grid', 'secretaria.rubros.index', 'secretaria.rubros.*'],
    ];
    $catalogosActivos = $esSecretaria && request()->routeIs(...array_column($menuCatalogos, 3));
    // El logo siempre dirige al inicio del rol actual.
    $rutaInicio = url('/dashboard');
    if ($esSecretaria) {
        $rutaInicio = route('secretaria.dashboard');
    } elseif ($esCatequista) {
        $rutaInicio = route('catequista.dashboard');
    } elseif ($esParroco) {
        $rutaInicio = route('parroco.dashboard');
    } elseif ($esCoordinadorGeneral) {
        $rutaInicio = route('coordinador_general.dashboard');
    } elseif ($esCoordinadorComunidades) {
        $rutaInicio = route('coordinador_comunidades.dashboard');
    }

    // Campana: solo el número de solicitudes de cuenta pendientes y el enlace a ellas (sin nombres ni correos).
    if ($esSecretaria) {
        $rutaPendientes = route('secretaria.usuarios.index', ['seccion' => 'pendientes']);
        $totalPendientes = \App\Models\User::where('status', 'pendiente')->count();
    }
@endphp

<div class="admin-app">
    <div class="admin-wrapper" id="admin-wrapper">

        <header class="admin-header">
            <nav class="navbar navbar-expand-lg" aria-label="Barra superior">
                <div class="container-fluid gap-2">
                    <a class="header-brand" href="{{ $rutaInicio }}">
                        <img src="{{ asset('logos/logo_asuncion_de_maria.png') }}" alt="" width="34" height="34">
                        <span class="brand-text">La Asunción de María</span>
                    </a>

                    <button class="hamburger-menu" type="button" data-sidebar-toggle aria-controls="admin-sidebar"
                            aria-expanded="true" aria-label="Mostrar u ocultar el menú">
                        <i class="bi bi-list" aria-hidden="true"></i>
                    </button>

                    @if($esSecretaria)
                        <form class="search-container flex-grow-1 mx-lg-4" method="GET" action="{{ route('secretaria.alumnos.index') }}" role="search">
                            <div class="position-relative">
                                <label for="header-search" class="visually-hidden">Buscar alumno o comunidad</label>
                                <input type="search" id="header-search" name="search" maxlength="100" class="form-control"
                                       placeholder="Buscar alumno o comunidad…"
                                       value="{{ request()->routeIs('secretaria.alumnos.index') ? request('search') : '' }}">
                                <button type="submit" class="search-submit" aria-label="Buscar"><i class="bi bi-search" aria-hidden="true"></i></button>
                            </div>
                        </form>
                    @elseif($esCatequista)
                        <form class="search-container flex-grow-1 mx-lg-4" method="GET" action="{{ route('catequista.mi_grupo') }}" role="search">
                            @if(request()->routeIs('catequista.mi_grupo') && request()->filled('asignacion_id'))
                                <input type="hidden" name="asignacion_id" value="{{ request('asignacion_id') }}">
                            @endif
                            <div class="position-relative">
                                <label for="header-search" class="visually-hidden">Buscar alumno del grupo seleccionado</label>
                                <input type="search" id="header-search" name="search" maxlength="100" class="form-control"
                                       placeholder="Buscar alumno del grupo actual…"
                                       value="{{ request()->routeIs('catequista.mi_grupo') ? request('search') : '' }}">
                                <button type="submit" class="search-submit" aria-label="Buscar"><i class="bi bi-search" aria-hidden="true"></i></button>
                            </div>
                        </form>
                    @else
                        <div class="flex-grow-1"></div>
                    @endif

                    @auth
                        <div class="navbar-nav ms-auto">
                            @if(in_array(auth()->user()->role, ['secretaria', 'catequista', 'parroco', 'coordinador_general', 'coordinador_comunidades']))
                                <button type="button" class="btn btn-sm btn-outline-primary period-btn me-1" data-bs-toggle="modal" data-bs-target="#modalCambiarPeriodo">
                                    <i class="bi bi-calendar-event" aria-hidden="true"></i>
                                    <span class="period-label">Periodo actual:</span> {{ session('periodo_activo_nombre', 'Seleccionar') }}
                                </button>
                            @endif

                            @if($esSecretaria)
                                <div class="dropdown">
                                    <button class="btn header-btn position-relative" type="button" id="notificationsToggle"
                                            data-bs-toggle="dropdown" aria-expanded="false"
                                            aria-label="Solicitudes de cuenta pendientes: {{ $totalPendientes }}">
                                        <i class="bi bi-bell" aria-hidden="true"></i>
                                        @if($totalPendientes > 0)
                                            <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger" data-pending-count>{{ $totalPendientes }}</span>
                                        @endif
                                    </button>
                                    <ul class="dropdown-menu dropdown-menu-end notifications-menu" aria-labelledby="notificationsToggle">
                                        <li><h6 class="dropdown-header">Solicitudes de cuenta</h6></li>
                                        <li>
                                            <span class="dropdown-item-text text-body-secondary">
                                                @if($totalPendientes === 0)
                                                    No hay solicitudes pendientes
                                                @elseif($totalPendientes === 1)
                                                    1 solicitud pendiente de revisión
                                                @else
                                                    {{ $totalPendientes }} solicitudes pendientes de revisión
                                                @endif
                                            </span>
                                        </li>
                                        <li><hr class="dropdown-divider"></li>
                                        <li><a class="dropdown-item text-center" href="{{ $rutaPendientes }}">Ver solicitudes</a></li>
                                    </ul>
                                </div>
                            @endif

                            @if($esParroco || $esCoordinadorGeneral || $esCoordinadorComunidades)
                                {{-- Campana informativa para los roles de supervisión.
                                     No muestra solicitudes de Secretaría ni simula avisos reales. --}}
                                <div class="dropdown">
                                    <button class="btn header-btn" type="button" id="supervisionNotificationsToggle"
                                            data-bs-toggle="dropdown" aria-expanded="false"
                                            aria-label="Notificaciones del rol de supervisión" title="Notificaciones">
                                        <i class="bi bi-bell" aria-hidden="true"></i>
                                    </button>
                                    <div class="dropdown-menu dropdown-menu-end notifications-menu"
                                         aria-labelledby="supervisionNotificationsToggle">
                                        <h6 class="dropdown-header">Notificaciones</h6>
                                        <span class="dropdown-item-text text-body-secondary">
                                            Las notificaciones de este rol todavía no están conectadas a una fuente de avisos.
                                        </span>
                                    </div>
                                </div>
                            @endif

                            @php
                                $nombreCuenta = auth()->user()->name;
                                $inicialCuenta = mb_strtoupper(mb_substr(trim($nombreCuenta), 0, 1)) ?: '?';
                            @endphp
                            <div class="dropdown account-menu">
                                <button class="btn header-btn" type="button" id="accountMenuToggle"
                                        data-bs-toggle="dropdown" aria-expanded="false" aria-label="Abrir menú de usuario">
                                    <span class="account-avatar" aria-hidden="true">{{ $inicialCuenta }}</span>
                                    <span class="account-name">{{ $nombreCuenta }}</span>
                                    <i class="bi bi-chevron-down small" aria-hidden="true"></i>
                                </button>
                                <ul class="dropdown-menu dropdown-menu-end" aria-labelledby="accountMenuToggle">
                                    <li>
                                        <div class="dropdown-header">
                                            <span class="d-block fw-semibold text-body">{{ $nombreCuenta }}</span>
                                            <small>{{ auth()->user()->operationalRole()?->label() }}</small>
                                        </div>
                                    </li>
                                    <li><hr class="dropdown-divider"></li>
                                    <li>
                                        <a class="dropdown-item" href="{{ route('cuenta.password.edit') }}">
                                            <i class="bi bi-person me-2" aria-hidden="true"></i>Mi perfil
                                        </a>
                                    </li>
                                    <li><hr class="dropdown-divider"></li>
                                    <li>
                                        <form method="POST" action="{{ route('logout') }}" id="account-logout-form">
                                            @csrf
                                            <button class="dropdown-item" type="submit">
                                                <i class="bi bi-box-arrow-right me-2" aria-hidden="true"></i>Cerrar sesión
                                            </button>
                                        </form>
                                    </li>
                                </ul>
                            </div>
                        </div>
                    @endauth
                </div>
            </nav>
        </header>

        <aside class="admin-sidebar" id="admin-sidebar" aria-label="Menú principal">
            <div class="sidebar-content">
                <nav class="sidebar-nav">
                    <ul class="nav flex-column">
                        @if($esSecretaria || $esCatequista || $esParroco || $esCoordinadorGeneral || $esCoordinadorComunidades)
                            @foreach($menuSecciones as $seccion)
                                @if($seccion['titulo'])
                                    <li class="nav-item"><small class="nav-section">{{ $seccion['titulo'] }}</small></li>
                                @endif
                                @foreach($seccion['elementos'] as [$texto, $icono, $ruta, $activa])
                                    <li class="nav-item">
                                        <a class="nav-link {{ request()->routeIs($activa) ? 'active' : '' }}" href="{{ route($ruta) }}" title="{{ $texto }}"
                                           @if(request()->routeIs($activa)) aria-current="page" @endif>
                                            <i class="bi {{ $icono }}" aria-hidden="true"></i>
                                            <span>{{ $texto }}</span>
                                        </a>
                                    </li>
                                @endforeach
                            @endforeach

                            @if($esSecretaria)
                                <li class="nav-item"><small class="nav-section">Configuración</small></li>
                                <li class="nav-item">
                                    <a class="nav-link" href="#menuCatalogos" role="button" title="Catálogos"
                                       data-bs-toggle="collapse" aria-expanded="{{ $catalogosActivos ? 'true' : 'false' }}" aria-controls="menuCatalogos">
                                        <i class="bi bi-folder2-open" aria-hidden="true"></i>
                                        <span>Catálogos</span>
                                        <i class="bi bi-chevron-down" aria-hidden="true"></i>
                                    </a>
                                    <div class="collapse {{ $catalogosActivos ? 'show' : '' }}" id="menuCatalogos">
                                        <ul class="nav nav-submenu">
                                            @foreach($menuCatalogos as [$texto, $icono, $ruta, $activa])
                                                <li class="nav-item">
                                                    <a class="nav-link {{ request()->routeIs($activa) ? 'active' : '' }}" href="{{ route($ruta) }}" title="{{ $texto }}"
                                                       @if(request()->routeIs($activa)) aria-current="page" @endif>
                                                        <i class="bi {{ $icono }}" aria-hidden="true"></i>
                                                        <span>{{ $texto }}</span>
                                                    </a>
                                                </li>
                                            @endforeach
                                        </ul>
                                    </div>
                                </li>
                            @endif
                        @else
                            <li class="nav-item">
                                <a class="nav-link" href="{{ auth()->check() ? url('/dashboard') : route('login') }}">
                                    <i class="bi bi-speedometer2" aria-hidden="true"></i>
                                    <span>{{ auth()->check() ? 'Dashboard' : 'Iniciar sesión' }}</span>
                                </a>
                            </li>
                        @endif
                    </ul>
                </nav>
            </div>
        </aside>

        <div class="sidebar-backdrop" aria-hidden="true"></div>

        <main id="main-content" class="admin-main" tabindex="-1">
            <div class="container-fluid p-4">
                @hasSection('page_header')
                    {{-- Una pantalla puede sustituir el encabezado completo (el dashboard muestra su banda de bienvenida). --}}
                    @yield('page_header')
                @else
                    <div class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center gap-3 mb-4">
                        <div>
                            <h1 class="h3 mb-0">@yield('header_title', 'Dashboard')</h1>
                            @hasSection('header_subtitle')
                                <p class="text-body-secondary mb-0">@yield('header_subtitle')</p>
                            @endif
                        </div>
                        @hasSection('header_actions')
                            <div class="d-flex flex-wrap gap-2 flex-shrink-0">@yield('header_actions')</div>
                        @endif
                    </div>
                @endif

                @yield('content')
            </div>
        </main>

    </div>
</div>

@auth
    @if(in_array(auth()->user()->role, ['secretaria', 'catequista', 'parroco', 'coordinador_general', 'coordinador_comunidades']))
        <div class="modal fade" id="modalCambiarPeriodo" tabindex="-1" aria-labelledby="modalCambiarPeriodoLabel" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <form action="{{ route('periodo-activo.cambiar') }}" method="POST">
                        @csrf
                        <div class="modal-header">
                            <h5 class="modal-title" id="modalCambiarPeriodoLabel">Selecciona Periodo</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                        </div>
                        <div class="modal-body">
                            @if(isset($periodos_globales) && $periodos_globales->count() > 0)
                                <div class="list-group">
                                    @foreach($periodos_globales as $pg)
                                        <label class="list-group-item list-group-item-action d-flex align-items-center gap-2 {{ session('periodo_activo_id') == $pg->id ? 'active bg-primary bg-opacity-10 text-primary border-primary border-opacity-50' : '' }}" style="cursor: pointer;">
                                            <input class="form-check-input flex-shrink-0" type="radio" name="periodo_id" value="{{ $pg->id }}" {{ session('periodo_activo_id') == $pg->id ? 'checked' : '' }}>
                                            <span class="{{ session('periodo_activo_id') == $pg->id ? 'fw-bold' : '' }}">
                                                {{ $pg->nombre }}
                                            </span>
                                        </label>
                                    @endforeach
                                </div>
                            @else
                                <div class="alert alert-warning mb-0">
                                    No hay periodos registrados. Registra un periodo antes de continuar.
                                </div>
                            @endif
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                            @if(isset($periodos_globales) && $periodos_globales->count() > 0)
                                <button type="submit" class="btn btn-primary">Cambiar</button>
                            @endif
                        </div>
                    </form>
                </div>
            </div>
        </div>
    @endif
@endauth

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
@vite(['resources/js/parroquia-admin.js'])
<x-app-alerts />

@auth
    <script>
        document.getElementById('account-logout-form').addEventListener('submit', async function (event) {
            event.preventDefault();
            const result = await window.AppAlert.confirmLogout();
            if (result.isConfirmed) this.submit();
        });
    </script>
@endauth

@stack('scripts')

{{-- Compatibilidad con el filtro en vivo de la vista Mi Grupo, cuando existe. --}}
@if($esCatequista && request()->routeIs('catequista.mi_grupo'))
    <script>
        window.addEventListener('load', function () {
            const filtro = document.getElementById('mgBuscarAlumno');
            const termino = @json(request('search', ''));
            if (filtro && termino) {
                filtro.value = termino;
                filtro.dispatchEvent(new Event('input', { bubbles: true }));
            }
        });
    </script>
@endif

<x-chatbot />
</body>

</html>

