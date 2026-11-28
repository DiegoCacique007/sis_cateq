@extends('layouts.app_parroquia')

@php
    $esSecretaria = auth()->check() && auth()->user()->role === 'secretaria';
    $rutaListado = 'secretaria.periodos.index';
@endphp

@section('title', 'Periodos - Secretaría')
@section('header_title', 'Periodos')
@section('header_subtitle', 'Registro, búsqueda y administración de los periodos de catequesis.')

@section('header_actions')
    @if($esSecretaria)
        <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#modalCrear">
            <i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Nuevo periodo
        </button>
    @endif
@endsection

@section('content')
    @php
        // Respeta los mismos parámetros de búsqueda y paginación que la vista original.
        $search = request()->query('search', '');
        $search = is_string($search) ? trim($search) : '';
        $solicitado = request()->query('per_page', 25);
        $perPage = (is_scalar($solicitado) && in_array((int) $solicitado, [10, 25, 50, 100], true))
            ? (int) $solicitado : 25;
        $periodoActivoId = session('periodo_activo_id');
        $indicadores = [];

        // Conteos reales de todos los periodos registrados, antes de aplicar el filtro de búsqueda.
        // No se modifica el controlador ni se utilizan cifras ficticias.
        if ($esSecretaria) {
            $periodosBase = \Illuminate\Support\Facades\DB::table('periodos')->whereNull('periodos.deleted_at');
            $totalPeriodos = (clone $periodosBase)->count();
            $totalActivos = (clone $periodosBase)->where('periodos.estado', 1)->count();
            $totalInactivos = (clone $periodosBase)->where(function ($q) {
                $q->where('periodos.estado', 0)->orWhereNull('periodos.estado');
            })->count();
            $conInscripciones = (clone $periodosBase)->whereExists(function ($q) {
                $q->selectRaw('1')
                    ->from('inscripciones')
                    ->whereColumn('inscripciones.periodo_id', 'periodos.id')
                    ->whereNull('inscripciones.deleted_at');
            })->count();

            $indicadores = [
                ['titulo' => 'Todos los periodos', 'valor' => $totalPeriodos, 'icono' => 'bi-calendar-range-fill', 'color' => 'gu-blue'],
                ['titulo' => 'Periodos activos', 'valor' => $totalActivos, 'icono' => 'bi-check-circle-fill', 'color' => 'gu-green'],
                ['titulo' => 'Periodos inactivos', 'valor' => $totalInactivos, 'icono' => 'bi-clock-history', 'color' => 'gu-orange'],
                ['titulo' => 'Con inscripciones', 'valor' => $conInscripciones, 'icono' => 'bi-people-fill', 'color' => 'gu-red'],
            ];
        }
    @endphp

    <div class="gu-wrap lst-wrap">
        @if($esSecretaria)
            <x-listado.resumen etiqueta="Resumen de periodos">
                @foreach($indicadores as $indicador)
                    <div class="gu-stat {{ $indicador['color'] }}">
                        <span class="gu-stat-icon"><i class="bi {{ $indicador['icono'] }}" aria-hidden="true"></i></span>
                        <span class="gu-stat-info">
                            <span class="gu-stat-title">{{ $indicador['titulo'] }}</span>
                            <strong class="gu-stat-value">{{ number_format($indicador['valor']) }}</strong>
                        </span>
                    </div>
                @endforeach
            </x-listado.resumen>
        @endif

        <x-listado.filtros
            :action="route($rutaListado)"
            :limpiar="route($rutaListado)"
            :insignia="$search !== '' ? 'Periodos filtrados' : 'Todos los periodos'"
            descripcion="Busca por fecha o estado y elige cuántos periodos mostrar por página.">
            <div class="col-12 col-md-8 col-lg-8">
                <label for="buscar-periodo" class="form-label small fw-semibold mb-1">Buscar periodo</label>
                <input id="buscar-periodo" name="search" type="search" maxlength="100"
                       class="form-control" value="{{ $search }}"
                       placeholder="Buscar por fecha o estado...">
            </div>
            <x-listado.por-pagina :valor="$perPage" />
        </x-listado.filtros>

        <x-listado.resultados
            :titulo="$search !== '' ? 'Resultados de búsqueda' : 'Todos los periodos'"
            :total="$registros->total()"
            unidad="periodo"
            unidades="periodos"
            :ayuda="$esSecretaria ? 'Usa el botón del lápiz para editar las fechas o el estado del periodo.' : 'Consulta de solo lectura.'">
            @if($registros->isEmpty())
                @if($search !== '')
                    <x-listado.vacio titulo="No encontramos periodos con esos filtros"
                                     texto="Prueba con otro término o limpia la búsqueda." />
                @else
                    <x-listado.vacio titulo="Aún no hay periodos registrados"
                                     :texto="$esSecretaria ? 'Usa «Nuevo periodo» para registrar el primero.' : 'No hay periodos disponibles para consultar.'" />
                @endif
            @else
                <div class="gu-grid">
                    @foreach($registros as $registro)
                        @php
                            $fechaInicioTexto = $registro->fecha_inicio
                                ? \Carbon\Carbon::parse($registro->fecha_inicio)->format('d/m/Y') : 'N/D';
                            $fechaFinTexto = $registro->fecha_fin
                                ? \Carbon\Carbon::parse($registro->fecha_fin)->format('d/m/Y') : 'N/D';
                            $esActivo = (int) $registro->estado === 1;
                            $tituloPeriodo = "Periodo {$fechaInicioTexto} - {$fechaFinTexto}";
                        @endphp
                        <x-listado.tarjeta :titulo="$tituloPeriodo"
                                           subtitulo="Periodo de catequesis registrado"
                                           data-periodo="{{ $registro->id }}">
                            <x-slot:insignias>
                                @if($esActivo)
                                    <x-listado.insignia tono="gu-approved" icono="bi-check-circle">Activo</x-listado.insignia>
                                @else
                                    <x-listado.insignia tono="gu-neutral" icono="bi-x-circle">Inactivo</x-listado.insignia>
                                @endif
                                @if((string) $periodoActivoId === (string) $registro->id)
                                    <x-listado.insignia icono="bi-calendar-check">Periodo seleccionado</x-listado.insignia>
                                @endif
                            </x-slot:insignias>
                            <x-slot:datos>
                                <x-listado.dato icono="bi-calendar-event">Inicio: <strong>{{ $fechaInicioTexto }}</strong></x-listado.dato>
                                <x-listado.dato icono="bi-calendar-check">Fin: <strong>{{ $fechaFinTexto }}</strong></x-listado.dato>
                            </x-slot:datos>

                            @if($esSecretaria)
                                <button type="button" class="gu-card-edit"
                                        data-bs-toggle="modal" data-bs-target="#modalEditar{{ $registro->id }}"
                                        aria-label="Editar {{ $tituloPeriodo }}" title="Editar">
                                    <i class="bi bi-pencil-fill" aria-hidden="true"></i>
                                </button>
                                <div class="gu-card-actions">
                                    <form action="{{ route('secretaria.periodos.destroy', $registro->id) }}"
                                          method="POST" class="js-confirm-form"
                                          data-confirm-title="¿Eliminar el periodo?"
                                          data-confirm-text="Se intentará eliminar {{ $tituloPeriodo }}. Si tiene inscripciones, grupos asignados, evaluaciones u otros datos asociados, el sistema impedirá eliminarlo. Puedes corregir el periodo desde Editar."
                                          data-confirm-button="Eliminar" data-confirm-danger="1">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-sm btn-outline-danger">
                                            <i class="bi bi-trash me-1" aria-hidden="true"></i>Eliminar
                                        </button>
                                    </form>
                                </div>
                            @endif
                        </x-listado.tarjeta>
                    @endforeach
                </div>
            @endif
        </x-listado.resultados>

        <div class="gu-pagination">{{ $registros->withQueryString()->links() }}</div>

        @if($esSecretaria)
            <p class="gu-note mt-3">
                <i class="bi bi-info-circle me-1" aria-hidden="true"></i>
                Los indicadores muestran los totales generales de periodos antes de aplicar los filtros.
                «Con inscripciones» indica periodos que tienen al menos una inscripción registrada.
                El estado «Activo» se obtiene del registro; «Periodo seleccionado» indica el periodo actual de la sesión.
                Los periodos con datos relacionados no se pueden eliminar.
            </p>
        @endif
    </div>

    @if($esSecretaria)
        <div class="modal fade" id="modalCrear" tabindex="-1">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content border-0 shadow">
                    <div class="modal-header">
                        <h5 class="modal-title fw-bold">Nuevo periodo</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                    </div>

                    <form action="{{ route('secretaria.periodos.store') }}" method="POST">
                        @csrf

                        <div class="modal-body row g-3">
                            <div class="col-md-6">
                                <label class="form-label">Fecha de inicio</label>
                                <input
                                    type="date"
                                    name="fecha_inicio"
                                    value="{{ old('fecha_inicio') }}"
                                    class="form-control"
                                    required
                                >
                            </div>

                            <div class="col-md-6">
                                <label class="form-label">Fecha de fin</label>
                                <input
                                    type="date"
                                    name="fecha_fin"
                                    value="{{ old('fecha_fin') }}"
                                    class="form-control"
                                    required
                                >
                            </div>

                            <div class="col-md-12">
                                <label class="form-label">Estado</label>
                                <select name="estado" class="form-select" required>
                                    <option value="1" {{ (string) old('estado', '1') === '1' ? 'selected' : '' }}>
                                        Activo
                                    </option>
                                    <option value="0" {{ (string) old('estado', '1') === '0' ? 'selected' : '' }}>
                                        Inactivo
                                    </option>
                                </select>
                            </div>
                        </div>

                        <div class="modal-footer">
                            <button type="button" class="btn btn-secondary rounded-pill px-4" data-bs-dismiss="modal">
                                Cancelar
                            </button>

                            <button class="btn btn-parroquia rounded-pill px-4">
                                Guardar
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        @foreach($registros as $registro)
            <div class="modal fade" id="modalEditar{{ $registro->id }}" tabindex="-1">
                <div class="modal-dialog modal-dialog-centered">
                    <div class="modal-content border-0 shadow">
                        <div class="modal-header">
                            <h5 class="modal-title fw-bold">Editar periodo</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                        </div>

                        <form action="{{ route('secretaria.periodos.update', $registro->id) }}" method="POST">
                            @csrf
                            @method('PUT')

                            <div class="modal-body row g-3">
                                <div class="col-md-6">
                                    <label class="form-label">Fecha de inicio</label>
                                    <input
                                        type="date"
                                        name="fecha_inicio"
                                        value="{{ old('fecha_inicio', $registro->fecha_inicio ? \Carbon\Carbon::parse($registro->fecha_inicio)->format('Y-m-d') : '') }}"
                                        class="form-control"
                                        required
                                    >
                                </div>

                                <div class="col-md-6">
                                    <label class="form-label">Fecha de fin</label>
                                    <input
                                        type="date"
                                        name="fecha_fin"
                                        value="{{ old('fecha_fin', $registro->fecha_fin ? \Carbon\Carbon::parse($registro->fecha_fin)->format('Y-m-d') : '') }}"
                                        class="form-control"
                                        required
                                    >
                                </div>

                                <div class="col-md-12">
                                    <label class="form-label">Estado</label>
                                    <select name="estado" class="form-select" required>
                                        <option value="1" {{ (string) old('estado', $registro->estado) === '1' ? 'selected' : '' }}>
                                            Activo
                                        </option>
                                        <option value="0" {{ (string) old('estado', $registro->estado) === '0' ? 'selected' : '' }}>
                                            Inactivo
                                        </option>
                                    </select>
                                </div>
                            </div>

                            <div class="modal-footer">
                                <button type="button" class="btn btn-secondary rounded-pill px-4" data-bs-dismiss="modal">
                                    Cancelar
                                </button>

                                <button class="btn btn-parroquia rounded-pill px-4">
                                    Actualizar
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        @endforeach

        <x-listado.confirmaciones />
    @endif
@endsection
