@extends('layouts.app_parroquia')

@php
    $esSecretaria = auth()->check() && auth()->user()->role === 'secretaria';
    $rutaListado = ($route_prefix ?? 'secretaria.').'grupos.index';
@endphp

@section('title', 'Grupos - Secretaría')
@section('header_title', 'Grupos')
@section('header_subtitle', 'Registro, búsqueda y administración de los grupos de catequesis.')

@section('header_actions')
    @if($esSecretaria)
        <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#modalCrear">
            <i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Nuevo grupo
        </button>
    @endif
@endsection

@section('content')
    @php
        // Se mantienen los filtros del controlador actual, sin alterar la consulta paginada.
        $search = request()->query('search', '');
        $search = is_string($search) ? trim($search) : '';
        $perPageSolicitado = request()->query('per_page', 25);
        $perPage = in_array((int) (is_scalar($perPageSolicitado) ? $perPageSolicitado : 25), [10, 25, 50, 100], true)
            ? (int) $perPageSolicitado : 25;
        $periodoActivoId = session('periodo_activo_id');
        $resumen = [];
        $gruposConAsignacionEnPagina = [];
        $inscripcionesPorGrupo = [];

        // Estadísticas reales de grupos: no exponen datos personales ni añaden permisos.
        // Solo se consultan para Secretaría, que ya administra este catálogo.
        if ($esSecretaria) {
            $gruposBase = \Illuminate\Support\Facades\DB::table('grupos')
                ->whereNull('grupos.deleted_at');
            $totalGrupos = (clone $gruposBase)->count();

            $gruposConAsignacion = $periodoActivoId
                ? (clone $gruposBase)->whereExists(function ($query) use ($periodoActivoId) {
                    $query->selectRaw('1')
                        ->from('asigna_grupo')
                        ->whereColumn('asigna_grupo.grupo_id', 'grupos.id')
                        ->where('asigna_grupo.periodo_id', $periodoActivoId)
                        ->whereNull('asigna_grupo.deleted_at');
                })->count()
                : null;

            $gruposConInscritos = $periodoActivoId
                ? (clone $gruposBase)->whereExists(function ($query) use ($periodoActivoId) {
                    $query->selectRaw('1')
                        ->from('inscripciones')
                        ->whereColumn('inscripciones.grupo_id', 'grupos.id')
                        ->where('inscripciones.periodo_id', $periodoActivoId)
                        ->whereNull('inscripciones.deleted_at');
                })->count()
                : null;

            $resumen = [
                ['titulo' => 'Todos los grupos', 'valor' => $totalGrupos, 'icono' => 'bi-collection-fill', 'color' => 'gu-blue'],
                ['titulo' => 'Con asignación en el periodo', 'valor' => $gruposConAsignacion, 'icono' => 'bi-person-check-fill', 'color' => 'gu-green'],
                ['titulo' => 'Sin asignación en el periodo', 'valor' => $gruposConAsignacion === null ? null : max(0, $totalGrupos - $gruposConAsignacion), 'icono' => 'bi-person-dash-fill', 'color' => 'gu-orange'],
                ['titulo' => 'Con alumnos inscritos en el periodo', 'valor' => $gruposConInscritos, 'icono' => 'bi-people-fill', 'color' => 'gu-red'],
            ];

            // Información por grupo de la página actual, sin consultas por alumno.
            if ($periodoActivoId) {
                $idsEnPagina = $registros->getCollection()->pluck('id')->all();
                if ($idsEnPagina !== []) {
                    $gruposConAsignacionEnPagina = \Illuminate\Support\Facades\DB::table('asigna_grupo')
                        ->whereIn('grupo_id', $idsEnPagina)
                        ->where('periodo_id', $periodoActivoId)
                        ->whereNull('deleted_at')
                        ->distinct()
                        ->pluck('grupo_id')
                        ->map(fn ($id) => (int) $id)
                        ->all();

                    $inscripcionesPorGrupo = \Illuminate\Support\Facades\DB::table('inscripciones')
                        ->whereIn('grupo_id', $idsEnPagina)
                        ->where('periodo_id', $periodoActivoId)
                        ->whereNull('deleted_at')
                        ->select('grupo_id', \Illuminate\Support\Facades\DB::raw('COUNT(*) as total'))
                        ->groupBy('grupo_id')
                        ->pluck('total', 'grupo_id')
                        ->all();
                }
            }
        }
    @endphp

    <div class="gu-wrap lst-wrap">
        @if($esSecretaria)
            <x-listado.resumen etiqueta="Resumen de grupos">
                @foreach($resumen as $indicador)
                    <div class="gu-stat {{ $indicador['color'] }}">
                        <span class="gu-stat-icon">
                            <i class="bi {{ $indicador['icono'] }}" aria-hidden="true"></i>
                        </span>
                        <span class="gu-stat-info">
                            <span class="gu-stat-title">{{ $indicador['titulo'] }}</span>
                            <strong class="gu-stat-value">
                                {{ $indicador['valor'] === null ? '—' : number_format($indicador['valor']) }}
                            </strong>
                        </span>
                    </div>
                @endforeach
            </x-listado.resumen>
        @endif

        <x-listado.filtros
            :action="route($rutaListado)"
            :limpiar="route($rutaListado)"
            :insignia="$search !== '' ? 'Grupos filtrados' : 'Todos los grupos'"
            descripcion="Busca grupos por nombre y elige cuántos mostrar por página.">
            <div class="col-12 col-md-8 col-lg-8">
                <label for="buscar-grupo" class="form-label small fw-semibold mb-1">Buscar grupo</label>
                <input
                    id="buscar-grupo"
                    name="search"
                    type="search"
                    maxlength="100"
                    class="form-control"
                    placeholder="Nombre del grupo..."
                    value="{{ $search }}">
            </div>
            <x-listado.por-pagina :valor="$perPage" />
        </x-listado.filtros>

        <x-listado.resultados
            :titulo="$search !== '' ? 'Resultados de búsqueda' : 'Todos los grupos'"
            :total="$registros->total()"
            unidad="grupo"
            unidades="grupos"
            :ayuda="$esSecretaria ? 'Usa el botón del lápiz para editar un grupo.' : 'Consulta de solo lectura.'">
            @if($registros->isEmpty())
                @if($search !== '')
                    <x-listado.vacio
                        titulo="No encontramos grupos con ese nombre"
                        texto="Prueba con otro término o limpia los filtros." />
                @else
                    <x-listado.vacio
                        titulo="Aún no hay grupos registrados"
                        :texto="$esSecretaria ? 'Usa «Nuevo grupo» para registrar el primero.' : 'No hay grupos disponibles para consultar.'" />
                @endif
            @else
                <div class="gu-grid">
                    @foreach($registros as $registro)
                        @php
                            $asignadoEnPeriodo = $periodoActivoId
                                && in_array((int) $registro->id, $gruposConAsignacionEnPagina, true);
                        @endphp
                        <x-listado.tarjeta
                            :titulo="$registro->nombre"
                            subtitulo="Grupo de catequesis"
                            data-grupo="{{ $registro->id }}">
                            <x-slot:insignias>
                                <x-listado.insignia icono="bi-collection">
                                    Grupo registrado
                                </x-listado.insignia>
                                @if($esSecretaria && $periodoActivoId)
                                    @if($asignadoEnPeriodo)
                                        <x-listado.insignia tono="gu-approved" icono="bi-check-circle">
                                            Con asignación
                                        </x-listado.insignia>
                                    @else
                                        <x-listado.insignia tono="gu-pending" icono="bi-clock">
                                            Sin asignación
                                        </x-listado.insignia>
                                    @endif
                                @endif
                            </x-slot:insignias>

                            @if($esSecretaria && $periodoActivoId)
                                <x-slot:datos>
                                    <x-listado.dato icono="bi-people">
                                        Alumnos inscritos en el periodo:
                                        <strong>{{ number_format($inscripcionesPorGrupo[$registro->id] ?? 0) }}</strong>
                                    </x-listado.dato>
                                </x-slot:datos>
                            @endif

                            @if($esSecretaria)
                                <button
                                    type="button"
                                    class="gu-card-edit"
                                    data-bs-toggle="modal"
                                    data-bs-target="#modalEditar{{ $registro->id }}"
                                    aria-label="Editar grupo {{ $registro->nombre }}"
                                    title="Editar">
                                    <i class="bi bi-pencil-fill" aria-hidden="true"></i>
                                </button>
                                <div class="gu-card-actions">
                                    <form
                                        action="{{ route('secretaria.grupos.destroy', $registro->id) }}"
                                        method="POST"
                                        class="js-confirm-form"
                                        data-confirm-title="¿Eliminar el grupo?"
                                        data-confirm-text="Se intentará eliminar el grupo {{ $registro->nombre }}. Si tiene alumnos, asignaciones u otros datos relacionados, el sistema impedirá eliminarlo. Puedes corregir su nombre desde Editar."
                                        data-confirm-button="Eliminar"
                                        data-confirm-danger="1">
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
                Los indicadores muestran totales generales antes de aplicar la búsqueda.
                «Con asignación» indica que existe al menos una asignación registrada para el periodo activo;
                no garantiza que el grupo esté listo para evaluaciones.
                No se pueden eliminar grupos con datos asociados; puedes corregir su nombre desde Editar.
            </p>
        @endif
    </div>

    @if($esSecretaria)
        {{-- Se mantienen los campos, métodos HTTP y rutas originales. --}}
        <div class="modal fade" id="modalCrear" tabindex="-1" aria-labelledby="modalCrearLabel" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content border-0 shadow">
                    <div class="modal-header">
                        <h5 class="modal-title fw-bold" id="modalCrearLabel">Nuevo grupo</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                    </div>
                    <form action="{{ route('secretaria.grupos.store') }}" method="POST">
                        @csrf
                        <div class="modal-body">
                            <label class="form-label" for="crearGrupo">Grupo</label>
                            <input
                                type="text"
                                id="crearGrupo"
                                name="nombre"
                                value="{{ old('nombre') }}"
                                class="form-control"
                                placeholder="Ej. Grupo A"
                                required>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-secondary rounded-pill px-4" data-bs-dismiss="modal">
                                Cancelar
                            </button>
                            <button type="submit" class="btn btn-parroquia rounded-pill px-4">Guardar</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        @foreach($registros as $registro)
            <div class="modal fade" id="modalEditar{{ $registro->id }}" tabindex="-1"
                 aria-labelledby="modalEditarLabel{{ $registro->id }}" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered">
                    <div class="modal-content border-0 shadow">
                        <div class="modal-header">
                            <h5 class="modal-title fw-bold" id="modalEditarLabel{{ $registro->id }}">Editar grupo</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                        </div>
                        <form action="{{ route('secretaria.grupos.update', $registro->id) }}" method="POST">
                            @csrf
                            @method('PUT')
                            <div class="modal-body">
                                <label class="form-label" for="edit{{ $registro->id }}Grupo">Grupo</label>
                                <input
                                    type="text"
                                    id="edit{{ $registro->id }}Grupo"
                                    name="nombre"
                                    value="{{ old('nombre', $registro->nombre) }}"
                                    class="form-control"
                                    required>
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-secondary rounded-pill px-4" data-bs-dismiss="modal">
                                    Cancelar
                                </button>
                                <button type="submit" class="btn btn-parroquia rounded-pill px-4">Actualizar</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        @endforeach

        <x-listado.confirmaciones />
    @endif
@endsection
