@extends('layouts.app_parroquia')

@section('title', 'Captura de Calificaciones - Catequista')
@section('header_title', 'Captura de Calificaciones')
@section('header_subtitle', 'Consulta tus grupos, registra calificaciones por rubros y revisa el resumen académico.')

@section('content')
    @php
        // Los datos y permisos los sigue controlando el módulo de Catequista.
        $rutaEvaluaciones = route('catequista.evaluaciones.index');
        $hayUnidad = (bool) $unidadSeleccionada;
        $alumnosVisibles = $hayUnidad ? $alumnos->count() : null;
        $limpiarFiltros = route('catequista.evaluaciones.index', $asignacion ? ['asignacion_id' => $asignacion->asignacion_id] : []);
    @endphp

    <style>
        /* Los componentes x-listado.* conservan el diseño común del sistema. */
        #ecEvaluaciones .gu-stat .gu-stat-info { min-width: 0; flex: 1 1 auto; }
        #ecEvaluaciones .gu-stat .gu-stat-title { font-size: .82rem; line-height: 1.3; font-weight: 600; }
        #ecEvaluaciones .gu-stat .gu-stat-value {
            display: block; font-size: 1.08rem; line-height: 1.35; font-weight: 700;
            letter-spacing: 0; overflow-wrap: anywhere;
        }
        /* Elementos específicos del cálculo y captura de evaluaciones. */
        #ecEvaluaciones .ec-table-wrap { overflow-x: auto; max-width: 100%; }
        #ecEvaluaciones .ec-table { width: 100%; margin: 0; font-size: .82rem; vertical-align: middle; }
        #ecEvaluaciones .ec-table thead th { background: #eef7ff; color: #265784; font-size: .76rem; font-weight: 800; border-bottom: 1px solid #dcecf9; padding: 15px 14px; vertical-align: middle; }
        #ecEvaluaciones .ec-table tbody td { padding: 14px; border-bottom: 1px solid #eef2f7; color: #475569; }
        #ecEvaluaciones .ec-table tbody tr:last-child td { border-bottom: 0; }
        #ecEvaluaciones .ec-table tbody tr:hover td { background: #f9fcff; }
        #ecEvaluaciones .ec-person { display: flex; align-items: center; gap: 10px; min-width: 200px; }
        #ecEvaluaciones .ec-avatar { width: 36px; height: 36px; flex: 0 0 36px; border-radius: 11px; background: #e8f3ff; color: #308bd4; display: grid; place-items: center; font-size: 1rem; }
        #ecEvaluaciones .ec-person-name { font-weight: 700; color: #1f427c; line-height: 1.35; overflow-wrap: anywhere; }
        #ecEvaluaciones .ec-person-sub { display: block; font-size: .69rem; color: #94a3b8; margin-top: 2px; }
        #ecEvaluaciones .ec-table-note { display: block; font-size: .7rem; font-weight: 500; color: #8190a3; margin-top: 3px; }
        #ecEvaluaciones .ec-score-badge { display: inline-flex; align-items: center; gap: 6px; white-space: nowrap; background: #e9f5ff; color: #236db0; border: 1px solid #cee7fb; border-radius: 9px; font-weight: 800; padding: 7px 11px; font-variant-numeric: tabular-nums; }
        #ecEvaluaciones .ec-muted { color: #94a3b8; }
        #ecEvaluaciones .ec-status { display: inline-flex; align-items: center; justify-content: center; border-radius: 30px; padding: 6px 10px; font-size: .72rem; font-weight: 750; white-space: nowrap; }
        #ecEvaluaciones .ec-status-pending { background: #fff8e8; color: #ad7514; border: 1px solid #f7e3ad; }
        #ecEvaluaciones .ec-status-ok { background: #e9f9f0; color: #18784e; border: 1px solid #bcebd2; }
        #ecEvaluaciones .ec-status-bad { background: #fff1f2; color: #b93749; border: 1px solid #f8d1d7; }
        #ecEvaluaciones .ec-input-pair { display: flex; justify-content: center; align-items: center; gap: 6px; white-space: nowrap; }
        #ecEvaluaciones .ec-grade-input { width: 67px; min-height: 37px; padding: 6px 5px; border-radius: 9px; border: 1px solid #d7e4f1; background: #fff; color: #334155; text-align: center; font-weight: 750; font-size: .83rem; }
        #ecEvaluaciones .ec-grade-input:focus { outline: none; border-color: #3499e7; box-shadow: 0 0 0 3px rgba(52,153,231,.12); }
        #ecEvaluaciones .ec-rubro-result { display: block; text-align: center; margin-top: 6px; color: #64748b; font-size: .69rem; }
        #ecEvaluaciones .ec-rubro-result strong { color: #237ec4; }
        #ecEvaluaciones .ec-save-bar { padding: 16px 4px 4px; display: flex; align-items: center; justify-content: space-between; gap: 16px; flex-wrap: wrap; }
        #ecEvaluaciones .ec-save-note { font-size: .8rem; line-height: 1.6; color: #64748b; max-width: 700px; margin: 0; }
        #ecEvaluaciones .ec-save-button { min-height: 42px; border-radius: 10px; font-weight: 700; }
        #ecEvaluaciones .ec-validation { font-size: .82rem; }
        #ecEvaluaciones .ec-count-note { font-size: .8rem; color: #62748d; margin-bottom: 12px; }
        @media(max-width:650px) {
            #ecEvaluaciones .ec-table thead th, #ecEvaluaciones .ec-table tbody td { padding: 12px; }
            #ecEvaluaciones .ec-save-button { width: 100%; }
        }
    </style>

    <div class="gu-wrap lst-wrap" id="ecEvaluaciones">
        @if($asignacion)
            <x-listado.resumen etiqueta="Resumen de mi grupo">
                <div class="gu-stat gu-blue">
                    <span class="gu-stat-icon"><i class="bi bi-geo-alt-fill" aria-hidden="true"></i></span>
                    <span class="gu-stat-info"><span class="gu-stat-title">Comunidad catequética</span><strong class="gu-stat-value">{{ $asignacion->comunidad }}</strong></span>
                </div>
                <div class="gu-stat gu-orange">
                    <span class="gu-stat-icon"><i class="bi bi-collection-fill" aria-hidden="true"></i></span>
                    <span class="gu-stat-info"><span class="gu-stat-title">Grupo asignado</span><strong class="gu-stat-value">{{ $asignacion->grupo }}</strong></span>
                </div>
                <div class="gu-stat gu-green">
                    <span class="gu-stat-icon"><i class="bi bi-layers-fill" aria-hidden="true"></i></span>
                    <span class="gu-stat-info"><span class="gu-stat-title">Nivel de catequesis</span><strong class="gu-stat-value">{{ $asignacion->nivel }}</strong></span>
                </div>
                <div class="gu-stat gu-red">
                    <span class="gu-stat-icon"><i class="bi bi-people-fill" aria-hidden="true"></i></span>
                    <span class="gu-stat-info"><span class="gu-stat-title">Alumnos de la unidad</span><strong class="gu-stat-value">{{ $alumnosVisibles !== null ? number_format($alumnosVisibles) : '—' }}</strong></span>
                </div>
            </x-listado.resumen>

            <x-listado.filtros
                :action="$rutaEvaluaciones"
                :limpiar="$limpiarFiltros"
                insignia="Consulta académica"
                descripcion="Elige tu grupo y la unidad que deseas evaluar. El periodo se selecciona en la barra superior.">
                @if($asignaciones->count() > 1)
                    <div class="col-12 col-md-6 col-lg-5">
                        <label for="ecAsignacion" class="form-label small fw-semibold mb-1">Grupo asignado</label>
                        <select id="ecAsignacion" name="asignacion_id" class="form-select">
                            @foreach($asignaciones as $asig)
                                <option value="{{ $asig->asignacion_id }}" @selected((int) $asignacionId === (int) $asig->asignacion_id)>{{ $asig->texto_asignacion }}</option>
                            @endforeach
                        </select>
                    </div>
                @else
                    <input type="hidden" name="asignacion_id" value="{{ $asignacionId }}">
                @endif
                <div class="col-12 col-md-6 {{ $asignaciones->count() > 1 ? 'col-lg-5' : 'col-lg-8' }}">
                    <label for="ecUnidad" class="form-label small fw-semibold mb-1">Unidad a evaluar</label>
                    <select id="ecUnidad" name="unidad_id" class="form-select" required>
                        <option value="">Selecciona una unidad</option>
                        @foreach($unidades as $unidad)
                            <option value="{{ $unidad->id }}" @selected((string) $unidadId === (string) $unidad->id)>{{ $unidad->text }}</option>
                        @endforeach
                        <option value="final" @selected($unidadId === 'final')>Resumen Final de Nivel</option>
                    </select>
                </div>
            </x-listado.filtros>

            @if($unidadSeleccionada)
                @if($unidadId === 'final')
                    <x-listado.resultados
                        :titulo="$unidadSeleccionada->text"
                        :total="$alumnos->count()"
                        unidad="alumno" unidades="alumnos"
                        ayuda="Promedios por unidad, promedio general y dictamen. Aprobado desde 6.0.">
                        @if($alumnos->count() > 0)
                            <div class="ec-table-wrap">
                                <table class="table table-hover align-middle ec-table">
                                    <thead>
                                    <tr>
                                        <th style="min-width:240px">Alumno</th>
                                        @foreach($unidades as $unidad)
                                            <th class="text-center" style="min-width:115px">{{ $unidad->nombre }}</th>
                                        @endforeach
                                        <th class="text-center" style="min-width:150px">Promedio final</th>
                                        <th class="text-center" style="min-width:125px">Dictamen</th>
                                    </tr>
                                    </thead>
                                    <tbody>
                                    @foreach($alumnos as $alumno)
                                        <tr>
                                            <td>
                                                <div class="ec-person">
                                                    <span class="ec-avatar"><i class="bi bi-person-fill" aria-hidden="true"></i></span>
                                                    <div><span class="ec-person-name">{{ $alumno->alumno_nombre }}</span><span class="ec-person-sub">Alumno del grupo</span></div>
                                                </div>
                                            </td>
                                            @foreach($unidades as $unidad)
                                                <td class="text-center">
                                                    @if(($alumno->promedios_unidad[$unidad->id] ?? null) !== null)
                                                        <span class="fw-bold {{ $alumno->promedios_unidad[$unidad->id] >= 6 ? 'text-success' : 'text-danger' }}">{{ number_format($alumno->promedios_unidad[$unidad->id], 2) }}</span>
                                                    @else
                                                        <span class="ec-muted">—</span>
                                                    @endif
                                                </td>
                                            @endforeach
                                            <td class="text-center">
                                                @if($alumno->promedio_final !== null)
                                                    <span class="ec-score-badge"><i class="bi bi-calculator" aria-hidden="true"></i>{{ number_format($alumno->promedio_final, 2) }}</span>
                                                @else
                                                    <span class="ec-muted">N/A</span>
                                                @endif
                                            </td>
                                            <td class="text-center">
                                                @if($alumno->promedio_final === null)
                                                    <span class="ec-status ec-status-pending">Pendiente</span>
                                                @elseif($alumno->promedio_final >= 6)
                                                    <span class="ec-status ec-status-ok">Aprobado</span>
                                                @else
                                                    <span class="ec-status ec-status-bad">Reprobado</span>
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @else
                            <x-listado.vacio titulo="No hay alumnos inscritos" texto="No se encontraron alumnos para tu grupo asignado." />
                        @endif
                    </x-listado.resultados>
                @elseif($rubros->count() === 0)
                    <x-listado.resultados
                        :titulo="$unidadSeleccionada->text"
                        :total="0" unidad="rubro" unidades="rubros"
                        ayuda="Secretaría administra el catálogo de rubros.">
                        <x-listado.vacio titulo="No hay rubros registrados" texto="Secretaría debe registrar rubros antes de capturar calificaciones." />
                    </x-listado.resultados>
                @else
                    <x-listado.resultados
                        :titulo="$unidadSeleccionada->text"
                        :total="$alumnos->count()"
                        unidad="alumno" unidades="alumnos"
                        ayuda="Ingresa puntos obtenidos y total posible por rubro; el sistema calcula el resultado mediante regla de tres.">
                        @if($errors->any())
                            <div class="alert alert-danger ec-validation" role="alert">
                                <strong><i class="bi bi-exclamation-circle me-1" aria-hidden="true"></i>No se pudieron guardar las calificaciones:</strong>
                                <ul class="mt-2 mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
                            </div>
                        @endif
                        @if($alumnos->count() > 0)
                            <p class="ec-count-note"><i class="bi bi-ui-checks-grid me-1" aria-hidden="true"></i>Valor total de los rubros: <strong>{{ number_format($totalRubros, 1) }} / 10.0</strong></p>
                            <form method="POST" action="{{ route('catequista.evaluaciones.guardar') }}" class="js-confirm-save-form" data-message="Se guardarán las calificaciones capturadas para este grupo.">
                                @csrf
                                <input type="hidden" name="asignacion_id" value="{{ $asignacionId }}">
                                <input type="hidden" name="unidad_id" value="{{ $unidadSeleccionada->id }}">
                                <div class="ec-table-wrap">
                                    <table class="table table-hover align-middle ec-table">
                                        <thead>
                                        <tr>
                                            <th style="min-width:235px">Alumno</th>
                                            @foreach($rubros as $rubro)
                                                <th class="text-center" style="min-width:185px">{{ $rubro->nombre }}<span class="ec-table-note">Valor máx.: {{ number_format($rubro->valor, 1) }}</span></th>
                                            @endforeach
                                            <th class="text-center" style="min-width:145px">Resultado</th>
                                            <th class="text-center" style="min-width:125px">Dictamen</th>
                                        </tr>
                                        </thead>
                                        <tbody>
                                        @foreach($alumnos as $alumno)
                                            <tr class="js-alumno-row" data-total-rubros="{{ $totalRubros > 0 ? $totalRubros : 10 }}">
                                                <td>
                                                    <div class="ec-person"><span class="ec-avatar"><i class="bi bi-person-fill" aria-hidden="true"></i></span><div><span class="ec-person-name">{{ $alumno->alumno_nombre }}</span><span class="ec-person-sub">Captura de evaluación</span></div></div>
                                                </td>
                                                @foreach($rubros as $rubro)
                                                    @php
                                                        $dataRubro = $alumno->calificaciones[$rubro->id] ?? null;
                                                        $calificacion = $dataRubro['calificacion'] ?? null;
                                                    @endphp
                                                    <td class="text-center">
                                                        <input type="hidden" name="calificaciones[{{ $alumno->inscripcion_id }}][{{ $rubro->id }}]" class="js-hidden-calificacion" value="{{ $calificacion }}" data-valor="{{ $rubro->valor }}">
                                                        <div class="ec-input-pair">
                                                            <input type="number" class="ec-grade-input js-obtenido" step="any" placeholder="0" aria-label="Obtenido en {{ $rubro->nombre }} para {{ $alumno->alumno_nombre }}" data-rubro-valor="{{ $rubro->valor }}" data-inscripcion="{{ $alumno->inscripcion_id }}" data-rubro="{{ $rubro->id }}">
                                                            <span class="text-muted fw-bold">/</span>
                                                            <input type="number" class="ec-grade-input js-total-posible" step="any" placeholder="0" aria-label="Total posible de {{ $rubro->nombre }} para {{ $alumno->alumno_nombre }}" data-rubro-valor="{{ $rubro->valor }}" data-inscripcion="{{ $alumno->inscripcion_id }}" data-rubro="{{ $rubro->id }}">
                                                        </div>
                                                        <span class="ec-rubro-result">= <strong class="js-resultado-rubro" id="res-{{ $alumno->inscripcion_id }}-{{ $rubro->id }}">{{ $calificacion !== null ? number_format($calificacion, 2) : '—' }}</strong> / {{ number_format($rubro->valor, 1) }}</span>
                                                    </td>
                                                @endforeach
                                                <td class="text-center">
                                                    <span class="ec-score-badge"><i class="bi bi-calculator" aria-hidden="true"></i><span class="js-promedio">{{ $alumno->promedio !== null ? number_format($alumno->promedio, 2) : '0.00' }}</span></span>
                                                    <span class="ec-table-note mt-1">Puntos: <span class="js-puntos">{{ number_format($alumno->puntos, 2) }}</span></span>
                                                </td>
                                                <td class="text-center"><span class="badge rounded-pill px-3 py-2 js-estado-row">Pendiente</span></td>
                                            </tr>
                                        @endforeach
                                        </tbody>
                                    </table>
                                </div>
                                <div class="ec-save-bar">
                                    <p class="ec-save-note"><i class="bi bi-info-circle me-1" aria-hidden="true"></i>Indica cuántos puntos obtuvo cada alumno y de cuántos posibles; por ejemplo, 4 de 5 asistencias. El resultado se calcula automáticamente.</p>
                                    <button type="submit" class="btn btn-primary ec-save-button"><i class="bi bi-floppy2 me-1" aria-hidden="true"></i>Guardar calificaciones</button>
                                </div>
                            </form>
                        @else
                            <x-listado.vacio titulo="No hay alumnos inscritos" texto="No se encontraron alumnos para tu grupo asignado." />
                        @endif
                    </x-listado.resultados>
                @endif
            @else
                <x-listado.resultados titulo="Captura de calificaciones" :total="0" unidad="alumno" unidades="alumnos" ayuda="Selecciona una unidad para comenzar.">
                    <x-listado.vacio titulo="Selecciona una unidad" texto="Elige una unidad en los filtros para consultar o registrar evaluaciones." />
                </x-listado.resultados>
            @endif
        @else
            <x-listado.resultados titulo="Mi grupo de catequesis" :total="0" unidad="alumno" unidades="alumnos" ayuda="Las asignaciones dependen del periodo activo.">
                <x-listado.vacio titulo="Sin grupo asignado" texto="Todavía no tienes un grupo disponible para este periodo. Consulta con Secretaría si esperabas tener una asignación." />
            </x-listado.resultados>
        @endif
    </div>
@endsection

@push('scripts')
    <script>
        function actualizarEstado(row, capturados, total, promedio) {
            const estado = row.querySelector('.js-estado-row');
            if (!estado) return;

            estado.className = 'badge rounded-pill px-3 py-2 js-estado-row';

            if (capturados === 0) {
                estado.classList.add('bg-warning', 'bg-opacity-10', 'text-warning', 'border', 'border-warning', 'border-opacity-25');
                estado.textContent = 'Pendiente';
            } else if (capturados < total) {
                estado.classList.add('bg-info', 'bg-opacity-10', 'text-info', 'border', 'border-info', 'border-opacity-25');
                estado.textContent = 'Parcial';
            } else if (promedio < 6) {
                estado.classList.add('bg-danger', 'bg-opacity-10', 'text-danger', 'border', 'border-danger', 'border-opacity-25');
                estado.textContent = 'Reprobado';
            } else {
                estado.classList.add('bg-success', 'bg-opacity-10', 'text-success', 'border', 'border-success', 'border-opacity-25');
                estado.textContent = 'Aprobado';
            }
        }

        /**
         * Calcula el valor de un rubro usando regla de 3:
         * (obtenido / total) * valorMaxRubro
         */
        function calcularRubro(obtenidoInput, totalInput) {
            const valorRubro = parseFloat(obtenidoInput.dataset.rubroValor || '0');
            const inscripcionId = obtenidoInput.dataset.inscripcion;
            const rubroId = obtenidoInput.dataset.rubro;

            const obtenido = parseFloat(obtenidoInput.value);
            const total = parseFloat(totalInput.value);

            const hiddenInput = obtenidoInput.closest('td').querySelector('.js-hidden-calificacion');
            const resultadoSpan = document.getElementById('res-' + inscripcionId + '-' + rubroId);

            if (!isNaN(obtenido) && !isNaN(total) && total > 0) {
                // Regla de 3: (obtenido / total) * valorMaxRubro
                let resultado = (obtenido / total) * valorRubro;
                resultado = Math.round(resultado * 100) / 100;

                if (hiddenInput) hiddenInput.value = resultado;
                if (resultadoSpan) resultadoSpan.textContent = resultado.toFixed(2);
            } else if (obtenidoInput.value === '' && totalInput.value === '') {
                if (hiddenInput) hiddenInput.value = '';
                if (resultadoSpan) resultadoSpan.textContent = '—';
            } else {
                if (hiddenInput) hiddenInput.value = '';
                if (resultadoSpan) resultadoSpan.textContent = '—';
            }
        }

        function recalcularFila(row) {
            const totalRubros = parseFloat(row.dataset.totalRubros || '10');
            const hiddenInputs = row.querySelectorAll('.js-hidden-calificacion');

            let sumaAportes = 0;
            let capturados = 0;

            hiddenInputs.forEach(function (hidden) {
                const val = parseFloat(hidden.value);
                if (!isNaN(val) && hidden.value !== '') {
                    sumaAportes += val;
                    capturados++;
                }
            });

            const promedio = totalRubros > 0 ? (sumaAportes / totalRubros) * 10 : 0;

            const promedioTarget = row.querySelector('.js-promedio');
            const puntosTarget = row.querySelector('.js-puntos');

            if (promedioTarget) promedioTarget.textContent = promedio.toFixed(2);
            if (puntosTarget) puntosTarget.textContent = sumaAportes.toFixed(2);

            actualizarEstado(row, capturados, hiddenInputs.length, promedio);
        }

        document.addEventListener('DOMContentLoaded', function () {
            // Recalcular filas al cargar (para datos existentes)
            document.querySelectorAll('.js-alumno-row').forEach(function (row) {
                recalcularFila(row);
            });

            // Evento en inputs de "obtenido" y "total"
            document.querySelectorAll('.js-obtenido, .js-total-posible').forEach(function (input) {
                input.addEventListener('input', function () {
                    const td = input.closest('td');
                    const obtenidoInput = td.querySelector('.js-obtenido');
                    const totalInput = td.querySelector('.js-total-posible');

                    calcularRubro(obtenidoInput, totalInput);

                    const row = input.closest('.js-alumno-row');
                    if (row) recalcularFila(row);
                });
            });
        });
    </script>
@endpush
