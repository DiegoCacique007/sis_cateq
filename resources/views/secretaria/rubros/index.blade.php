@extends('layouts.app_parroquia')

@php
    $esSecretaria = auth()->check() && auth()->user()->role === 'secretaria';
    $rutaListado = 'secretaria.rubros.index';
@endphp

@section('title', 'Rubros - Secretaría')
@section('header_title', 'Rubros')
@section('header_subtitle', 'Registro, búsqueda y administración de criterios de evaluación.')

@section('header_actions')
    @if($esSecretaria)
        <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#modalCrear">
            <i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Nuevo rubro
        </button>
    @endif
@endsection

@section('content')
    @php
        // Los filtros y la paginación siguen siendo los del controlador actual.
        $busquedaEntrada = request()->query('search', '');
        $search = is_string($busquedaEntrada) ? trim($busquedaEntrada) : '';
        $perPageEntrada = request()->query('per_page', 25);
        $perPage = is_scalar($perPageEntrada) && in_array((int) $perPageEntrada, [10, 25, 50, 100], true)
            ? (int) $perPageEntrada : 25;
        $periodoActivoId = session('periodo_activo_id');
        $resumen = [];

        // Resumen general: no depende de los filtros ni de la página actual.
        if ($esSecretaria) {
            $rubrosBase = \Illuminate\Support\Facades\DB::table('rubros')
                ->whereNull('rubros.deleted_at');

            $totalRubros = (clone $rubrosBase)->count();
            $valorAcumulado = (float) (clone $rubrosBase)->sum('valor');

            // Solo contar rubros, no filas de evaluaciones, para evitar duplicados.
            $rubrosConEvaluaciones = $periodoActivoId
                ? (clone $rubrosBase)->whereExists(function ($consulta) use ($periodoActivoId) {
                    $consulta->selectRaw('1')
                        ->from('evaluaciones')
                        ->whereColumn('evaluaciones.rubro_id', 'rubros.id')
                        ->where('evaluaciones.periodo_id', $periodoActivoId)
                        ->whereNull('evaluaciones.deleted_at');
                })->count()
                : null;

            $resumen = [
                ['titulo' => 'Todos los rubros', 'valor' => number_format($totalRubros), 'icono' => 'bi-ui-checks-grid', 'color' => 'gu-blue'],
                ['titulo' => 'Suma de valores', 'valor' => number_format($valorAcumulado, 2), 'icono' => 'bi-percent', 'color' => 'gu-green'],
                ['titulo' => 'Con evaluaciones en el periodo', 'valor' => $rubrosConEvaluaciones === null ? '—' : number_format($rubrosConEvaluaciones), 'icono' => 'bi-clipboard-check-fill', 'color' => 'gu-orange'],
                ['titulo' => 'Sin evaluaciones en el periodo', 'valor' => $rubrosConEvaluaciones === null ? '—' : number_format(max(0, $totalRubros - $rubrosConEvaluaciones)), 'icono' => 'bi-clipboard-x', 'color' => 'gu-red'],
            ];
        }
    @endphp

    <div class="gu-wrap lst-wrap">
        @if($esSecretaria)
            <x-listado.resumen etiqueta="Resumen de rubros">
                @foreach($resumen as $indicador)
                    <div class="gu-stat {{ $indicador['color'] }}">
                        <span class="gu-stat-icon"><i class="bi {{ $indicador['icono'] }}" aria-hidden="true"></i></span>
                        <span class="gu-stat-info">
                            <span class="gu-stat-title">{{ $indicador['titulo'] }}</span>
                            <strong class="gu-stat-value">{{ $indicador['valor'] }}</strong>
                        </span>
                    </div>
                @endforeach
            </x-listado.resumen>
        @endif

        <x-listado.filtros
            :action="route($rutaListado)"
            :limpiar="route($rutaListado)"
            :insignia="$search !== '' ? 'Rubros filtrados' : 'Todos los rubros'"
            descripcion="Busca un criterio por nombre o valor y elige cuántos registros mostrar por página.">
            <div class="col-12 col-md-8 col-lg-8">
                <label for="buscar-rubro" class="form-label small fw-semibold mb-1">Buscar rubro</label>
                <input id="buscar-rubro" type="search" name="search" maxlength="100"
                       class="form-control" value="{{ $search }}"
                       placeholder="Buscar rubro o valor...">
            </div>
            <x-listado.por-pagina :valor="$perPage" />
        </x-listado.filtros>

        <x-listado.resultados
            :titulo="$search !== '' ? 'Resultados de búsqueda' : 'Todos los rubros'"
            :total="$registros->total()"
            unidad="rubro"
            unidades="rubros"
            :ayuda="$esSecretaria ? 'Usa el botón del lápiz para modificar el nombre o valor de un rubro.' : 'Consulta de solo lectura.'">
            @if($registros->isEmpty())
                @if($search !== '')
                    <x-listado.vacio titulo="No encontramos rubros con esos filtros"
                                     texto="Prueba con otro nombre o valor, o limpia la búsqueda." />
                @else
                    <x-listado.vacio titulo="Aún no hay rubros registrados"
                                     :texto="$esSecretaria ? 'Usa «Nuevo rubro» para registrar el primero.' : 'No hay rubros disponibles para consultar.'" />
                @endif
            @else
                <div class="gu-grid">
                    @foreach($registros as $registro)
                        <x-listado.tarjeta :titulo="$registro->nombre" subtitulo="Criterio de evaluación"
                                           data-rubro="{{ $registro->id }}">
                            <x-slot:insignias>
                                <x-listado.insignia icono="bi-ui-checks-grid">Rubro</x-listado.insignia>
                            </x-slot:insignias>
                            <x-slot:datos>
                                <x-listado.dato icono="bi-percent">
                                    Valor: <strong>{{ number_format((float) $registro->valor, 2) }}</strong>
                                </x-listado.dato>
                            </x-slot:datos>

                            @if($esSecretaria)
                                <button type="button" class="gu-card-edit" data-bs-toggle="modal"
                                        data-bs-target="#modalEditar{{ $registro->id }}"
                                        title="Editar" aria-label="Editar el rubro {{ $registro->nombre }}">
                                    <i class="bi bi-pencil-fill" aria-hidden="true"></i>
                                </button>
                                <div class="gu-card-actions">
                                    <form action="{{ route('secretaria.rubros.destroy', $registro->id) }}"
                                          method="POST" class="js-confirm-form"
                                          data-confirm-title="¿Eliminar el rubro?"
                                          data-confirm-text="Se intentará eliminar el rubro {{ $registro->nombre }}. Si tiene calificaciones u otros datos relacionados, el sistema impedirá eliminarlo. Puedes corregir sus datos desde Editar."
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
                «Suma de valores» es la suma de los valores definidos para todos los rubros, no un promedio de alumnos.
                Las evaluaciones se cuentan según el periodo seleccionado en la barra superior;
                «—» indica que no hay un periodo seleccionado.
                El sistema impide eliminar rubros con datos relacionados.
            </p>
        @endif
    </div>

    @if($esSecretaria)
        {{-- Se mantienen campos, validaciones HTML y rutas de los formularios existentes. --}}
        <div class="modal fade" id="modalCrear" tabindex="-1" aria-labelledby="modalCrearLabel" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content border-0 shadow">
                    <div class="modal-header">
                        <h5 class="modal-title fw-bold" id="modalCrearLabel">Nuevo rubro</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                    </div>
                    <form action="{{ route('secretaria.rubros.store') }}" method="POST">
                        @csrf
                        <div class="modal-body row g-3">
                            <div class="col-md-8">
                                <label for="crearNombreRubro" class="form-label">Nombre del rubro</label>
                                <input type="text" id="crearNombreRubro" name="nombre"
                                       value="{{ old('nombre') }}" class="form-control"
                                       placeholder="Ej. Examen" required>
                            </div>
                            <div class="col-md-4">
                                <label for="crearValorRubro" class="form-label">Valor</label>
                                <input type="number" id="crearValorRubro" name="valor"
                                       value="{{ old('valor') }}" class="form-control"
                                       min="0" max="100" step="0.01" required>
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-secondary rounded-pill px-4" data-bs-dismiss="modal">Cancelar</button>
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
                            <h5 class="modal-title fw-bold" id="modalEditarLabel{{ $registro->id }}">Editar rubro</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                        </div>
                        <form action="{{ route('secretaria.rubros.update', $registro->id) }}" method="POST">
                            @csrf
                            @method('PUT')
                            <div class="modal-body row g-3">
                                <div class="col-md-8">
                                    <label for="editNombreRubro{{ $registro->id }}" class="form-label">Nombre del rubro</label>
                                    <input type="text" id="editNombreRubro{{ $registro->id }}" name="nombre"
                                           value="{{ old('nombre', $registro->nombre) }}" class="form-control" required>
                                </div>
                                <div class="col-md-4">
                                    <label for="editValorRubro{{ $registro->id }}" class="form-label">Valor</label>
                                    <input type="number" id="editValorRubro{{ $registro->id }}" name="valor"
                                           value="{{ old('valor', $registro->valor) }}" class="form-control"
                                           min="0" max="100" step="0.01" required>
                                </div>
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-secondary rounded-pill px-4" data-bs-dismiss="modal">Cancelar</button>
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
