@extends('layouts.app_parroquia')

@php
    $esSecretaria = auth()->check() && auth()->user()->role === 'secretaria';
    $rutaListado = ($route_prefix ?? 'secretaria.').'comunidades.index';
@endphp

@section('title', 'Comunidades - Secretaría')
@section('header_title', 'Comunidades')
@section('header_subtitle', 'Registro, consulta y administración de las comunidades de catequesis.')

@section('header_actions')
    @if($esSecretaria)
        <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#modalCrear">
            <i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Nueva comunidad
        </button>
    @endif
@endsection

@section('content')
    @php
        // Conservamos los mismos parámetros que ya utiliza el listado actual.
        $search = request()->query('search', '');
        $search = is_string($search) ? trim($search) : '';
        $perPage = request()->query('per_page', 25);
        $perPage = in_array((int) $perPage, [10, 25, 50, 100], true) ? (int) $perPage : 25;
        $periodoActivoId = session('periodo_activo_id');

        // Resumen solo para Secretaría: conteos reales y globales (sin aplicar la búsqueda).
        // El controlador actual no entrega estas cifras; se consultan únicamente para el resumen.
        // No se consultan nombres, teléfonos ni datos personales de alumnos.
        $resumen = null;
        if ($esSecretaria) {
            $totalComunidades = \Illuminate\Support\Facades\DB::table('comunidades')
                ->whereNull('deleted_at')
                ->count();

            $conAlumnos = \Illuminate\Support\Facades\DB::table('comunidades')
                ->whereNull('comunidades.deleted_at')
                ->whereExists(function ($q) {
                    $q->selectRaw('1')
                        ->from('alumnos')
                        ->whereColumn('alumnos.comunidad_id', 'comunidades.id')
                        ->whereNull('alumnos.deleted_at');
                })
                ->count();

            $conAsignaciones = $periodoActivoId
                ? \Illuminate\Support\Facades\DB::table('comunidades')
                    ->whereNull('comunidades.deleted_at')
                    ->whereExists(function ($q) use ($periodoActivoId) {
                        $q->selectRaw('1')
                            ->from('asigna_grupo')
                            ->join('grupos', 'grupos.id', '=', 'asigna_grupo.grupo_id')
                            ->whereColumn('asigna_grupo.comunidad_id', 'comunidades.id')
                            ->where('asigna_grupo.periodo_id', $periodoActivoId)
                            ->whereNull('asigna_grupo.deleted_at')
                            ->whereNull('grupos.deleted_at');
                    })
                    ->count()
                : null;

            $resumen = [
                ['titulo' => 'Todas las comunidades', 'valor' => $totalComunidades, 'icono' => 'bi-geo-alt-fill', 'color' => 'gu-blue'],
                ['titulo' => 'Con alumnos registrados', 'valor' => $conAlumnos, 'icono' => 'bi-people-fill', 'color' => 'gu-green'],
                ['titulo' => 'Sin alumnos registrados', 'valor' => max(0, $totalComunidades - $conAlumnos), 'icono' => 'bi-person-dash-fill', 'color' => 'gu-orange'],
                ['titulo' => 'Con grupos en el periodo actual', 'valor' => $conAsignaciones, 'icono' => 'bi-diagram-3-fill', 'color' => 'gu-red'],
            ];
        }
    @endphp

    <div class="gu-wrap lst-wrap">
        @if($esSecretaria)
            {{-- Cuatro indicadores visualmente iguales a los de Gestión de alumnos.
                 Son informativos, no botones que cambien el filtro. --}}
            <x-listado.resumen etiqueta="Resumen de comunidades">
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

        {{-- Filtros compartidos: mismo diseño, tipografía, botones e insignia que Alumnos. --}}
        <x-listado.filtros
            :action="route($rutaListado)"
            :limpiar="route($rutaListado)"
            :insignia="$search !== '' ? 'Comunidades filtradas' : 'Todas las comunidades'"
            descripcion="Busca comunidades por nombre y selecciona cuántas deseas mostrar por página.">

            <div class="col-12 col-md-8 col-lg-8">
                <label for="buscar-comunidad" class="form-label small fw-semibold mb-1">Buscar comunidad</label>
                <input
                    id="buscar-comunidad"
                    name="search"
                    type="search"
                    class="form-control"
                    maxlength="100"
                    placeholder="Nombre de la comunidad..."
                    value="{{ $search }}">
            </div>
            <x-listado.por-pagina :valor="$perPage" />
        </x-listado.filtros>

        {{-- El listado conserva $registros, su búsqueda actual y la paginación del controlador. --}}
        <x-listado.resultados
            :titulo="$search !== '' ? 'Resultados de búsqueda' : 'Todas las comunidades'"
            :total="$registros->total()"
            unidad="comunidad"
            unidades="comunidades"
            :ayuda="$esSecretaria ? 'Usa el botón del lápiz para editar una comunidad.' : 'Consulta de solo lectura.'">

            @if($registros->isEmpty())
                @if($search !== '')
                    <x-listado.vacio
                        titulo="No encontramos comunidades con ese nombre"
                        texto="Prueba con otro término o limpia los filtros." />
                @else
                    <x-listado.vacio
                        titulo="Aún no hay comunidades registradas"
                        :texto="$esSecretaria ? 'Usa «Nueva comunidad» para registrar la primera.' : 'No hay comunidades disponibles para consultar.'" />
                @endif
            @else
                <div class="gu-grid">
                    @foreach($registros as $registro)
                        <x-listado.tarjeta
                            :titulo="$registro->comunidad"
                            subtitulo="Comunidad registrada"
                            data-comunidad="{{ $registro->id }}">
                            <x-slot:insignias>
                                <x-listado.insignia icono="bi-geo-alt">Comunidad</x-listado.insignia>
                            </x-slot:insignias>

                            @if($esSecretaria)
                                <button
                                    type="button"
                                    class="gu-card-edit"
                                    data-bs-toggle="modal"
                                    data-bs-target="#modalEditar{{ $registro->id }}"
                                    aria-label="Editar comunidad {{ $registro->comunidad }}"
                                    title="Editar">
                                    <i class="bi bi-pencil-fill" aria-hidden="true"></i>
                                </button>
                                <div class="gu-card-actions">
                                    <form
                                        method="POST"
                                        action="{{ route('secretaria.comunidades.destroy', $registro->id) }}"
                                        class="js-confirm-form"
                                        data-confirm-title="¿Eliminar la comunidad?"
                                        data-confirm-text="Se intentará eliminar la comunidad {{ $registro->comunidad }}. Si tiene alumnos, grupos u otros registros asociados, el sistema impedirá eliminarla y conservará su información."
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
                Los cuatro indicadores muestran totales generales, antes de aplicar la búsqueda.
                «Con grupos» se refiere a comunidades con asignaciones no eliminadas en el periodo activo.
                Las comunidades con datos relacionados no se pueden eliminar: puedes corregir su nombre desde Editar.
            </p>
        @endif
    </div>

    @if($esSecretaria)
        {{-- Se conservan las acciones, rutas y campos del formulario original. --}}
        <div class="modal fade" id="modalCrear" tabindex="-1" aria-labelledby="modalCrearLabel" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content border-0 shadow">
                    <div class="modal-header">
                        <h5 class="modal-title fw-bold" id="modalCrearLabel">Nueva comunidad</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                    </div>
                    <form action="{{ route('secretaria.comunidades.store') }}" method="POST">
                        @csrf
                        <div class="modal-body">
                            <div class="mb-3">
                                <label class="form-label" for="crearComunidad">Comunidad</label>
                                <input
                                    type="text"
                                    id="crearComunidad"
                                    name="comunidad"
                                    value="{{ old('comunidad') }}"
                                    class="form-control"
                                    placeholder="Ej. San Gabriel Ixtla"
                                    required>
                            </div>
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
                            <h5 class="modal-title fw-bold" id="modalEditarLabel{{ $registro->id }}">Editar comunidad</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                        </div>
                        <form action="{{ route('secretaria.comunidades.update', $registro->id) }}" method="POST">
                            @csrf
                            @method('PUT')
                            <div class="modal-body">
                                <div class="mb-3">
                                    <label class="form-label" for="edit{{ $registro->id }}Comunidad">Comunidad</label>
                                    <input
                                        type="text"
                                        id="edit{{ $registro->id }}Comunidad"
                                        name="comunidad"
                                        value="{{ old('comunidad', $registro->comunidad) }}"
                                        class="form-control"
                                        required>
                                </div>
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
