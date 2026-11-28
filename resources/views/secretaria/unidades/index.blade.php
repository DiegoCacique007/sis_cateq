@extends('layouts.app_parroquia')

@php
    $esSecretaria = auth()->check() && auth()->user()->role === 'secretaria';
    $rutaListado = 'secretaria.unidades.index';
@endphp

@section('title', 'Unidades - Secretaría')
@section('header_title', 'Unidades')
@section('header_subtitle', 'Registro, búsqueda y administración de unidades por nivel de catequesis.')

@section('header_actions')
    @if($esSecretaria)
        <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#modalCrear">
            <i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Nueva unidad
        </button>
    @endif
@endsection

@section('content')
    @php
        // Los filtros y la paginación siguen siendo los que ya procesa el controlador.
        $busquedaEntrada = request()->query('search', '');
        $search = is_string($busquedaEntrada) ? trim($busquedaEntrada) : '';
        $perPageEntrada = request()->query('per_page', 25);
        $perPage = is_scalar($perPageEntrada) && in_array((int) $perPageEntrada, [10, 25, 50, 100], true)
            ? (int) $perPageEntrada : 25;
        $periodoActivoId = session('periodo_activo_id');
        $resumen = [];

        // Conteos generales, independientes de la búsqueda y la página actual.
        // No se deduplican unidades por nombre: cada unidad pertenece a su propio nivel.
        if ($esSecretaria) {
            $unidadesBase = \Illuminate\Support\Facades\DB::table('unidades')
                ->whereNull('unidades.deleted_at');
            $totalUnidades = (clone $unidadesBase)->count();

            $nivelesConUnidades = \Illuminate\Support\Facades\DB::table('niveles')
                ->whereNull('niveles.deleted_at')
                ->whereExists(function ($query) {
                    $query->selectRaw('1')
                        ->from('unidades')
                        ->whereColumn('unidades.nivel_id', 'niveles.id')
                        ->whereNull('unidades.deleted_at');
                })
                ->count();

            $unidadesConEvaluaciones = $periodoActivoId
                ? (clone $unidadesBase)->whereExists(function ($query) use ($periodoActivoId) {
                    $query->selectRaw('1')
                        ->from('evaluaciones')
                        ->whereColumn('evaluaciones.unidad_id', 'unidades.id')
                        ->where('evaluaciones.periodo_id', $periodoActivoId)
                        ->whereNull('evaluaciones.deleted_at');
                })->count()
                : null;

            $resumen = [
                ['titulo' => 'Todas las unidades', 'valor' => $totalUnidades, 'icono' => 'bi-journals', 'color' => 'gu-blue'],
                ['titulo' => 'Niveles con unidades', 'valor' => $nivelesConUnidades, 'icono' => 'bi-layers-fill', 'color' => 'gu-green'],
                ['titulo' => 'Con evaluaciones en el periodo', 'valor' => $unidadesConEvaluaciones, 'icono' => 'bi-clipboard-check-fill', 'color' => 'gu-orange'],
                ['titulo' => 'Sin evaluaciones en el periodo', 'valor' => $unidadesConEvaluaciones === null ? null : max(0, $totalUnidades - $unidadesConEvaluaciones), 'icono' => 'bi-clipboard-x', 'color' => 'gu-red'],
            ];
        }
    @endphp

    <div class="gu-wrap lst-wrap">
        @if($esSecretaria)
            <x-listado.resumen etiqueta="Resumen de unidades">
                @foreach($resumen as $indicador)
                    <div class="gu-stat {{ $indicador['color'] }}">
                        <span class="gu-stat-icon"><i class="bi {{ $indicador['icono'] }}" aria-hidden="true"></i></span>
                        <span class="gu-stat-info">
                            <span class="gu-stat-title">{{ $indicador['titulo'] }}</span>
                            <strong class="gu-stat-value">{{ $indicador['valor'] === null ? '—' : number_format($indicador['valor']) }}</strong>
                        </span>
                    </div>
                @endforeach
            </x-listado.resumen>
        @endif

        <x-listado.filtros
            :action="route($rutaListado)"
            :limpiar="route($rutaListado)"
            :insignia="$search !== '' ? 'Unidades filtradas' : 'Todas las unidades'"
            descripcion="Busca por nivel, número o nombre de la unidad, y elige cuántas mostrar por página.">
            <div class="col-12 col-md-8 col-lg-8">
                <label for="buscar-unidad" class="form-label small fw-semibold mb-1">Buscar unidad</label>
                <input id="buscar-unidad" type="search" name="search" maxlength="100"
                       class="form-control" value="{{ $search }}"
                       placeholder="Buscar por nivel, número o unidad...">
            </div>
            <x-listado.por-pagina :valor="$perPage" />
        </x-listado.filtros>

        <x-listado.resultados
            :titulo="$search !== '' ? 'Resultados de búsqueda' : 'Todas las unidades'"
            :total="$registros->total()"
            unidad="unidad"
            unidades="unidades"
            :ayuda="$esSecretaria ? 'Usa el botón del lápiz para cambiar el nivel, número o nombre de la unidad.' : 'Consulta de solo lectura.'">
            @if($registros->isEmpty())
                @if($search !== '')
                    <x-listado.vacio titulo="No encontramos unidades con esos filtros"
                                     texto="Prueba con otro nombre, número o nivel, o limpia la búsqueda." />
                @else
                    <x-listado.vacio titulo="Aún no hay unidades registradas"
                                     :texto="$esSecretaria ? 'Usa «Nueva unidad» para registrar la primera.' : 'No hay unidades disponibles para consultar.'" />
                @endif
            @else
                <div class="gu-grid">
                    @foreach($registros as $registro)
                        @php
                            $nivelNombre = $registro->nivel_nombre ?? $registro->nivel?->nivel ?? 'Sin nivel';
                            $tituloUnidad = 'Unidad ' . $registro->numero . ' - ' . $registro->nombre;
                        @endphp
                        <x-listado.tarjeta :titulo="$tituloUnidad" :subtitulo="$nivelNombre"
                                           data-unidad="{{ $registro->id }}">
                            <x-slot:insignias>
                                <x-listado.insignia icono="bi-book">Unidad {{ $registro->numero }}</x-listado.insignia>
                            </x-slot:insignias>
                            <x-slot:datos>
                                <x-listado.dato icono="bi-layers">
                                    Nivel: <strong>{{ $nivelNombre }}</strong>
                                </x-listado.dato>
                            </x-slot:datos>

                            @if($esSecretaria)
                                <button type="button" class="gu-card-edit" data-bs-toggle="modal"
                                        data-bs-target="#modalEditar{{ $registro->id }}"
                                        aria-label="Editar {{ $tituloUnidad }}" title="Editar">
                                    <i class="bi bi-pencil-fill" aria-hidden="true"></i>
                                </button>
                                <div class="gu-card-actions">
                                    <form action="{{ route('secretaria.unidades.destroy', $registro->id) }}"
                                          method="POST" class="js-confirm-form"
                                          data-confirm-title="¿Eliminar la unidad?"
                                          data-confirm-text="Se intentará eliminar {{ $tituloUnidad }} del nivel {{ $nivelNombre }}. Si tiene calificaciones u otros registros relacionados, el sistema impedirá eliminarla. Puedes corregir sus datos desde Editar."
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
                Los indicadores muestran valores generales antes de aplicar filtros.
                Las evaluaciones se cuentan según el periodo seleccionado en la barra superior;
                «—» indica que no hay un periodo seleccionado. Una unidad con evaluaciones relacionadas no se puede eliminar.
            </p>
        @endif
    </div>

    @if($esSecretaria)
        <div class="modal fade" id="modalCrear" tabindex="-1">
            <div class="modal-dialog modal-dialog-centered modal-lg">
                <div class="modal-content border-0 shadow">
                    <div class="modal-header">
                        <h5 class="modal-title fw-bold">Nueva unidad</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>

                    <form action="{{ route('secretaria.unidades.store') }}" method="POST">
                        @csrf

                        <div class="modal-body row g-3">
                            <div class="col-md-4">
                                <label class="form-label">Nivel</label>
                                <select name="nivel_id" class="form-select" required>
                                    <option value="">Selecciona un nivel</option>
                                    @foreach($niveles as $nivel)
                                        <option value="{{ $nivel->id }}" {{ old('nivel_id') == $nivel->id ? 'selected' : '' }}>
                                            {{ $nivel->text ?? $nivel->nivel }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>

                            <div class="col-md-3">
                                <label class="form-label">Número</label>
                                <input
                                    type="number"
                                    name="numero"
                                    value="{{ old('numero') }}"
                                    class="form-control"
                                    min="1"
                                    step="1"
                                    required
                                >
                            </div>

                            <div class="col-md-5">
                                <label class="form-label">Nombre de la unidad</label>
                                <input
                                    type="text"
                                    name="nombre"
                                    value="{{ old('nombre') }}"
                                    class="form-control"
                                    placeholder="Ej. Oraciones básicas"
                                    required
                                >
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
                <div class="modal-dialog modal-dialog-centered modal-lg">
                    <div class="modal-content border-0 shadow">
                        <div class="modal-header">
                            <h5 class="modal-title fw-bold">Editar unidad</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                        </div>

                        <form action="{{ route('secretaria.unidades.update', $registro->id) }}" method="POST">
                            @csrf
                            @method('PUT')

                            <div class="modal-body row g-3">
                                <div class="col-md-4">
                                    <label class="form-label">Nivel</label>
                                    <select name="nivel_id" class="form-select" required>
                                        @foreach($niveles as $nivel)
                                            <option value="{{ $nivel->id }}" {{ old('nivel_id', $registro->nivel_id) == $nivel->id ? 'selected' : '' }}>
                                                {{ $nivel->text ?? $nivel->nivel }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>

                                <div class="col-md-3">
                                    <label class="form-label">Número</label>
                                    <input
                                        type="number"
                                        name="numero"
                                        value="{{ old('numero', $registro->numero) }}"
                                        class="form-control"
                                        min="1"
                                        step="1"
                                        required
                                    >
                                </div>

                                <div class="col-md-5">
                                    <label class="form-label">Nombre de la unidad</label>
                                    <input
                                        type="text"
                                        name="nombre"
                                        value="{{ old('nombre', $registro->nombre) }}"
                                        class="form-control"
                                        required
                                    >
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
