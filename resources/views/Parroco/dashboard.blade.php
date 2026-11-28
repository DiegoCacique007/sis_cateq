@extends('layouts.app_parroquia')

@section('title', 'Dashboard - Párroco')
@section('header_title', 'Panel del Párroco')

@section('page_header')
    @php
        $nombreCompleto = trim((string) (auth()->user()?->name ?? ''));
        $primerNombre = explode(' ', $nombreCompleto)[0] ?: 'Párroco';
    @endphp
    <section class="welcome-banner mb-4" aria-labelledby="parrocoWelcomeTitle" data-welcome>
        <div class="welcome-banner__body">
            <div>
                <p class="welcome-banner__eyebrow">Panel del Párroco</p>
                <h1 id="parrocoWelcomeTitle" class="welcome-banner__title">¡<span data-greeting>Hola</span>, {{ $primerNombre }}!</h1>
                <ul class="welcome-banner__meta">
                    <li>
                        <i class="bi bi-calendar-event" aria-hidden="true"></i>
                        Periodo {{ session('periodo_activo_nombre') ?: 'sin seleccionar' }}
                    </li>
                    <li><i class="bi bi-eye" aria-hidden="true"></i>Vista de supervisión pastoral</li>
                </ul>
            </div>
        </div>
    </section>
@endsection

@section('content')
    @php
        // Estas cifras son calculadas por ParrocoController usando la capa Accessible*.
        $tarjetasParroco = [
            ['titulo' => 'Comunidades registradas', 'valor' => $totalComunidades, 'icono' => 'bi-geo-alt-fill', 'detalle' => 'Comunidades accesibles para tu rol'],
            ['titulo' => 'Inscripciones del periodo', 'valor' => $totalInscripciones, 'icono' => 'bi-person-check-fill', 'detalle' => 'Periodo seleccionado'],
            ['titulo' => 'Catequistas con grupo', 'valor' => $totalCatequistasAsignados, 'icono' => 'bi-person-badge-fill', 'detalle' => 'Asignadas durante este periodo'],
            ['titulo' => 'Grupos de catequesis', 'valor' => $totalGrupos, 'icono' => 'bi-collection-fill', 'detalle' => 'Grupos distintos con asignaciones'],
        ];

        // El enlace solo aparece si la ruta ya existe; no se generan enlaces inventados.
        $opcionesAcceso = [
            ['titulo' => 'Catequistas', 'descripcion' => 'Consultar el personal catequista', 'icono' => 'bi-person-vcard', 'rutas' => ['parroco.catequistas', 'parroco.catequistas.index']],
            ['titulo' => 'Evaluaciones', 'descripcion' => 'Supervisar resultados académicos', 'icono' => 'bi-clipboard2-check', 'rutas' => ['parroco.evaluaciones', 'parroco.evaluaciones.index']],
            ['titulo' => 'Boletas', 'descripcion' => 'Consultar boletas disponibles', 'icono' => 'bi-file-earmark-text', 'rutas' => ['parroco.boletas.index']],
            ['titulo' => 'Alumnos', 'descripcion' => 'Consultar el alumnado autorizado', 'icono' => 'bi-people', 'rutas' => ['parroco.alumnos.index', 'parroco.alumnos']],
        ];
        $accesosParroco = collect($opcionesAcceso)->map(function ($opcion) {
            $rutaEncontrada = collect($opcion['rutas'])->first(fn ($ruta) => \Illuminate\Support\Facades\Route::has($ruta));
            return $rutaEncontrada ? [...$opcion, 'ruta' => $rutaEncontrada] : null;
        })->filter()->values();

        $maxComunidad = max(1, (int) $asignacionesPorComunidad->max('total'));
        $maxNivel = max(1, (int) $asignacionesPorNivel->max('total'));
    @endphp

    <style>
        #parrocoDashboard {
            --pd-heading: #214781;
            --pd-border: #e2e8f0;
            --pd-muted: #66788f;
            color: #334155;
        }
        #parrocoDashboard .pd-stats .stats-card {
            border: 1px solid var(--pd-border);
            border-radius: 16px;
            box-shadow: 0 3px 14px rgba(30, 58, 138, .045);
            min-height: 121px;
        }
        #parrocoDashboard .pd-stats .stats-card .card-body {
            display: flex;
            align-items: center;
            gap: 13px;
            padding: 19px 16px;
        }
        #parrocoDashboard .pd-stats .stats-icon {
            flex: 0 0 46px;
            width: 46px;
            height: 46px;
            display: grid;
            place-items: center;
            border-radius: 13px;
            font-size: 1.22rem;
            color: #fff;
            background: #3b8fe5;
        }
        #parrocoDashboard .pd-stats .tone-1 .stats-icon { background: #398fef; }
        #parrocoDashboard .pd-stats .tone-2 .stats-icon { background: #efa832; }
        #parrocoDashboard .pd-stats .tone-3 .stats-icon { background: #1aab7f; }
        #parrocoDashboard .pd-stats .tone-4 .stats-icon { background: #e95773; }
        #parrocoDashboard .pd-stats .pd-stat-title {
            margin: 0 0 4px;
            font-size: .78rem;
            line-height: 1.35;
            color: #53657e;
            font-weight: 700;
        }
        #parrocoDashboard .pd-stats .stats-value {
            font-size: 1.52rem;
            font-weight: 800;
            line-height: 1.2;
            color: #203c6c;
            font-variant-numeric: tabular-nums;
        }
        #parrocoDashboard .pd-stat-help {
            color: #8090a3;
            font-size: .7rem;
            line-height: 1.45;
            margin-top: 4px;
            display: block;
        }
        #parrocoDashboard .pd-panel {
            background: #fff;
            border: 1px solid var(--pd-border);
            border-radius: 16px;
            box-shadow: 0 3px 14px rgba(30, 58, 138, .045);
            height: 100%;
            overflow: hidden;
        }
        #parrocoDashboard .pd-panel-head {
            padding: 17px 20px;
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 10px;
            border-bottom: 1px solid #ebf0f6;
        }
        #parrocoDashboard .pd-panel-title {
            color: var(--pd-heading);
            font-weight: 800;
            font-size: .98rem;
            margin: 0 0 4px;
        }
        #parrocoDashboard .pd-panel-subtitle {
            color: var(--pd-muted);
            font-size: .77rem;
            margin: 0;
            line-height: 1.55;
        }
        #parrocoDashboard .pd-panel-body { padding: 20px; }
        #parrocoDashboard .pd-mini-tag {
            border-radius: 30px;
            background: #edf6ff;
            color: #2c71ae;
            border: 1px solid #d5e9fc;
            padding: 5px 10px;
            font-size: .72rem;
            font-weight: 700;
            white-space: nowrap;
        }
        #parrocoDashboard .pd-chart-list { display: grid; gap: 16px; }
        #parrocoDashboard .pd-chart-item { min-width: 0; }
        #parrocoDashboard .pd-chart-label {
            display: flex;
            justify-content: space-between;
            align-items: baseline;
            gap: 12px;
            margin-bottom: 6px;
            font-size: .79rem;
            color: #3c526d;
        }
        #parrocoDashboard .pd-chart-label strong {
            color: #214781;
            font-variant-numeric: tabular-nums;
            flex: none;
        }
        #parrocoDashboard .pd-track {
            width: 100%;
            height: 12px;
            border-radius: 30px;
            overflow: hidden;
            background: #edf2f8;
        }
        #parrocoDashboard .pd-bar {
            height: 100%;
            border-radius: inherit;
            background: linear-gradient(90deg, #4c9ef0, #267cca);
        }
        #parrocoDashboard .pd-bar.pd-green {
            background: linear-gradient(90deg, #31bf9c, #149b74);
        }
        #parrocoDashboard .pd-empty {
            text-align: center;
            padding: 26px 13px;
            color: #718299;
            font-size: .81rem;
            line-height: 1.6;
        }
        #parrocoDashboard .pd-empty i { display: block; font-size: 1.75rem; color: #8bb9e6; margin-bottom: 8px; }
        #parrocoDashboard .pd-quick .quick-card {
            border: 1px solid var(--pd-border);
            border-radius: 15px;
            box-shadow: 0 2px 10px rgba(30, 58, 138, .04);
        }
        #parrocoDashboard .pd-quick .quick-title { color: #214781; font-size: .88rem; font-weight: 800; }
        #parrocoDashboard .pd-quick .quick-text { color: var(--pd-muted); font-size: .73rem; }
        #parrocoDashboard .pd-quick .quick-icon {
            width: 40px; height: 40px; display: grid; place-items: center;
            border-radius: 11px; background: #eaf4ff; color: #3587d2; font-size: 1.1rem;
            margin-bottom: 12px;
        }
        #parrocoDashboard .pd-quick .quick-card .card-body { padding: 18px; }
        #parrocoDashboard .pd-kpi-detail { display: grid; gap: 12px; }
        #parrocoDashboard .pd-kpi-detail-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            border-bottom: 1px solid #eff2f7;
            gap: 12px;
            padding-bottom: 12px;
            font-size: .8rem;
            color: #51647d;
        }
        #parrocoDashboard .pd-kpi-detail-row:last-child { border-bottom: 0; padding-bottom: 0; }
        #parrocoDashboard .pd-kpi-detail-row strong { color: #214781; font-size: 1.08rem; font-variant-numeric: tabular-nums; }
        #parrocoDashboard .pd-note { font-size: .75rem; color: var(--pd-muted); line-height: 1.65; margin: 0; }
        #parrocoDashboard .pd-assignments { font-size: .78rem; }
        #parrocoDashboard .pd-assignments th { color: #2c517d; font-size: .75rem; font-weight: 800; }
        #parrocoDashboard .pd-assignments td { color: #4f6176; }
        #parrocoDashboard .pd-section-heading { color: var(--pd-heading); font-weight: 800; font-size: 1rem; margin-bottom: 12px; }
        @media (max-width: 576px) {
            #parrocoDashboard .pd-panel-head, #parrocoDashboard .pd-panel-body { padding: 15px; }
            #parrocoDashboard .pd-stats .stats-card .card-body { padding: 14px; }
            #parrocoDashboard .pd-stats .stats-value { font-size: 1.35rem; }
        }
    </style>

    <div id="parrocoDashboard">
        {{-- Cuatro indicadores principales, mismo orden visual que Secretaría. --}}
        <section class="row g-3 g-lg-4 mb-4 pd-stats" aria-label="Indicadores generales">
            @foreach($tarjetasParroco as $tarjeta)
                <div class="col-sm-6 col-xl-3">
                    <article class="card stats-card card-hover tone-{{ $loop->iteration }} h-100">
                        <div class="card-body">
                            <span class="stats-icon" aria-hidden="true"><i class="bi {{ $tarjeta['icono'] }}"></i></span>
                            <div class="min-w-0">
                                <h2 class="pd-stat-title">{{ $tarjeta['titulo'] }}</h2>
                                <div class="stats-value">{{ number_format((int) $tarjeta['valor']) }}</div>
                                <small class="pd-stat-help">{{ $tarjeta['detalle'] }}</small>
                            </div>
                        </div>
                    </article>
                </div>
            @endforeach
        </section>

        {{-- Accesos rápidos: solo rutas existentes, sin permisos de edición nuevos. --}}
        @if($accesosParroco->isNotEmpty())
            <h2 class="pd-section-heading">Accesos rápidos</h2>
            <section class="row g-3 g-lg-4 mb-4 pd-quick" aria-label="Módulos de consulta">
                @foreach($accesosParroco as $acceso)
                    <div class="col-sm-6 col-xl-3">
                        <article class="card quick-card card-hover tone-{{ $loop->iteration }} h-100 position-relative">
                            <div class="card-body">
                                <span class="quick-icon" aria-hidden="true"><i class="bi {{ $acceso['icono'] }}"></i></span>
                                <h3 class="quick-title"><a href="{{ route($acceso['ruta']) }}" class="stretched-link">{{ $acceso['titulo'] }}</a></h3>
                                <p class="quick-text mb-0">{{ $acceso['descripcion'] }}</p>
                            </div>
                        </article>
                    </div>
                @endforeach
            </section>
        @endif

        {{-- Gráficas de distribución basadas únicamente en asignaciones del periodo activo. --}}
        <div class="row g-4 mb-4">
            <div class="col-lg-6">
                <section class="pd-panel" aria-labelledby="pdComunidadesTitulo">
                    <div class="pd-panel-head">
                        <div>
                            <h2 class="pd-panel-title" id="pdComunidadesTitulo">Asignaciones por comunidad</h2>
                            <p class="pd-panel-subtitle">Comunidad donde se imparte la catequesis.</p>
                        </div>
                        <span class="pd-mini-tag">Periodo activo</span>
                    </div>
                    <div class="pd-panel-body">
                        @if($asignacionesPorComunidad->isEmpty())
                            <div class="pd-empty"><i class="bi bi-bar-chart" aria-hidden="true"></i>No hay asignaciones para mostrar en este periodo.</div>
                        @else
                            <div class="pd-chart-list">
                                @foreach($asignacionesPorComunidad as $fila)
                                    <div class="pd-chart-item">
                                        <div class="pd-chart-label"><span>{{ $fila['nombre'] }}</span><strong>{{ number_format($fila['total']) }}</strong></div>
                                        <div class="pd-track" role="img" aria-label="{{ $fila['nombre'] }}: {{ $fila['total'] }} asignaciones">
                                            <div class="pd-bar" style="width: {{ round(($fila['total'] / $maxComunidad) * 100, 2) }}%"></div>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    </div>
                </section>
            </div>
            <div class="col-lg-6">
                <section class="pd-panel" aria-labelledby="pdNivelesTitulo">
                    <div class="pd-panel-head">
                        <div>
                            <h2 class="pd-panel-title" id="pdNivelesTitulo">Asignaciones por nivel</h2>
                            <p class="pd-panel-subtitle">Distribución de asignaciones según el nivel de catequesis.</p>
                        </div>
                        <span class="pd-mini-tag">Periodo activo</span>
                    </div>
                    <div class="pd-panel-body">
                        @if($asignacionesPorNivel->isEmpty())
                            <div class="pd-empty"><i class="bi bi-bar-chart" aria-hidden="true"></i>No hay niveles con grupos asignados en este periodo.</div>
                        @else
                            <div class="pd-chart-list">
                                @foreach($asignacionesPorNivel as $fila)
                                    <div class="pd-chart-item">
                                        <div class="pd-chart-label"><span>{{ $fila['nombre'] }}</span><strong>{{ number_format($fila['total']) }}</strong></div>
                                        <div class="pd-track" role="img" aria-label="{{ $fila['nombre'] }}: {{ $fila['total'] }} asignaciones">
                                            <div class="pd-bar pd-green" style="width: {{ round(($fila['total'] / $maxNivel) * 100, 2) }}%"></div>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    </div>
                </section>
            </div>
        </div>

        {{-- Resumen adicional: las evaluaciones son registros por rubro, no promedios ni alumnos aprobados. --}}
        <div class="row g-4 mb-4">
            <div class="col-lg-4">
                <section class="pd-panel" aria-labelledby="pdResumenTitulo">
                    <div class="pd-panel-head">
                        <div>
                            <h2 class="pd-panel-title" id="pdResumenTitulo">Resumen académico</h2>
                            <p class="pd-panel-subtitle">Cantidades disponibles para supervisión.</p>
                        </div>
                    </div>
                    <div class="pd-panel-body">
                        <div class="pd-kpi-detail">
                            <div class="pd-kpi-detail-row"><span>Alumnos registrados (consulta general)</span><strong>{{ number_format($totalAlumnos) }}</strong></div>
                            <div class="pd-kpi-detail-row"><span>Evaluaciones registradas en el periodo</span><strong>{{ number_format($totalEvaluaciones) }}</strong></div>
                            <div class="pd-kpi-detail-row"><span>Asignaciones académicas del periodo</span><strong>{{ number_format($totalAsignaciones) }}</strong></div>
                            <div class="pd-kpi-detail-row"><span>Comunidades con asignación</span><strong>{{ number_format($totalComunidadesConGrupos) }}</strong></div>
                            <div class="pd-kpi-detail-row"><span>Catequistas registrados (consulta general)</span><strong>{{ number_format($totalCatequistas) }}</strong></div>
                        </div>
                    </div>
                </section>
            </div>
            <div class="col-lg-8">
                <section class="pd-panel" aria-labelledby="pdAsignacionesTitulo">
                    <div class="pd-panel-head">
                        <div>
                            <h2 class="pd-panel-title" id="pdAsignacionesTitulo">Asignaciones recientes del periodo</h2>
                            <p class="pd-panel-subtitle">Grupos, niveles, comunidades y catequistas responsables.</p>
                        </div>
                    </div>
                    <div class="pd-panel-body">
                        @if($ultimasAsignaciones->isEmpty())
                            <div class="pd-empty"><i class="bi bi-diagram-3" aria-hidden="true"></i>Todavía no hay asignaciones registradas en este periodo.</div>
                        @else
                            <div class="table-responsive">
                                <table class="table table-hover align-middle pd-assignments mb-0">
                                    <thead>
                                    <tr>
                                        <th scope="col">Comunidad</th>
                                        <th scope="col">Grupo</th>
                                        <th scope="col">Nivel</th>
                                        <th scope="col">Catequista</th>
                                    </tr>
                                    </thead>
                                    <tbody>
                                    @foreach($ultimasAsignaciones as $asignacion)
                                        <tr>
                                            <td>{{ $asignacion->comunidad?->comunidad ?? 'Sin comunidad' }}</td>
                                            <td>{{ $asignacion->grupo?->nombre ?? 'Sin grupo' }}</td>
                                            <td>{{ $asignacion->nivel?->nivel ?? 'Sin nivel' }}</td>
                                            <td>{{ $asignacion->catequista?->name ?? 'Sin catequista' }}</td>
                                        </tr>
                                    @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @endif
                    </div>
                </section>
            </div>
        </div>

        <p class="pd-note mb-3"><i class="bi bi-info-circle me-1" aria-hidden="true"></i>
            Las gráficas muestran <strong>número de asignaciones</strong>, no número de alumnos. Las comunidades se refieren al lugar donde se imparte catequesis, no a la comunidad de residencia del alumno. Las evaluaciones contabilizan registros de calificaciones por rubro, no porcentajes de aprobación.
        </p>
    </div>
@endsection
