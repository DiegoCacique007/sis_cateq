@extends('layouts.app_parroquia')

@section('title', 'Supervisión de Evaluaciones - Párroco')
@section('header_title', 'Supervisión de Evaluaciones')
@section('header_subtitle', 'Consulta las calificaciones de los grupos y unidades del periodo activo.')

@section('content')
    @php
        // Los datos son los que devuelve ParrocoController::evaluaciones() bajo sus permisos actuales.
        // Un contexto completo es indispensable para calcular estadísticas de alumnos y calificaciones.
        $consultaCompleta = !($error_periodo ?? false)
            && filled($sacramento)
            && filled($nivelId)
            && filled($asignacionId)
            && filled($unidadId);

        $asignacionElegida = $consultaCompleta
            ? $asignaciones->firstWhere('id', (int) $asignacionId)
            : null;
        $unidadElegida = $consultaCompleta
            ? $unidades->firstWhere('id', (int) $unidadId)
            : null;

        $alumnosDelGrupo = $consultaCompleta ? $alumnos->count() : null;
        $rubrosDeEvaluacion = $consultaCompleta ? $rubros->count() : null;
        $calificacionesRegistradas = null;
        $calificacionesPendientes = null;

        if ($consultaCompleta) {
            $calificacionesRegistradas = 0;
            foreach ($alumnos as $inscripcion) {
                foreach ($rubros as $rubro) {
                    // 0 cuenta como calificación capturada, no como dato pendiente.
                    if (($calificacionesMap[$inscripcion->id][$rubro->id] ?? null) !== null) {
                        $calificacionesRegistradas++;
                    }
                }
            }
            $calificacionesPendientes = ($alumnosDelGrupo * $rubrosDeEvaluacion) - $calificacionesRegistradas;
        }
    @endphp

    <style>
        /* Solo estilos de la tabla académica; los paneles usan x-listado.* y sus estilos globales. */
        #evaluacionesParroco .pe-table { min-width: 780px; font-size: .83rem; margin-bottom: 0; }
        #evaluacionesParroco .pe-table thead th {
            background: #f0f7ff; color: #264b7b; font-size: .77rem;
            font-weight: 750; padding: 13px 12px; border-bottom: 1px solid #dceaf7;
            white-space: nowrap; vertical-align: middle;
        }
        #evaluacionesParroco .pe-table tbody td {
            padding: 12px; color: #475569; border-bottom-color: #edf2f7;
            vertical-align: middle;
        }
        #evaluacionesParroco .pe-table tbody tr:last-child td { border-bottom: 0; }
        #evaluacionesParroco .pe-alumno { font-weight: 750; color: #20467c; overflow-wrap: anywhere; }
        #evaluacionesParroco .pe-valor { font-weight: 750; font-variant-numeric: tabular-nums; }
        #evaluacionesParroco .pe-promedio { font-weight: 800; font-variant-numeric: tabular-nums; }
        #evaluacionesParroco .pe-estado {
            display: inline-block; border-radius: 30px; padding: 5px 10px;
            font-size: .73rem; font-weight: 750; white-space: nowrap;
        }
        #evaluacionesParroco .pe-pendiente { color: #475569; background: #f1f5f9; border: 1px solid #e2e8f0; }
        #evaluacionesParroco .pe-parcial { color: #98620c; background: #fff8e7; border: 1px solid #f7e4ad; }
        #evaluacionesParroco .pe-aprobado { color: #18784e; background: #e9f9f0; border: 1px solid #bcebd2; }
        #evaluacionesParroco .pe-reprobado { color: #b93749; background: #fff1f2; border: 1px solid #f8d1d7; }
        #evaluacionesParroco .pe-contexto {
            display: flex; gap: 9px 16px; flex-wrap: wrap; margin-bottom: 14px;
            color: #64748b; font-size: .79rem;
        }
        #evaluacionesParroco .pe-contexto strong { color: #334155; }
        /* Formulario en dos filas, como antes, con Buscar y Limpiar visibles al lado de Unidad. */
        #evaluacionesParroco .pe-filter-panel {
            background: #fff; border: 1px solid #e2e8f0; border-radius: 16px;
            box-shadow: 0 3px 12px rgba(30,58,138,.045); margin-bottom: 20px; overflow: hidden;
        }
        #evaluacionesParroco .pe-filter-head {
            padding: 17px 21px; border-bottom: 1px solid #edf2f7;
            display: flex; align-items: center; justify-content: space-between; gap: 14px; flex-wrap: wrap;
        }
        #evaluacionesParroco .pe-filter-title { font-size: .98rem; font-weight: 800; color: #214781; margin: 0 0 5px; }
        #evaluacionesParroco .pe-filter-description { color: #64748b; font-size: .81rem; margin: 0; }
        #evaluacionesParroco .pe-filter-tag {
            border: 1px solid #d9e4f0; border-radius: 999px; padding: 7px 12px;
            color: #2674b5; background: #f5faff; font-size: .75rem; font-weight: 700;
        }
        #evaluacionesParroco .pe-filter-body { padding: 20px 21px; }
        #evaluacionesParroco .pe-filter-body .form-select { min-height: 43px; border-radius: 9px; font-size: .87rem; }
        #evaluacionesParroco .pe-filter-body .form-label { color: #475569; }
        #evaluacionesParroco .pe-filter-actions { display: flex; gap: 10px; align-items: stretch; flex-wrap: wrap; }
        #evaluacionesParroco .pe-filter-actions .btn { min-height: 43px; border-radius: 9px; font-weight: 700; }
        #evaluacionesParroco .pe-search-button { flex: 1 1 170px; }
        #evaluacionesParroco .pe-clear-button { flex: 0 1 auto; display: inline-flex; align-items: center; justify-content: center; }
        #evaluacionesParroco .pe-filter-alert { font-size: .8rem; margin: 15px 0 0; padding: 11px 13px; }
        @media (max-width: 767.98px) {
            #evaluacionesParroco .pe-filter-head, #evaluacionesParroco .pe-filter-body { padding: 15px; }
        }
    </style>

    <div id="evaluacionesParroco" class="gu-wrap lst-wrap">
        {{-- Cuatro indicadores del grupo y la unidad elegidos; no son totales generales inventados. --}}
        <x-listado.resumen etiqueta="Indicadores de la consulta de evaluaciones">
            <div class="gu-stat gu-blue">
                <span class="gu-stat-icon"><i class="bi bi-people-fill" aria-hidden="true"></i></span>
                <span class="gu-stat-info">
                    <span class="gu-stat-title">Alumnos del grupo</span>
                    <strong class="gu-stat-value">{{ $alumnosDelGrupo === null ? '—' : number_format($alumnosDelGrupo) }}</strong>
                </span>
            </div>
            <div class="gu-stat gu-orange">
                <span class="gu-stat-icon"><i class="bi bi-ui-checks-grid" aria-hidden="true"></i></span>
                <span class="gu-stat-info">
                    <span class="gu-stat-title">Rubros de evaluación</span>
                    <strong class="gu-stat-value">{{ $rubrosDeEvaluacion === null ? '—' : number_format($rubrosDeEvaluacion) }}</strong>
                </span>
            </div>
            <div class="gu-stat gu-green">
                <span class="gu-stat-icon"><i class="bi bi-clipboard-check-fill" aria-hidden="true"></i></span>
                <span class="gu-stat-info">
                    <span class="gu-stat-title">Calificaciones registradas</span>
                    <strong class="gu-stat-value">{{ $calificacionesRegistradas === null ? '—' : number_format($calificacionesRegistradas) }}</strong>
                </span>
            </div>
            <div class="gu-stat gu-red">
                <span class="gu-stat-icon"><i class="bi bi-clock-history" aria-hidden="true"></i></span>
                <span class="gu-stat-info">
                    <span class="gu-stat-title">Calificaciones pendientes</span>
                    <strong class="gu-stat-value">{{ $calificacionesPendientes === null ? '—' : number_format($calificacionesPendientes) }}</strong>
                </span>
            </div>
        </x-listado.resumen>

        @if($error_periodo ?? false)
            <div class="alert alert-warning" role="alert">
                <i class="bi bi-exclamation-triangle-fill me-1" aria-hidden="true"></i>
                Selecciona un periodo activo desde la barra superior para consultar evaluaciones.
            </div>
        @else
            {{-- Filtros en dos filas, como el formulario original: la búsqueda no se pierde. --}}
            <section class="pe-filter-panel" aria-labelledby="peFiltrosTitulo">
                <div class="pe-filter-head">
                    <div>
                        <h2 id="peFiltrosTitulo" class="pe-filter-title">
                            <i class="bi bi-funnel me-2" aria-hidden="true"></i>Filtros de búsqueda
                        </h2>
                        <p class="pe-filter-description">Selecciona sacramento, nivel, grupo y unidad para consultar las calificaciones del periodo activo.</p>
                    </div>
                    <span class="pe-filter-tag">Consulta académica</span>
                </div>

                <div class="pe-filter-body">
                    <form method="GET" action="{{ route('parroco.evaluaciones.index') }}" id="peFormFiltros">
                        <div class="row g-3 align-items-end">
                            {{-- Primera fila: sacramento, nivel y grupo. --}}
                            <div class="col-12 col-md-3">
                                <label for="peSacramento" class="form-label small fw-semibold mb-1">Sacramento</label>
                                <select id="peSacramento" name="sacramento" class="form-select">
                                    <option value="">Selecciona un sacramento</option>
                                    <option value="primera_comunion" @selected($sacramento === 'primera_comunion')>Primera Comunión</option>
                                    <option value="confirmacion" @selected($sacramento === 'confirmacion')>Confirmación</option>
                                </select>
                            </div>
                            <div class="col-12 col-md-3">
                                <label for="peNivel" class="form-label small fw-semibold mb-1">Nivel</label>
                                <select id="peNivel" name="nivel_id" class="form-select" @disabled(!$sacramento || $niveles->isEmpty())>
                                    <option value="">Selecciona un nivel</option>
                                    @foreach($niveles as $nivel)
                                        <option value="{{ $nivel->id }}" @selected((string) $nivelId === (string) $nivel->id)>
                                            Nivel {{ $nivel->numero ?? $nivel->nivel }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-12 col-md-6">
                                <label for="peAsignacion" class="form-label small fw-semibold mb-1">Grupo / Asignación</label>
                                <select id="peAsignacion" name="asignacion_id" class="form-select" @disabled(!$nivelId || $asignaciones->isEmpty())>
                                    <option value="">Selecciona una asignación</option>
                                    @foreach($asignaciones as $asig)
                                        <option value="{{ $asig->id }}" @selected((string) $asignacionId === (string) $asig->id)>
                                            {{ $asig->nombre_completo }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>

                            {{-- Segunda fila: unidad y acciones, ambas siempre visibles. --}}
                            <div class="col-12 col-md-6">
                                <label for="peUnidad" class="form-label small fw-semibold mb-1">Unidad</label>
                                <select id="peUnidad" name="unidad_id" class="form-select" @disabled(!$nivelId || $unidades->isEmpty())>
                                    <option value="">Selecciona una unidad</option>
                                    @foreach($unidades as $unidad)
                                        <option value="{{ $unidad->id }}" @selected((string) $unidadId === (string) $unidad->id)>
                                            Unidad {{ $unidad->numero }}: {{ $unidad->nombre }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-12 col-md-6">
                                <div class="pe-filter-actions">
                                    <button type="submit" class="btn btn-primary pe-search-button">
                                        <i class="bi bi-search me-1" aria-hidden="true"></i>Buscar evaluaciones
                                    </button>
                                    <a href="{{ route('parroco.evaluaciones.index') }}" class="btn btn-outline-secondary pe-clear-button" title="Limpiar filtros">
                                        <i class="bi bi-arrow-counterclockwise me-1" aria-hidden="true"></i>Limpiar
                                    </a>
                                </div>
                            </div>
                        </div>

                        {{-- Aviso solo si un filtro seleccionado no tiene opciones reales. --}}
                        @if($sacramento && $niveles->isEmpty())
                            <div class="alert alert-warning pe-filter-alert" role="status">
                                <i class="bi bi-info-circle me-1" aria-hidden="true"></i>
                                No hay niveles disponibles para este sacramento en el periodo activo y con tu acceso.
                            </div>
                        @elseif($nivelId && $asignaciones->isEmpty())
                            <div class="alert alert-warning pe-filter-alert" role="status">
                                <i class="bi bi-info-circle me-1" aria-hidden="true"></i>
                                No hay grupos disponibles para el nivel seleccionado.
                            </div>
                        @elseif($nivelId && $unidades->isEmpty())
                            <div class="alert alert-warning pe-filter-alert" role="status">
                                <i class="bi bi-info-circle me-1" aria-hidden="true"></i>
                                No hay unidades registradas para el nivel seleccionado.
                            </div>
                        @endif
                    </form>
                </div>
            </section>

            @if($consultaCompleta)
                <x-listado.resultados
                    titulo="Resultados de evaluación"
                    :total="$alumnos->count()"
                    unidad="alumno"
                    unidades="alumnos"
                    ayuda="Consulta de solo lectura. Las calificaciones son registradas por los catequistas.">
                    @if($alumnos->isEmpty())
                        <x-listado.vacio
                            titulo="No se encontraron alumnos"
                            texto="No existen alumnos inscritos para el grupo y la unidad seleccionados." />
                    @else
                        <div class="pe-contexto" aria-label="Contexto de la consulta">
                            <span><i class="bi bi-geo-alt me-1" aria-hidden="true"></i>Comunidad: <strong>{{ $asignacionElegida?->comunidad?->comunidad ?? 'Sin comunidad' }}</strong></span>
                            <span><i class="bi bi-collection me-1" aria-hidden="true"></i>Grupo: <strong>{{ $asignacionElegida?->grupo?->nombre ?? 'Sin grupo' }}</strong></span>
                            <span><i class="bi bi-person-workspace me-1" aria-hidden="true"></i>Catequista: <strong>{{ $asignacionElegida?->catequista?->name ?? 'Sin catequista' }}</strong></span>
                            <span><i class="bi bi-book me-1" aria-hidden="true"></i>Unidad: <strong>{{ $unidadElegida?->numero ?? '—' }}</strong></span>
                        </div>
                        <div class="table-responsive">
                            <table class="table table-hover align-middle pe-table">
                                <thead>
                                <tr>
                                    <th scope="col" style="width:50px">No.</th>
                                    <th scope="col" style="min-width:210px">Alumno</th>
                                    @foreach($rubros as $rubro)
                                        <th scope="col" class="text-center">{{ $rubro->nombre }}</th>
                                    @endforeach
                                    <th scope="col" class="text-center">Promedio</th>
                                    <th scope="col" class="text-center">Estado</th>
                                </tr>
                                </thead>
                                <tbody>
                                @foreach($alumnos as $inscripcion)
                                    @php
                                        $alumno = $inscripcion->alumno;
                                        $promedio = $promedios[$inscripcion->id] ?? null;
                                        $califs = $calificacionesMap[$inscripcion->id] ?? [];

                                        // El estado mantiene la misma regla del módulo original.
                                        if (count($califs) === 0) {
                                            $estado = 'Pendiente';
                                            $estadoClase = 'pe-pendiente';
                                        } elseif (count($califs) < $rubros->count()) {
                                            $estado = 'Parcial';
                                            $estadoClase = 'pe-parcial';
                                        } elseif ($promedio !== null && $promedio >= 6.0) {
                                            $estado = 'Aprobado';
                                            $estadoClase = 'pe-aprobado';
                                        } else {
                                            $estado = 'Reprobado';
                                            $estadoClase = 'pe-reprobado';
                                        }
                                    @endphp
                                    <tr>
                                        <td class="text-muted fw-semibold">{{ $loop->iteration }}</td>
                                        <td class="pe-alumno">
                                            {{ trim(($alumno?->nombre ?? '').' '.($alumno?->apellido_paterno ?? '').' '.($alumno?->apellido_materno ?? '')) }}
                                        </td>
                                        @foreach($rubros as $rubro)
                                            <td class="text-center">
                                                @if(isset($califs[$rubro->id]))
                                                    <span class="pe-valor">{{ number_format($califs[$rubro->id], 1) }}</span>
                                                @else
                                                    <span class="text-muted">—</span>
                                                @endif
                                            </td>
                                        @endforeach
                                        <td class="text-center">
                                            @if($promedio !== null)
                                                <span class="pe-promedio {{ $promedio >= 6 ? 'text-success' : 'text-danger' }}">
                                                        {{ number_format($promedio, 1) }}
                                                    </span>
                                            @else
                                                <span class="text-muted">—</span>
                                            @endif
                                        </td>
                                        <td class="text-center"><span class="pe-estado {{ $estadoClase }}">{{ $estado }}</span></td>
                                    </tr>
                                @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </x-listado.resultados>
            @else
                <x-listado.resultados
                    titulo="Resultados de evaluación"
                    :total="0"
                    unidad="alumno"
                    unidades="alumnos"
                    ayuda="Selecciona todos los filtros para consultar las calificaciones del grupo.">
                    <x-listado.vacio
                        titulo="Selecciona los filtros para iniciar"
                        texto="Elige sacramento, nivel, grupo/asignación y unidad para visualizar las evaluaciones." />
                </x-listado.resultados>
            @endif
        @endif

        <p class="gu-note mt-3">
            <i class="bi bi-eye me-1" aria-hidden="true"></i>
            Esta pantalla es de solo lectura. Los indicadores corresponden únicamente al grupo y a la unidad seleccionados.
            «—» significa que todavía falta seleccionar el contexto de la consulta.
        </p>
    </div>
@endsection

@push('scripts')
    <script>
        (() => {
            const sacramento = document.getElementById('peSacramento');
            const nivel = document.getElementById('peNivel');
            const asignacion = document.getElementById('peAsignacion');
            const unidad = document.getElementById('peUnidad');

            // Conservar el formulario y el botón Buscar; los filtros padre actualizan opciones.
            const formulario = document.getElementById('peFormFiltros');
            const enviarFormulario = () => formulario?.requestSubmit();

            sacramento?.addEventListener('change', () => {
                if (nivel) nivel.value = '';
                if (asignacion) asignacion.value = '';
                if (unidad) unidad.value = '';
                enviarFormulario();
            });
            nivel?.addEventListener('change', () => {
                if (asignacion) asignacion.value = '';
                if (unidad) unidad.value = '';
                enviarFormulario();
            });
            asignacion?.addEventListener('change', () => {
                if (unidad) unidad.value = '';
                enviarFormulario();
            });
        })();
    </script>
@endpush
