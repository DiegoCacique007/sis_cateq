@extends('layouts.app_parroquia')

@section('title', 'Panel de Catequista | La Asunción de María')

@php
    // Se conservan exactamente las fuentes de datos proporcionadas por el controlador del catequista.
    $totalGruposAsignados = max(0, (int) ($totalGruposAsignados ?? 0));
    $totalAlumnosGrupo = max(0, (int) ($totalAlumnosGrupo ?? 0));
    $totalEvaluacionesRegistradas = max(0, (int) ($totalEvaluacionesRegistradas ?? 0));
    $totalNivelesAsignados = max(0, (int) ($totalNivelesAsignados ?? 0));
    $periodoActual = session('periodo_activo_nombre') ?: 'Sin seleccionar';
    $nombreCatequista = auth()->user()?->name ?: 'Catequista';
    $primerNombre = explode(' ', trim($nombreCatequista))[0] ?: $nombreCatequista;

    $tarjetasCatequista = [
        [
            'titulo' => 'Alumnos activos',
            'valor' => $totalAlumnosGrupo,
            'detalle' => 'Inscritos en tus grupos',
            'icono' => 'bi-people-fill',
        ],
        [
            'titulo' => 'Grupos asignados',
            'valor' => $totalGruposAsignados,
            'detalle' => 'Asignados a tu cuenta',
            'icono' => 'bi-diagram-3-fill',
        ],
        [
            'titulo' => 'Niveles asignados',
            'valor' => $totalNivelesAsignados,
            'detalle' => 'De tus grupos actuales',
            'icono' => 'bi-layers-fill',
        ],
        [
            'titulo' => 'Evaluaciones',
            'valor' => $totalEvaluacionesRegistradas,
            'detalle' => 'Registros del periodo',
            'icono' => 'bi-clipboard2-check-fill',
        ],
    ];

    $accesosCatequista = [
        ['titulo' => 'Mis grupos', 'detalle' => 'Alumnos, nivel y asistencia', 'icono' => 'bi-people', 'ruta' => 'catequista.mi_grupo'],
        ['titulo' => 'Calificaciones', 'detalle' => 'Captura y consulta de evaluaciones', 'icono' => 'bi-clipboard2-check', 'ruta' => 'catequista.evaluaciones.index'],
        ['titulo' => 'Mi perfil', 'detalle' => 'Información y contraseña', 'icono' => 'bi-person-circle', 'ruta' => 'cuenta.password.edit'],
    ];

    // Estas barras representan conteos, NO avances, porcentajes de rendimiento ni tendencias históricas.
    $maxAcademico = max(1, $totalAlumnosGrupo, $totalEvaluacionesRegistradas);
    $alturaAlumnos = $totalAlumnosGrupo > 0 ? max(12, (int) round(100 * $totalAlumnosGrupo / $maxAcademico)) : 0;
    $alturaEvaluaciones = $totalEvaluacionesRegistradas > 0 ? max(12, (int) round(100 * $totalEvaluacionesRegistradas / $maxAcademico)) : 0;
    $maxEstructura = max(1, $totalGruposAsignados, $totalNivelesAsignados);
    $anchoGrupos = $totalGruposAsignados > 0 ? (int) round(100 * $totalGruposAsignados / $maxEstructura) : 0;
    $anchoNiveles = $totalNivelesAsignados > 0 ? (int) round(100 * $totalNivelesAsignados / $maxEstructura) : 0;
@endphp

@section('page_header')
    {{-- La misma banda institucional que utiliza Secretaría, con contenido exclusivo de Catequista. --}}
    <section class="welcome-banner mb-4" data-welcome aria-labelledby="catequista-welcome-title">
        <div class="welcome-banner__body">
            <div>
                <p class="welcome-banner__eyebrow">Panel de Catequista</p>
                <h1 id="catequista-welcome-title" class="welcome-banner__title">
                    ¡<span data-greeting>Hola</span>, {{ $primerNombre }}!
                </h1>
                <ul class="welcome-banner__meta">
                    <li><i class="bi bi-calendar-event" aria-hidden="true"></i>Periodo {{ $periodoActual }}</li>
                    <li>
                        <i class="bi bi-diagram-3" aria-hidden="true"></i>
                        {{ $totalGruposAsignados }} {{ $totalGruposAsignados === 1 ? 'grupo asignado' : 'grupos asignados' }}
                    </li>
                </ul>
            </div>
            <a href="{{ route('catequista.mi_grupo') }}" class="btn btn-light welcome-banner__cta">
                <i class="bi bi-people" aria-hidden="true"></i>Consultar mis grupos
            </a>
        </div>
    </section>
@endsection

@push('styles')
    <style>
        /* Estilos exclusivos de las gráficas y elementos propios del Catequista.
           La banda, las tarjetas, la navegación y los paneles reutilizan parroquia-admin.css. */
        #catequista-dashboard {
            --cq-blue: #3499e7;
            --cq-gold: #e0a242;
            --cq-green: #16a37c;
            --cq-cyan: #15a3bd;
            --cq-border: #e4eaf2;
            --cq-muted: #6b778b;
        }
        #catequista-dashboard .cq-section-heading { margin-bottom: 1rem; }
        #catequista-dashboard .cq-section-heading h2 { font-size: 1.05rem; font-weight: 800; margin: 0; }
        #catequista-dashboard .cq-section-heading p { font-size: .82rem; margin: .2rem 0 0; color: var(--cq-muted); }
        #catequista-dashboard .cq-quick-button {
            appearance: none; border: none; background: transparent; padding: 0;
            font: inherit; text-align: left; color: inherit; cursor: pointer;
        }
        #catequista-dashboard .cq-quick-button:focus-visible { outline: 2px solid var(--cq-blue); outline-offset: 3px; border-radius: 3px; }
        #catequista-dashboard .cq-chart-legend { display:flex; flex-wrap:wrap; gap: .65rem 1.5rem; margin-top: 1rem; }
        #catequista-dashboard .cq-chart-legend span { font-size: .78rem; color: #536176; display:inline-flex; align-items:center; gap:7px; }
        #catequista-dashboard .cq-legend-dot { width: 10px; height: 10px; border-radius: 3px; display: inline-block; flex: none; }
        #catequista-dashboard .cq-bar-chart {
            display:grid; grid-template-columns:repeat(2,minmax(0,1fr));
            gap:clamp(1rem,4vw,3.2rem); align-items:end; max-width:520px;
            margin:1.25rem auto .35rem; padding: .25rem 1rem 0;
        }
        #catequista-dashboard .cq-bar-column { min-width:0; text-align:center; }
        #catequista-dashboard .cq-bar-number { display:block; font-size: 1.12rem; font-weight:800; color:#263a52; margin-bottom:.65rem; font-variant-numeric:tabular-nums; }
        #catequista-dashboard .cq-bar-stage {
            display:flex; align-items:flex-end; justify-content:center; height:190px;
            border-bottom:1px solid #d9e4ee;
            background: repeating-linear-gradient(to top, transparent 0, transparent 45px, #eff3f8 46px, #eff3f8 47px);
        }
        #catequista-dashboard .cq-bar-fill { width:min(65%,100px); min-height:0; border-radius:9px 9px 0 0; }
        #catequista-dashboard .cq-bar-fill--blue { background:linear-gradient(180deg,#7ac7f5,#348ee5); }
        #catequista-dashboard .cq-bar-fill--cyan { background:linear-gradient(180deg,#69d8e9,#0e9bb6); }
        #catequista-dashboard .cq-bar-caption { display:block; color:#526178; font-size:.79rem; font-weight:700; margin-top:.75rem; }
        #catequista-dashboard .cq-comparison { padding: .7rem 0 .4rem; }
        #catequista-dashboard .cq-comparison + .cq-comparison { border-top: 1px solid #edf1f5; }
        #catequista-dashboard .cq-comparison-head { display:flex; align-items:center; justify-content:space-between; gap:1rem; font-size:.84rem; margin-bottom:.75rem; }
        #catequista-dashboard .cq-comparison-head span { color:#526178; }
        #catequista-dashboard .cq-comparison-head strong { font-weight:800; color:#263a52; font-variant-numeric:tabular-nums; }
        #catequista-dashboard .cq-progress-track { height:13px; background:#edf2f7; overflow:hidden; border-radius:100px; }
        #catequista-dashboard .cq-progress-fill { height:100%; border-radius:100px; }
        #catequista-dashboard .cq-progress-fill--gold { background:linear-gradient(90deg,#f6c775,#e1a342); }
        #catequista-dashboard .cq-progress-fill--green { background:linear-gradient(90deg,#6fd9ac,#20a27d); }
        #catequista-dashboard .cq-info-note { font-size:.76rem; color:#66758a; line-height:1.55; }
        #catequista-dashboard .cq-step { display:flex; align-items:flex-start; gap:1rem; padding: .9rem 0; }
        #catequista-dashboard .cq-step + .cq-step { border-top:1px solid #edf1f5; }
        #catequista-dashboard .cq-step-icon { width:40px; height:40px; flex:none; display:grid; place-items:center; border-radius:12px; font-size:1rem; background:#eaf5ff; color:#227db7; }
        #catequista-dashboard .cq-step:nth-child(2) .cq-step-icon { background:#fff5e4; color:#a97220; }
        #catequista-dashboard .cq-step:nth-child(3) .cq-step-icon { background:#e8f8f0; color:#1a906a; }
        #catequista-dashboard .cq-step h3 { font-size:.9rem; font-weight:750; margin:0 0 .2rem; }
        #catequista-dashboard .cq-step p { font-size:.78rem; color:var(--cq-muted); margin:0; line-height:1.5; }
        #catequista-dashboard .cq-state-icon { display:grid; place-items:center; width:49px; height:49px; border-radius:14px; background:#eaf5ff; color:#227db7; font-size:1.4rem; flex:none; }
        #catequista-dashboard .cq-state-icon--warning { background:#fff5e4; color:#b27a21; }
        #catequista-dashboard .cq-state-icon--success { background:#e8f8f0; color:#189368; }
        #catequista-dashboard .cq-state-title { font-weight:750; font-size:.96rem; margin:0 0 .3rem; }
        #catequista-dashboard .cq-state-description { font-size:.82rem; color:var(--cq-muted); line-height:1.6; margin:0; }
        #catequista-dashboard .cq-modal-detail { padding:.9rem 1rem; border:1px solid #e4eaf2; border-radius:13px; background:#f8fafc; height:100%; }
        #catequista-dashboard .cq-modal-detail small { display:block; color:#617087; margin:.2rem 0; }
        #catequista-dashboard .cq-modal-detail strong { font-size:1.5rem; color:#234268; font-variant-numeric:tabular-nums; }
        #catequista-dashboard .card { min-width:0; }
        @media(max-width:575.98px) {
            #catequista-dashboard .cq-bar-chart { padding:0; gap:1.2rem; }
            #catequista-dashboard .cq-bar-stage { height:150px; }
            #catequista-dashboard .cq-bar-caption { font-size:.72rem; }
        }
        @media(prefers-reduced-motion:reduce) {
            #catequista-dashboard .card-hover { transition:none !important; }
        }
    </style>
@endpush

@section('content')
    <div id="catequista-dashboard">
        {{-- 1. Indicadores: exactamente las cuatro cifras proporcionadas por el controlador. --}}
        <div class="row g-3 g-lg-4 mb-4">
            @foreach($tarjetasCatequista as $tarjeta)
                <div class="col-sm-6 col-xl-3">
                    <div class="card stats-card card-hover tone-{{ $loop->iteration }} h-100">
                        <div class="card-body">
                            <div class="d-flex align-items-center">
                                <div class="flex-shrink-0">
                                    <div class="stats-icon"><i class="bi {{ $tarjeta['icono'] }}" aria-hidden="true"></i></div>
                                </div>
                                <div class="flex-grow-1 ms-3 min-w-0">
                                    <p class="h6 mb-0">{{ $tarjeta['titulo'] }}</p>
                                    <div class="stats-value">{{ number_format($tarjeta['valor']) }}</div>
                                    <small class="d-block text-body-secondary">{{ $tarjeta['detalle'] }}</small>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>

        {{-- 2. Mismo patrón de accesos rápidos que Secretaría, pero solo con acciones de Catequista. --}}
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 cq-section-heading">
            <div>
                <h2>Accesos rápidos</h2>
                <p>Las herramientas que utilizas en tu trabajo catequético.</p>
            </div>
        </div>
        <div class="row g-3 g-lg-4 mb-4" data-quick-access aria-label="Accesos rápidos del catequista">
            @foreach($accesosCatequista as $acceso)
                <div class="col-6 col-xl-3">
                    <div class="card quick-card card-hover tone-{{ $loop->iteration }} h-100 position-relative">
                        <div class="card-body">
                            <span class="quick-icon"><i class="bi {{ $acceso['icono'] }}" aria-hidden="true"></i></span>
                            <div class="min-w-0">
                                <h3 class="quick-title">
                                    <a href="{{ route($acceso['ruta']) }}" class="stretched-link" data-quick-title>{{ $acceso['titulo'] }}</a>
                                </h3>
                                <p class="quick-text d-none d-sm-block">{{ $acceso['detalle'] }}</p>
                            </div>
                            <i class="bi bi-arrow-right quick-arrow d-none d-sm-inline" aria-hidden="true"></i>
                        </div>
                    </div>
                </div>
            @endforeach
            <div class="col-6 col-xl-3">
                <div class="card quick-card card-hover tone-4 h-100 position-relative">
                    <div class="card-body">
                        <span class="quick-icon"><i class="bi bi-journal-check" aria-hidden="true"></i></span>
                        <div class="min-w-0">
                            <h3 class="quick-title">
                                <button type="button" class="cq-quick-button stretched-link" data-bs-toggle="modal" data-bs-target="#cqGuiaModal" data-quick-title>Guía rápida</button>
                            </h3>
                            <p class="quick-text d-none d-sm-block">Pasos para tus actividades</p>
                        </div>
                        <i class="bi bi-arrow-right quick-arrow d-none d-sm-inline" aria-hidden="true"></i>
                    </div>
                </div>
            </div>
        </div>

        {{-- 3. Estadísticas con los mismos totales que ya existían en el dashboard original. --}}
        <div class="d-flex flex-wrap justify-content-between align-items-end gap-2 cq-section-heading">
            <div>
                <h2>Estadísticas de mis grupos</h2>
                <p>Resumen de los registros correspondientes al periodo activo.</p>
            </div>
            <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#cqGraficasModal">
                <i class="bi bi-info-circle me-1" aria-hidden="true"></i>Sobre las gráficas
            </button>
        </div>

        <div class="row g-3 g-lg-4 mb-4">
            <div class="col-lg-8">
                <section class="card h-100" aria-labelledby="cqRegistrosTitle">
                    <div class="card-header">
                        <h2 class="h5 card-title mb-0" id="cqRegistrosTitle">Registros académicos</h2>
                    </div>
                    <div class="card-body d-flex flex-column">
                        <p class="small text-body-secondary mb-0">Alumnos activos y registros de evaluación de tus grupos.</p>
                        <div class="cq-bar-chart" role="img"
                             aria-label="Alumnos activos: {{ $totalAlumnosGrupo }}. Registros de evaluación: {{ $totalEvaluacionesRegistradas }}.">
                            <div class="cq-bar-column">
                                <span class="cq-bar-number">{{ number_format($totalAlumnosGrupo) }}</span>
                                <div class="cq-bar-stage">
                                    <div class="cq-bar-fill cq-bar-fill--blue" style="height: {{ $alturaAlumnos }}%"></div>
                                </div>
                                <span class="cq-bar-caption">Alumnos activos</span>
                            </div>
                            <div class="cq-bar-column">
                                <span class="cq-bar-number">{{ number_format($totalEvaluacionesRegistradas) }}</span>
                                <div class="cq-bar-stage">
                                    <div class="cq-bar-fill cq-bar-fill--cyan" style="height: {{ $alturaEvaluaciones }}%"></div>
                                </div>
                                <span class="cq-bar-caption">Evaluaciones</span>
                            </div>
                        </div>
                        <div class="cq-chart-legend justify-content-center">
                            <span><i class="cq-legend-dot" style="background:#348ee5" aria-hidden="true"></i>Alumnos</span>
                            <span><i class="cq-legend-dot" style="background:#0e9bb6" aria-hidden="true"></i>Evaluaciones</span>
                        </div>
                        <p class="cq-info-note mt-auto pt-3 mb-0">
                            <i class="bi bi-info-circle me-1" aria-hidden="true"></i>
                            Son conteos de registros distintos; no representan porcentajes de aprobación ni rendimiento.
                        </p>
                    </div>
                </section>
            </div>
            <div class="col-lg-4">
                <section class="card h-100" aria-labelledby="cqAsignacionesTitle">
                    <div class="card-header">
                        <h2 class="h5 card-title mb-0" id="cqAsignacionesTitle">Estructura asignada</h2>
                    </div>
                    <div class="card-body d-flex flex-column">
                        <p class="small text-body-secondary mb-3">Grupos y niveles vinculados a tu cuenta.</p>
                        <div class="cq-comparison">
                            <div class="cq-comparison-head">
                                <span><i class="bi bi-diagram-3 me-2" aria-hidden="true"></i>Grupos asignados</span>
                                <strong>{{ number_format($totalGruposAsignados) }}</strong>
                            </div>
                            <div class="cq-progress-track" role="img" aria-label="Grupos asignados: {{ $totalGruposAsignados }}">
                                <div class="cq-progress-fill cq-progress-fill--gold" style="width: {{ $anchoGrupos }}%"></div>
                            </div>
                        </div>
                        <div class="cq-comparison">
                            <div class="cq-comparison-head">
                                <span><i class="bi bi-layers me-2" aria-hidden="true"></i>Niveles asignados</span>
                                <strong>{{ number_format($totalNivelesAsignados) }}</strong>
                            </div>
                            <div class="cq-progress-track" role="img" aria-label="Niveles asignados: {{ $totalNivelesAsignados }}">
                                <div class="cq-progress-fill cq-progress-fill--green" style="width: {{ $anchoNiveles }}%"></div>
                            </div>
                        </div>
                        <p class="cq-info-note mt-auto pt-3 mb-0">
                            <i class="bi bi-info-circle me-1" aria-hidden="true"></i>
                            Las barras comparan cantidades de tipos diferentes, no indican cumplimiento ni cobertura.
                        </p>
                    </div>
                </section>
            </div>
        </div>

        {{-- 4. Orientación operativa sin inventar historial o datos que el controlador no proporciona. --}}
        <div class="row g-3 g-lg-4">
            <div class="col-lg-7">
                <section class="card h-100" aria-labelledby="cqGuiaTitle">
                    <div class="card-header d-flex justify-content-between align-items-center gap-2">
                        <h2 class="h5 card-title mb-0" id="cqGuiaTitle">Guía de trabajo</h2>
                        <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#cqGuiaModal">
                            Ver guía
                        </button>
                    </div>
                    <div class="card-body">
                        <div class="cq-step">
                            <span class="cq-step-icon"><i class="bi bi-diagram-3" aria-hidden="true"></i></span>
                            <div><h3>Consultar las asignaciones</h3><p>Revisa los grupos, niveles y comunidades que tienes asignados.</p></div>
                        </div>
                        <div class="cq-step">
                            <span class="cq-step-icon"><i class="bi bi-people" aria-hidden="true"></i></span>
                            <div><h3>Revisar alumnos y asistencia</h3><p>Consulta tu lista y descarga la plantilla de asistencia disponible.</p></div>
                        </div>
                        <div class="cq-step">
                            <span class="cq-step-icon"><i class="bi bi-clipboard2-check" aria-hidden="true"></i></span>
                            <div><h3>Registrar evaluaciones</h3><p>Captura o consulta calificaciones por unidad y rubro.</p></div>
                        </div>
                    </div>
                </section>
            </div>
            <div class="col-lg-5">
                <section class="card h-100" aria-labelledby="cqEstadoTitle">
                    <div class="card-header d-flex align-items-center justify-content-between gap-2">
                        <h2 class="h5 card-title mb-0" id="cqEstadoTitle">Estado del periodo</h2>
                        <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#cqIndicadoresModal" aria-label="Ver detalles de los indicadores">
                            <i class="bi bi-info-lg" aria-hidden="true"></i>
                        </button>
                    </div>
                    <div class="card-body d-flex flex-column">
                        @if($totalGruposAsignados === 0)
                            <div class="d-flex gap-3 align-items-start">
                                <span class="cq-state-icon cq-state-icon--warning"><i class="bi bi-exclamation-circle" aria-hidden="true"></i></span>
                                <div>
                                    <h3 class="cq-state-title">Sin grupos asignados</h3>
                                    <p class="cq-state-description">No aparecen grupos vinculados a tu cuenta en el periodo seleccionado. Consulta con Secretaría si esperabas tener asignaciones.</p>
                                </div>
                            </div>
                        @elseif($totalAlumnosGrupo === 0)
                            <div class="d-flex gap-3 align-items-start">
                                <span class="cq-state-icon"><i class="bi bi-info-circle" aria-hidden="true"></i></span>
                                <div>
                                    <h3 class="cq-state-title">Sin alumnos activos</h3>
                                    <p class="cq-state-description">Tienes grupos asignados, pero todavía no aparecen alumnos activos. Puedes revisar la lista de tus grupos.</p>
                                </div>
                            </div>
                        @else
                            <div class="d-flex gap-3 align-items-start">
                                <span class="cq-state-icon cq-state-icon--success"><i class="bi bi-check-circle" aria-hidden="true"></i></span>
                                <div>
                                    <h3 class="cq-state-title">Asignaciones disponibles</h3>
                                    <p class="cq-state-description">
                                        Tienes {{ number_format($totalGruposAsignados) }} {{ $totalGruposAsignados === 1 ? 'grupo asignado' : 'grupos asignados' }}
                                        y {{ number_format($totalAlumnosGrupo) }} {{ $totalAlumnosGrupo === 1 ? 'alumno activo' : 'alumnos activos' }} en este periodo.
                                    </p>
                                </div>
                            </div>
                        @endif
                        <a href="{{ route('catequista.mi_grupo') }}" class="btn btn-outline-primary mt-auto align-self-start" style="margin-top:1.5rem !important">
                            <i class="bi bi-people me-1" aria-hidden="true"></i>Consultar mis grupos
                        </a>
                    </div>
                </section>
            </div>
        </div>

        {{-- Ventanas informativas, sin datos extra ni llamadas a otras rutas. --}}
        <div class="modal fade" id="cqGuiaModal" tabindex="-1" aria-labelledby="cqGuiaModalTitle" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header">
                        <h2 class="modal-title h5" id="cqGuiaModalTitle">Guía rápida del catequista</h2>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                    </div>
                    <div class="modal-body">
                        <div class="cq-step"><span class="cq-step-icon"><i class="bi bi-1-circle" aria-hidden="true"></i></span><div><h3>Consulta tus grupos</h3><p>Comprueba los grupos, niveles y alumnos del periodo activo.</p></div></div>
                        <div class="cq-step"><span class="cq-step-icon"><i class="bi bi-2-circle" aria-hidden="true"></i></span><div><h3>Revisa la asistencia</h3><p>Descarga la plantilla desde el módulo Mis grupos.</p></div></div>
                        <div class="cq-step"><span class="cq-step-icon"><i class="bi bi-3-circle" aria-hidden="true"></i></span><div><h3>Captura calificaciones</h3><p>Registra evaluaciones por unidad y rubro en el módulo correspondiente.</p></div></div>
                    </div>
                    <div class="modal-footer">
                        <button class="btn btn-outline-secondary" type="button" data-bs-dismiss="modal">Cerrar</button>
                        <a class="btn btn-primary" href="{{ route('catequista.mi_grupo') }}">Ir a mis grupos</a>
                    </div>
                </div>
            </div>
        </div>

        <div class="modal fade" id="cqIndicadoresModal" tabindex="-1" aria-labelledby="cqIndicadoresModalTitle" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered modal-lg">
                <div class="modal-content">
                    <div class="modal-header">
                        <h2 class="modal-title h5" id="cqIndicadoresModalTitle">Detalle de mis indicadores</h2>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                    </div>
                    <div class="modal-body">
                        <p class="small text-body-secondary">Totales correspondientes al periodo <strong>{{ $periodoActual }}</strong>.</p>
                        <div class="row g-3">
                            @foreach($tarjetasCatequista as $tarjeta)
                                <div class="col-sm-6">
                                    <div class="cq-modal-detail">
                                        <small><i class="bi {{ $tarjeta['icono'] }} me-1" aria-hidden="true"></i>{{ $tarjeta['titulo'] }}</small>
                                        <strong>{{ number_format($tarjeta['valor']) }}</strong>
                                        <small>{{ $tarjeta['detalle'] }}</small>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                        <p class="small text-body-secondary mt-3 mb-0">Las cifras provienen del controlador del Catequista; no representan tendencias históricas ni tasas de asistencia.</p>
                    </div>
                    <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cerrar</button></div>
                </div>
            </div>
        </div>

        <div class="modal fade" id="cqGraficasModal" tabindex="-1" aria-labelledby="cqGraficasModalTitle" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header">
                        <h2 class="modal-title h5" id="cqGraficasModalTitle">Cómo interpretar las gráficas</h2>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                    </div>
                    <div class="modal-body">
                        <p>La primera gráfica compara las cantidades de alumnos activos y registros de evaluación de tus grupos.</p>
                        <p>La segunda compara los conteos de grupos y niveles asignados a tu cuenta.</p>
                        <p class="mb-0">Cada barra representa una cantidad independiente, no un porcentaje de avance, una calificación ni una evolución en el tiempo.</p>
                    </div>
                    <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cerrar</button></div>
                </div>
            </div>
        </div>
    </div>
@endsection
