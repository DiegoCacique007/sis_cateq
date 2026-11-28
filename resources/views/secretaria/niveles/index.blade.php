@extends('layouts.app_parroquia')

@php
    $esSecretaria = auth()->check() && auth()->user()->role === 'secretaria';
    $rutaListado = ($route_prefix ?? 'secretaria.').'niveles.index';
@endphp

@section('title', 'Niveles - Secretaría')
@section('header_title', 'Niveles')
@section('header_subtitle', 'Registro, búsqueda y administración de los niveles de catequesis.')

@section('header_actions')
    @if($esSecretaria)
        <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#modalCrear">
            <i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Nuevo nivel
        </button>
    @endif
@endsection

@section('content')
    @php
        // El listado y sus filtros siguen siendo los que entrega el controlador actual.
        $search = request()->query('search', '');
        $search = is_string($search) ? trim($search) : '';
        $perPageSolicitado = request()->query('per_page', 25);
        $perPage = in_array((int) $perPageSolicitado, [10, 25, 50, 100], true)
            ? (int) $perPageSolicitado : 25;
        $periodoActivoId = session('periodo_activo_id');

        // Los indicadores son informativos, no aplican filtros y no se basan
        // solo en los registros de la página actual. Se evitan datos personales.
        $resumen = [];
        if ($esSecretaria) {
            $totalNiveles = \Illuminate\Support\Facades\DB::table('niveles')
                ->whereNull('deleted_at')
                ->count();

            $conUnidades = \Illuminate\Support\Facades\DB::table('niveles')
                ->whereNull('niveles.deleted_at')
                ->whereExists(function ($q) {
                    $q->selectRaw('1')
                        ->from('unidades')
                        ->whereColumn('unidades.nivel_id', 'niveles.id')
                        ->whereNull('unidades.deleted_at');
                })
                ->count();

            $conGrupos = $periodoActivoId
                ? \Illuminate\Support\Facades\DB::table('niveles')
                    ->whereNull('niveles.deleted_at')
                    ->whereExists(function ($q) use ($periodoActivoId) {
                        $q->selectRaw('1')
                            ->from('asigna_grupo')
                            ->join('grupos', 'grupos.id', '=', 'asigna_grupo.grupo_id')
                            ->whereColumn('asigna_grupo.nivel_id', 'niveles.id')
                            ->where('asigna_grupo.periodo_id', $periodoActivoId)
                            ->whereNull('asigna_grupo.deleted_at')
                            ->whereNull('grupos.deleted_at');
                    })
                    ->count()
                : null;

            $resumen = [
                ['titulo' => 'Todos los niveles', 'valor' => $totalNiveles, 'icono' => 'bi-layers-fill', 'color' => 'gu-blue'],
                ['titulo' => 'Con unidades registradas', 'valor' => $conUnidades, 'icono' => 'bi-journal-check', 'color' => 'gu-green'],
                ['titulo' => 'Sin unidades registradas', 'valor' => max(0, $totalNiveles - $conUnidades), 'icono' => 'bi-journal-x', 'color' => 'gu-orange'],
                ['titulo' => 'Con grupos en el periodo actual', 'valor' => $conGrupos, 'icono' => 'bi-diagram-3-fill', 'color' => 'gu-red'],
            ];
        }
    @endphp

    <div class="gu-wrap lst-wrap">
        @if($esSecretaria)
            <x-listado.resumen etiqueta="Resumen de niveles">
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
            :insignia="$search !== '' ? 'Niveles filtrados' : 'Todos los niveles'"
            descripcion="Encuentra niveles de catequesis por nombre y elige cuántos mostrar por página.">
            <div class="col-12 col-md-8 col-lg-8">
                <label for="buscar-nivel" class="form-label small fw-semibold mb-1">Buscar nivel</label>
                <input
                    id="buscar-nivel"
                    name="search"
                    type="search"
                    maxlength="100"
                    class="form-control"
                    placeholder="Nombre del nivel..."
                    value="{{ $search }}">
            </div>
            <x-listado.por-pagina :valor="$perPage" />
        </x-listado.filtros>

        <x-listado.resultados
            :titulo="$search !== '' ? 'Resultados de búsqueda' : 'Todos los niveles'"
            :total="$registros->total()"
            unidad="nivel"
            unidades="niveles"
            :ayuda="$esSecretaria ? 'Usa el botón del lápiz para editar un nivel.' : 'Consulta de solo lectura.'">
            @if($registros->isEmpty())
                @if($search !== '')
                    <x-listado.vacio
                        titulo="No encontramos niveles con ese nombre"
                        texto="Prueba con otro término o limpia los filtros." />
                @else
                    <x-listado.vacio
                        titulo="Aún no hay niveles registrados"
                        :texto="$esSecretaria ? 'Usa «Nuevo nivel» para registrar el primero.' : 'No hay niveles disponibles para consultar.'" />
                @endif
            @else
                <div class="gu-grid">
                    @foreach($registros as $registro)
                        <x-listado.tarjeta
                            :titulo="$registro->nivel"
                            subtitulo="Nivel de catequesis"
                            data-nivel="{{ $registro->id }}">
                            <x-slot:insignias>
                                <x-listado.insignia tono="gu-approved" icono="bi-layers">
                                    Nivel registrado
                                </x-listado.insignia>
                            </x-slot:insignias>

                            @if($esSecretaria)
                                <button
                                    type="button"
                                    class="gu-card-edit"
                                    data-bs-toggle="modal"
                                    data-bs-target="#modalEditar{{ $registro->id }}"
                                    aria-label="Editar nivel {{ $registro->nivel }}"
                                    title="Editar">
                                    <i class="bi bi-pencil-fill" aria-hidden="true"></i>
                                </button>
                                <div class="gu-card-actions">
                                    <form
                                        action="{{ route('secretaria.niveles.destroy', $registro->id) }}"
                                        method="POST"
                                        class="js-confirm-form"
                                        data-confirm-title="¿Eliminar el nivel?"
                                        data-confirm-text="Se intentará eliminar el nivel {{ $registro->nivel }}. Si tiene unidades, grupos u otros datos relacionados, el sistema impedirá eliminarlo y conservará su información."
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
                «Con grupos» cuenta niveles vinculados a asignaciones vigentes del periodo activo.
                No se pueden eliminar niveles con información asociada; puedes corregir su nombre desde Editar.
            </p>
        @endif
    </div>

    @if($esSecretaria)
        {{-- Se conservan los mismos campos, métodos y rutas del archivo original. --}}
        <div class="modal fade" id="modalCrear" tabindex="-1" aria-labelledby="modalCrearLabel" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content border-0 shadow">
                    <div class="modal-header">
                        <h5 class="modal-title fw-bold" id="modalCrearLabel">Nuevo nivel</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                    </div>
                    <form action="{{ route('secretaria.niveles.store') }}" method="POST">
                        @csrf
                        <div class="modal-body">
                            <label for="crearNivel" class="form-label">Nivel</label>
                            <input
                                type="text"
                                id="crearNivel"
                                name="nivel"
                                value="{{ old('nivel') }}"
                                class="form-control"
                                placeholder="Ej. Primer nivel"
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
                            <h5 class="modal-title fw-bold" id="modalEditarLabel{{ $registro->id }}">Editar nivel</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                        </div>
                        <form action="{{ route('secretaria.niveles.update', $registro->id) }}" method="POST">
                            @csrf
                            @method('PUT')
                            <div class="modal-body">
                                <label class="form-label" for="edit{{ $registro->id }}Nivel">Nivel</label>
                                <input
                                    type="text"
                                    id="edit{{ $registro->id }}Nivel"
                                    name="nivel"
                                    value="{{ old('nivel', $registro->nivel) }}"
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
