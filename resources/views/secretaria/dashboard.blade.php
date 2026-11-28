@extends('layouts.app_parroquia')

@section('title', 'Dashboard - Secretaría')
@section('page_header')
    @php
        $primerNombre = explode(' ', trim(auth()->user()->name))[0] ?: auth()->user()->name;
    @endphp
    {{-- Banda de bienvenida. El saludo se ajusta en el navegador a su hora local (la aplicación trabaja en UTC);
         sin JavaScript queda «¡Hola, …!». --}}
    <section class="welcome-banner mb-4" data-welcome aria-labelledby="welcome-title">
        <div class="welcome-banner__body">
            <div>
                <p class="welcome-banner__eyebrow">Panel de Secretaría</p>
                <h1 id="welcome-title" class="welcome-banner__title">¡<span
                        data-greeting>Hola</span>, {{ $primerNombre }}!</h1>
                <ul class="welcome-banner__meta">
                    <li><i class="bi bi-calendar-event"
                           aria-hidden="true"></i>Periodo {{ session('periodo_activo_nombre') ?: 'sin seleccionar' }}
                    </li>
                    <li>
                        <i class="bi bi-person-plus" aria-hidden="true"></i>
                        @if($solicitudesPendientes > 0)
                            <a href="{{ route('secretaria.usuarios.index', ['seccion' => 'pendientes']) }}">{{ $solicitudesPendientes === 1 ? '1 solicitud pendiente' : $solicitudesPendientes.' solicitudes pendientes' }}</a>
                        @else
                            Sin solicitudes pendientes
                        @endif
                    </li>
                </ul>
            </div>
            <a href="{{ route('secretaria.inscripciones.index') }}" class="btn btn-light welcome-banner__cta">
                <i class="bi bi-plus-lg" aria-hidden="true"></i>Nueva inscripción
            </a>
        </div>
    </section>
@endsection

@section('content')
    @php
        $hayInscripciones = collect($datos['inscripcionesPorFecha'])->contains(fn ($serie) => array_sum($serie['values']) > 0);
        $hayAltas = array_sum($datos['altas7Dias']['values']) > 0;
        $hayComunidades = $datos['alumnosPorComunidad']['total'] > 0;
        $conGrupo = $datos['inscripcionesConGrupo'];
        $nombreAlumno = fn ($alumno) => trim(preg_replace('/\s+/u', ' ', "{$alumno?->nombre} {$alumno?->apellido_paterno} {$alumno?->apellido_materno}"));
    @endphp

    {{-- Datos de las gráficas: solo cifras calculadas por DashboardController (JSON escapado). --}}
    <script type="application/json"
            id="dashboard-data">{!! json_encode($datos, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}</script>

    {{-- Tarjetas de cifras --}}
    <div class="row g-3 g-lg-4 mb-4">
        @foreach($tarjetas as $tarjeta)
            <div class="col-sm-6 col-xl-3">
                <div class="card stats-card card-hover tone-{{ $loop->iteration }} h-100">
                    <div class="card-body">
                        <div class="d-flex align-items-center">
                            <div class="flex-shrink-0">
                                <div class="stats-icon"><i class="bi {{ $tarjeta['icono'] }}" aria-hidden="true"></i>
                                </div>
                            </div>
                            <div class="flex-grow-1 ms-3 min-w-0">
                                <p class="h6 mb-0">{{ $tarjeta['titulo'] }}</p>
                                <div class="stats-value"
                                     data-stat="{{ $tarjeta['clave'] }}">{{ number_format($tarjeta['valor']) }}</div>
                                @if(isset($tarjeta['comparacion']['texto']))
                                    @php $variacion = $tarjeta['comparacion']['variacion']; @endphp
                                    <small
                                        class="d-block {{ $variacion > 0 ? 'text-success-emphasis' : ($variacion < 0 ? 'text-danger-emphasis' : 'text-body-secondary') }}"
                                        data-variation="{{ $tarjeta['clave'] }}">
                                        <i class="bi {{ $variacion > 0 ? 'bi-arrow-up' : ($variacion < 0 ? 'bi-arrow-down' : 'bi-dash') }}"
                                           aria-hidden="true"></i> {{ $tarjeta['comparacion']['texto'] }}
                                    </small>
                                @elseif(isset($tarjeta['comparacion']['nota']))
                                    <small
                                        class="d-block text-body-secondary">{{ $tarjeta['comparacion']['nota'] }}</small>
                                @endif
                                @if($tarjeta['detalle'])
                                    <small class="d-block text-body-secondary">{{ $tarjeta['detalle'] }}</small>
                                @endif
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    {{-- Accesos rápidos --}}
    @php
        $accesos = [
            ['Alumnos', 'Expedientes y búsqueda', 'bi-person-vcard', 'secretaria.alumnos.index'],
            ['Inscripciones', 'Registro del periodo', 'bi-card-checklist', 'secretaria.inscripciones.index'],
            ['Asignar grupos', 'Grupos, niveles y catequistas', 'bi-diagram-3', 'secretaria.asigna_grupo.index'],
            ['Boletas', 'Resultados de evaluación', 'bi-printer', 'secretaria.boletas.index'],
        ];
    @endphp
    <div class="row g-3 g-lg-4 mb-4" data-quick-access aria-label="Accesos rápidos">
        @foreach($accesos as [$titulo, $texto, $icono, $ruta])
            <div class="col-6 col-xl-3">
                <div class="card quick-card card-hover tone-{{ $loop->iteration }} h-100 position-relative">
                    <div class="card-body">
                        <span class="quick-icon"><i class="bi {{ $icono }}" aria-hidden="true"></i></span>
                        <div class="min-w-0">
                            <h2 class="quick-title"><a href="{{ route($ruta) }}" class="stretched-link"
                                                       data-quick-title>{{ $titulo }}</a></h2>
                            <p class="quick-text d-none d-sm-block">{{ $texto }}</p>
                        </div>
                        <i class="bi bi-arrow-right quick-arrow d-none d-sm-inline" aria-hidden="true"></i>
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    {{-- Línea de inscripciones y actividad reciente --}}
    <div class="row g-4 mb-4">
        <div class="col-lg-8">
            <div class="card h-100">
                <div class="card-header d-flex flex-wrap gap-2 justify-content-between align-items-center">
                    <h2 class="h5 card-title mb-0">Inscripciones por fecha de registro</h2>
                    <div class="btn-group btn-group-sm" role="group" aria-label="Rango de la gráfica">
                        @foreach(['7d' => '7D', '30d' => '30D', '90d' => '90D', '1y' => '1Y'] as $rango => $etiqueta)
                            <button type="button" class="btn btn-outline-primary {{ $rango === '7d' ? 'active' : '' }}"
                                    data-chart-period="{{ $rango }}"
                                    aria-pressed="{{ $rango === '7d' ? 'true' : 'false' }}">{{ $etiqueta }}</button>
                        @endforeach
                    </div>
                </div>
                <div class="card-body">
                    @if($hayInscripciones)
                        <div id="inscripcionesChart" aria-label="Inscripciones por fecha de registro"
                             style="min-height: 320px;"></div>
                    @else
                        <div class="chart-empty" data-chart-empty="inscripciones">Aún no hay inscripciones registradas
                            en los últimos 12 meses.
                        </div>
                    @endif
                    <p class="small text-body-secondary mb-0 mt-2">Según la fecha en que se registró cada inscripción en
                        el sistema, de todos los periodos. 90D agrupa por semana y 1Y por mes.</p>
                    <table class="visually-hidden">
                        <caption>Inscripciones registradas por mes (últimos 12 meses)</caption>
                        <tbody>
                        @foreach($datos['inscripcionesPorFecha']['1y']['labels'] as $i => $mes)
                            <tr>
                                <th scope="row">{{ $mes }}</th>
                                <td>{{ $datos['inscripcionesPorFecha']['1y']['values'][$i] }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="col-lg-4">
            <div class="card card-fill-row">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h2 class="h5 card-title mb-0">Actividad reciente</h2>
                    <a href="{{ route('secretaria.usuarios.index', ['seccion' => 'pendientes']) }}" class="small">Solicitudes</a>
                </div>
                <div class="card-body">
                    @if($actividad->isEmpty())
                        <p class="text-body-secondary mb-0">Sin actividad reciente.</p>
                    @else
                        <div class="activity-feed">
                            @foreach($actividad as $evento)
                                @php
                                    $tono = match ($evento['tipo']) {
                                        'aprobada' => 'success',
                                        'bloquear' => 'danger',
                                        'reactivar', 'solicitud' => 'primary',
                                        default => 'neutral',
                                    };
                                @endphp
                                <div class="activity-item" data-activity="{{ $evento['tipo'] }}">
                                    <div class="activity-icon activity-icon--{{ $tono }}"><i
                                            class="bi {{ $evento['icono'] }}" aria-hidden="true"></i></div>
                                    <div class="activity-content">
                                        <p class="mb-1">{{ $evento['titulo'] }}</p>
                                        <small>{{ implode(' · ', [...array_values($evento['detalle']), $evento['hace']]) }}</small>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </div>

    {{-- Altas de alumnos y alumnos por comunidad --}}
    <div class="row g-4 mb-4">
        <div class="col-lg-6">
            <div class="card h-100">
                <div class="card-header">
                    <h2 class="h5 card-title mb-0">Alumnos dados de alta (últimos 7 días)</h2>
                </div>
                <div class="card-body">
                    @if($hayAltas)
                        <div id="altasChart" aria-label="Alumnos dados de alta en los últimos 7 días"
                             style="min-height: 280px;"></div>
                    @else
                        <div class="chart-empty" data-chart-empty="altas">No se dieron de alta alumnos en los últimos 7
                            días.
                        </div>
                    @endif
                    <table class="visually-hidden">
                        <caption>Alumnos dados de alta por día</caption>
                        <tbody>
                        @foreach($datos['altas7Dias']['labels'] as $i => $dia)
                            <tr>
                                <th scope="row">{{ $dia }}</th>
                                <td>{{ $datos['altas7Dias']['values'][$i] }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <div class="col-lg-6">
            <div class="card h-100">
                <div class="card-header">
                    <h2 class="h5 card-title mb-0">Alumnos por comunidad</h2>
                </div>
                <div class="card-body">
                    @if($hayComunidades)
                        <div id="comunidadesChart" aria-label="Alumnos registrados por comunidad"
                             style="min-height: 280px;"></div>
                    @else
                        <div class="chart-empty" data-chart-empty="comunidades">Aún no hay alumnos registrados en una
                            comunidad.
                        </div>
                    @endif
                    <table class="visually-hidden">
                        <caption>Alumnos registrados por comunidad</caption>
                        <tbody>
                        @foreach($datos['alumnosPorComunidad']['labels'] as $i => $comunidad)
                            <tr>
                                <th scope="row">{{ $comunidad }}</th>
                                <td>{{ $datos['alumnosPorComunidad']['values'][$i] }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    {{-- Últimas inscripciones e inscripciones con grupo --}}
    <div class="row g-4">
        <div class="col-lg-8">
            <div class="card h-100">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h2 class="h5 card-title mb-0">Últimas inscripciones del periodo</h2>
                    <a href="{{ route('secretaria.inscripciones.index') }}" class="small">Ver todas</a>
                </div>
                <div class="card-body">
                    @if($ultimasInscripciones->isEmpty())
                        <p class="text-body-secondary mb-0">Aún no hay inscripciones en este periodo.</p>
                    @else
                        <div class="table-responsive">
                            <table class="table table-hover mb-0">
                                <thead class="table-light">
                                <tr>
                                    <th scope="col">Alumno</th>
                                    <th scope="col">Comunidad</th>
                                    <th scope="col">Grupo</th>
                                    <th scope="col">Fecha</th>
                                </tr>
                                </thead>
                                <tbody id="ultimas-inscripciones">
                                @foreach($ultimasInscripciones as $inscripcion)
                                    <tr>
                                        <td>{{ $nombreAlumno($inscripcion->alumno) }}</td>
                                        <td>{{ $inscripcion->alumno?->comunidad?->comunidad ?? 'Sin comunidad' }}</td>
                                        <td>{{ $inscripcion->grupo?->nombre ?? 'Sin grupo' }}</td>
                                        <td>{{ $inscripcion->created_at?->format('d/m/Y') }}</td>
                                    </tr>
                                @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>
            </div>
        </div>

        <div class="col-lg-4">
            <div class="card h-100">
                <div class="card-header">
                    <h2 class="h5 card-title mb-0">Inscripciones con grupo</h2>
                </div>
                <div class="card-body">
                    @if($conGrupo['total'] > 0)
                        <div id="conGrupoChart"
                             aria-label="Porcentaje de inscripciones del periodo con grupo asignado"></div>
                        <p class="text-center small text-body-secondary mb-0">
                            {{ number_format($conGrupo['conGrupo']) }} de {{ number_format($conGrupo['total']) }}
                            inscripciones del periodo tienen grupo asignado
                            ({{ number_format($conGrupo['porcentaje'], 1, ',', '.') }} %).
                        </p>
                    @else
                        <div class="chart-empty" data-chart-empty="con-grupo">Aún no hay inscripciones en este
                            periodo.
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </div>

@endsection

@push('scripts')
    @vite(['resources/js/secretaria-dashboard.js'])
@endpush
