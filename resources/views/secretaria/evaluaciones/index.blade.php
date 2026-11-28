@extends('layouts.app_parroquia')

@php
    $route_name = ($route_prefix ?? 'secretaria.') . 'evaluaciones.index';
    // El periodo se selecciona desde la barra superior del sistema.
    // Se conserva este parámetro porque el controlador actual lo utiliza para la consulta.
    $periodoActivoId = session('periodo_activo_id', $periodoId ?? '');
@endphp

@section('title', 'Evaluaciones - Secretaría')
@section('header_title', 'Evaluaciones')
@section('header_subtitle', 'Consulta las calificaciones registradas por los catequistas durante el periodo activo.')

@section('content')
    @php
        // Los indicadores corresponden únicamente al grupo y unidad consultados.
        // No se calculan totales generales porque el controlador entrega el contexto seleccionado.
        $totalAlumnosEvaluacion = null;
        $totalRubrosEvaluacion = null;
        $totalCalificacionesRegistradas = null;
        $totalCalificacionesPendientes = null;

        if ($contextoCompleto) {
            $totalAlumnosEvaluacion = $alumnos->count();
            $totalRubrosEvaluacion = $rubros->count();
            $totalCalificacionesRegistradas = 0;

            foreach ($alumnos as $alumno) {
                foreach ($rubros as $rubro) {
                    $calificacion = $calificacionesMap[$alumno->inscripcion_id][$rubro->id]->calificacion ?? null;
                    // Cero es una calificación registrada, no una calificación pendiente.
                    if ($calificacion !== null && $calificacion !== '') {
                        $totalCalificacionesRegistradas++;
                    }
                }
            }

            $totalCalificacionesPendientes = ($totalAlumnosEvaluacion * $totalRubrosEvaluacion)
                - $totalCalificacionesRegistradas;
        }
    @endphp

    <div class="gu-wrap lst-wrap">
        {{-- Mismos indicadores de colores que Gestión de alumnos, pero informativos (sin filtros adicionales). --}}
        <x-listado.resumen etiqueta="Resumen de evaluaciones del grupo y unidad seleccionados">
            <div class="gu-stat gu-blue">
                <span class="gu-stat-icon"><i class="bi bi-people-fill" aria-hidden="true"></i></span>
                <span class="gu-stat-info">
                    <span class="gu-stat-title">Alumnos del grupo</span>
                    <strong class="gu-stat-value">{{ $totalAlumnosEvaluacion ?? '—' }}</strong>
                </span>
            </div>
            <div class="gu-stat gu-orange">
                <span class="gu-stat-icon"><i class="bi bi-ui-checks-grid" aria-hidden="true"></i></span>
                <span class="gu-stat-info">
                    <span class="gu-stat-title">Rubros de la unidad</span>
                    <strong class="gu-stat-value">{{ $totalRubrosEvaluacion ?? '—' }}</strong>
                </span>
            </div>
            <div class="gu-stat gu-green">
                <span class="gu-stat-icon"><i class="bi bi-clipboard-check-fill" aria-hidden="true"></i></span>
                <span class="gu-stat-info">
                    <span class="gu-stat-title">Calificaciones registradas</span>
                    <strong class="gu-stat-value">{{ $totalCalificacionesRegistradas ?? '—' }}</strong>
                </span>
            </div>
            <div class="gu-stat gu-red">
                <span class="gu-stat-icon"><i class="bi bi-clock-history" aria-hidden="true"></i></span>
                <span class="gu-stat-info">
                    <span class="gu-stat-title">Calificaciones pendientes</span>
                    <strong class="gu-stat-value">{{ $totalCalificacionesPendientes ?? '—' }}</strong>
                </span>
            </div>
        </x-listado.resumen>

        {{-- Mismo panel de filtros y tipografía de Gestión de alumnos. --}}
        <x-listado.filtros
            :action="route($route_name)"
            :limpiar="route($route_name)"
            insignia="Consulta de evaluaciones"
            descripcion="Selecciona grupo, nivel y unidad para consultar las calificaciones del periodo activo.">

            <input type="hidden" name="periodo_id" value="{{ $periodoActivoId }}">

            <div class="col-12 col-md-4 col-lg-3">
                <label for="grupo_id" class="form-label small fw-semibold mb-1">Grupo</label>
                <select id="grupo_id" name="grupo_id" class="form-select" required>
                    <option value="">Selecciona un grupo</option>
                    @foreach($grupos as $grupo)
                        <option value="{{ $grupo->id }}" @selected((string) $grupoId === (string) $grupo->id)>
                            {{ $grupo->nombre }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="col-12 col-md-4 col-lg-3">
                <label for="nivel_id" class="form-label small fw-semibold mb-1">Nivel</label>
                <select id="nivel_id" name="nivel_id" class="form-select" required>
                    <option value="">Selecciona un nivel</option>
                    @foreach($niveles as $nivel)
                        <option value="{{ $nivel->id }}" @selected((string) $nivelId === (string) $nivel->id)>
                            {{ $nivel->nivel }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="col-12 col-md-4 col-lg-4">
                <label for="unidad_id" class="form-label small fw-semibold mb-1">Unidad</label>
                <select id="unidad_id" name="unidad_id" class="form-select" required>
                    <option value="">Selecciona una unidad</option>
                    @foreach($unidades as $unidad)
                        <option value="{{ $unidad->id }}" data-nivel-id="{{ $unidad->nivel_id }}"
                            @selected((string) $unidadId === (string) $unidad->id)>
                            {{ $unidad->text }}
                        </option>
                    @endforeach
                </select>
            </div>
        </x-listado.filtros>

        {{-- Sin los tres recuadros redundantes de Periodo, Grupo y Unidad. --}}
        @if($contextoCompleto)
            <x-listado.resultados
                :titulo="'Evaluaciones del grupo '.($grupoSeleccionado->nombre ?? 'seleccionado')"
                :total="$alumnos->count()"
                unidad="alumno"
                unidades="alumnos"
                :ayuda="'Unidad: '.($unidadSeleccionada->text ?? 'No seleccionada').' · Consulta de solo lectura.'">

                @if($alumnos->count() > 0)
                    {{-- Se conserva la tabla de calificaciones; Secretaría no puede editarlas. --}}
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead>
                            <tr>
                                <th style="width: 50px;">#</th>
                                <th>Alumno</th>
                                @foreach($rubros as $rubro)
                                    <th class="text-center" style="width: 130px;" title="Valor: {{ $rubro->valor }}%">{{ $rubro->nombre }}</th>
                                @endforeach
                            </tr>
                            </thead>

                            <tbody>
                            @foreach($alumnos as $index => $alumno)
                                <tr>
                                    <td class="fw-bold text-muted">{{ $index + 1 }}</td>
                                    <td>
                                        <span class="cell-title">{{ $alumno->alumno_nombre }}</span>
                                        <span class="cell-subtitle">Alumno del grupo seleccionado</span>
                                    </td>

                                    @foreach($rubros as $rubro)
                                        @php
                                            $calificacion = $calificacionesMap[$alumno->inscripcion_id][$rubro->id]->calificacion ?? null;
                                        @endphp
                                        <td class="text-center">
                                            <span class="fw-bold fs-6">{{ $calificacion !== null ? $calificacion : '—' }}</span>
                                        </td>
                                    @endforeach
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                @else
                    <x-listado.vacio
                        titulo="No hay alumnos inscritos"
                        texto="No se encontraron alumnos para el grupo y el periodo activo seleccionados." />
                @endif
            </x-listado.resultados>

            <p class="gu-note mt-3">
                <i class="bi bi-eye me-1" aria-hidden="true"></i>
                Esta pantalla es de solo lectura. Los catequistas registran y actualizan las evaluaciones desde su módulo.
            </p>
        @else
            <x-listado.vacio
                titulo="Selecciona grupo, nivel y unidad"
                texto="Utiliza los filtros para consultar las calificaciones del periodo activo." />
        @endif
    </div>
@endsection

@push('scripts')
    <script>
        (() => {
            const grupo = document.getElementById('grupo_id');
            const nivel = document.getElementById('nivel_id');
            const unidad = document.getElementById('unidad_id');
            if (!grupo || !nivel || !unidad) return;

            // Solo IDs: no se insertan nombres de alumnos en JavaScript.
            const correspondencias = @json($gruposNiveles);
            const nivelesPorGrupo = new Map();
            correspondencias.forEach(({grupo_id, nivel_id}) => {
                const clave = String(grupo_id);
                if (!nivelesPorGrupo.has(clave)) nivelesPorGrupo.set(clave, new Set());
                nivelesPorGrupo.get(clave).add(String(nivel_id));
            });

            const actualizarUnidades = (restablecer = false) => {
                if (restablecer) unidad.value = '';
                const nivelActual = nivel.value;
                unidad.disabled = !nivelActual;
                Array.from(unidad.options).forEach((opcion) => {
                    if (!opcion.value) return;
                    const permitida = !!nivelActual && opcion.dataset.nivelId === nivelActual;
                    opcion.hidden = !permitida;
                    opcion.disabled = !permitida;
                });
                if (unidad.selectedOptions[0]?.disabled) unidad.value = '';
            };

            const actualizarNiveles = (restablecer = false) => {
                if (restablecer) nivel.value = '';
                const disponibles = nivelesPorGrupo.get(grupo.value) || new Set();
                nivel.disabled = !grupo.value;
                Array.from(nivel.options).forEach((opcion) => {
                    if (!opcion.value) return;
                    const permitida = disponibles.has(opcion.value);
                    opcion.hidden = !permitida;
                    opcion.disabled = !permitida;
                });
                if (nivel.selectedOptions[0]?.disabled) nivel.value = '';
                actualizarUnidades(restablecer);
            };

            grupo.addEventListener('change', () => actualizarNiveles(true));
            nivel.addEventListener('change', () => actualizarUnidades(true));
            actualizarNiveles();
        })();
    </script>
@endpush
