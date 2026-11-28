@extends('layouts.app_parroquia')

@php
    // Mantener las rutas configuradas para el rol desde el controlador.
    $rutaBoletas = ($route_prefix ?? 'secretaria.').'boletas.index';
    $rutaGenerar = ($route_prefix ?? 'secretaria.').'boletas.generar';

    $filtros = $filtros ?? [];
    $catequistaFiltro = $filtros['catequista_id'] ?? null;
    $nivelFiltro = $filtros['nivel_id'] ?? null;
    $grupoFiltro = $filtros['grupo_id'] ?? null;
    $hayFiltros = filled($catequistaFiltro) || filled($nivelFiltro) || filled($grupoFiltro);

    // Buscar y paginar únicamente sobre las inscripciones que entrega el controlador.
    // No cambiar las consultas ni el alcance de acceso de cada rol.
    $buscarEntrada = request()->query('buscar', '');
    $buscarBoleta = is_string($buscarEntrada) ? mb_substr(trim($buscarEntrada), 0, 100) : '';
    $porPaginaEntrada = request()->query('per_page', 25);
    $porPagina = is_scalar($porPaginaEntrada) && in_array((int) $porPaginaEntrada, [10, 25, 50, 100], true)
        ? (int) $porPaginaEntrada : 25;

    $registrosBoletas = $alumnos instanceof \Illuminate\Support\Collection
        ? $alumnos : collect($alumnos);

    if (!$hayFiltros) {
        $registrosBoletas = collect();
    } elseif ($buscarBoleta !== '') {
        $registrosBoletas = $registrosBoletas->filter(function ($inscripcion) use ($buscarBoleta) {
            $alumno = $inscripcion->alumno;
            $texto = trim(implode(' ', array_filter([
                $alumno?->nombre,
                $alumno?->apellido_paterno,
                $alumno?->apellido_materno,
                $inscripcion->grupo?->nombre,
            ])));
            return mb_stripos($texto, $buscarBoleta) !== false;
        });
    }

    $registrosBoletas = $registrosBoletas->values();
    $totalEncontrados = $registrosBoletas->count();
    $totalPaginas = max(1, (int) ceil($totalEncontrados / $porPagina));
    $paginaEntrada = request()->query('pagina_boletas', 1);
    $paginaSolicitada = is_scalar($paginaEntrada) ? filter_var($paginaEntrada, FILTER_VALIDATE_INT) : false;
    $paginaActual = min(max(1, $paginaSolicitada ?: 1), $totalPaginas);
    $boletasPagina = $registrosBoletas->forPage($paginaActual, $porPagina);
    $inicioPagina = $totalEncontrados ? (($paginaActual - 1) * $porPagina + 1) : 0;
    $finPagina = $totalEncontrados ? min($paginaActual * $porPagina, $totalEncontrados) : 0;
    $etiquetaFiltro = $hayFiltros ? 'Boletas filtradas' : 'Todas las boletas';
@endphp

@section('title', 'Boletas - Secretaría')
@section('header_title', 'Boletas')
@section('header_subtitle', 'Consulta las inscripciones del periodo actual y genera las boletas de evaluación.')

@push('styles')
    <style>
        /* Solo ajustes propios de Boletas. El diseño principal lo proporcionan los componentes listado.* */
        #boletas-listado .boletas-resumen-no-link { cursor: default; }
        #boletas-listado .boletas-card-actions {
            display: flex;
            justify-content: flex-end;
            flex-wrap: wrap;
            gap: .5rem;
        }
        #boletas-listado .boletas-card-actions .btn { font-size: .79rem; }
        #boletas-listado .boletas-opciones { width: 100%; }
        #boletas-listado .boletas-opciones > summary { list-style: none; cursor: pointer; }
        #boletas-listado .boletas-opciones > summary::-webkit-details-marker { display: none; }
        #boletas-listado .boletas-opciones-enlaces { display: grid; gap: .45rem; padding-top: .8rem; }
        #boletas-listado .boletas-opciones-enlaces a {
            display: flex;
            align-items: center;
            gap: .5rem;
            padding: .55rem .7rem;
            border: 1px solid #bfdbfe;
            border-radius: 9px;
            background: #eff6ff;
            color: #1d4ed8;
            font-size: .8rem;
            text-decoration: none;
            overflow-wrap: anywhere;
        }
        #boletas-listado .boletas-opciones-enlaces a:hover { background: #dbeafe; }
        #boletas-listado .boletas-paginacion { display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: .75rem; }
        #boletas-listado .boletas-paginacion-info { font-size: .78rem; color: #64748b; }
    </style>
@endpush

@section('content')
    <div class="gu-wrap lst-wrap" id="boletas-listado">
        {{-- Igual distribución de las cuatro tarjetas de Gestión de alumnos. --}}
        <x-listado.resumen etiqueta="Resumen de boletas">
            <div class="gu-stat gu-blue boletas-resumen-no-link" aria-label="Alumnos encontrados: {{ $totalEncontrados }}">
                <span class="gu-stat-icon"><i class="bi bi-people-fill" aria-hidden="true"></i></span>
                <span class="gu-stat-info">
                    <span class="gu-stat-title">Alumnos encontrados</span>
                    <strong class="gu-stat-value">{{ number_format($totalEncontrados) }}</strong>
                </span>
            </div>
            <div class="gu-stat gu-green boletas-resumen-no-link">
                <span class="gu-stat-icon"><i class="bi bi-person-check-fill" aria-hidden="true"></i></span>
                <span class="gu-stat-info">
                    <span class="gu-stat-title">Catequistas disponibles</span>
                    <strong class="gu-stat-value">{{ number_format($catequistas->count()) }}</strong>
                </span>
            </div>
            <div class="gu-stat gu-orange boletas-resumen-no-link">
                <span class="gu-stat-icon"><i class="bi bi-mortarboard-fill" aria-hidden="true"></i></span>
                <span class="gu-stat-info">
                    <span class="gu-stat-title">Niveles disponibles</span>
                    <strong class="gu-stat-value">{{ number_format($niveles->count()) }}</strong>
                </span>
            </div>
            <div class="gu-stat gu-red boletas-resumen-no-link">
                <span class="gu-stat-icon"><i class="bi bi-diagram-3-fill" aria-hidden="true"></i></span>
                <span class="gu-stat-info">
                    <span class="gu-stat-title">Grupos disponibles</span>
                    <strong class="gu-stat-value">{{ number_format($gruposDisponibles->count()) }}</strong>
                </span>
            </div>
        </x-listado.resumen>

        @if($errors->any())
            <div class="alert alert-danger" role="alert">
                <strong>Revisa los filtros seleccionados.</strong>
                <ul class="mb-0 mt-2">
                    @foreach($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        {{-- La insignia superior coincide con la de Alumnos, pero identifica este módulo. --}}
        <x-listado.filtros :action="route($rutaBoletas)" :limpiar="route($rutaBoletas)" :insignia="$etiquetaFiltro"
                           descripcion="Filtra por catequista, nivel o grupo para localizar alumnos y generar sus boletas.">
            <div class="col-12 col-lg-3">
                <label for="boletas-buscar" class="form-label small fw-semibold mb-1">Buscar alumno</label>
                <input id="boletas-buscar" name="buscar" type="search" maxlength="100"
                       value="{{ $buscarBoleta }}" class="form-control" placeholder="Nombre, apellido o grupo...">
            </div>
            <div class="col-6 col-md-4 col-lg-2">
                <label for="boletas-catequista" class="form-label small fw-semibold mb-1">Catequista</label>
                <select id="boletas-catequista" name="catequista_id" class="form-select">
                    <option value="">Todos</option>
                    @foreach($catequistas as $cat)
                        <option value="{{ $cat->id }}" @selected((string) $catequistaFiltro === (string) $cat->id)>{{ $cat->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-6 col-md-4 col-lg-2">
                <label for="boletas-nivel" class="form-label small fw-semibold mb-1">Nivel</label>
                <select id="boletas-nivel" name="nivel_id" class="form-select">
                    <option value="">Todos</option>
                    @foreach($niveles as $niv)
                        <option value="{{ $niv->id }}" @selected((string) $nivelFiltro === (string) $niv->id)>{{ $niv->nivel }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-6 col-md-4 col-lg-2">
                <label for="boletas-grupo" class="form-label small fw-semibold mb-1">Grupo</label>
                <select id="boletas-grupo" name="grupo_id" class="form-select">
                    <option value="">Todos</option>
                    @foreach($gruposDisponibles as $grp)
                        <option value="{{ $grp->id }}" @selected((string) $grupoFiltro === (string) $grp->id)>{{ $grp->nombre }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-6 col-md-4 col-lg-1">
                <label for="boletas-per-page" class="form-label small fw-semibold mb-1">Por página</label>
                <select id="boletas-per-page" name="per_page" class="form-select">
                    @foreach([10, 25, 50, 100] as $cantidad)
                        <option value="{{ $cantidad }}" @selected($porPagina === $cantidad)>{{ $cantidad }}</option>
                    @endforeach
                </select>
            </div>
        </x-listado.filtros>

        <x-listado.resultados titulo="Alumnos para boletas" :total="$totalEncontrados" unidad="alumno" unidades="alumnos"
                              ayuda="Selecciona «Generar boleta» para abrir el PDF del alumno.">
            @if(!$hayFiltros)
                <x-listado.vacio titulo="Selecciona un filtro para comenzar"
                                 texto="Elige al menos un catequista, nivel o grupo y presiona Buscar para mostrar alumnos del periodo actual." />
            @elseif($totalEncontrados === 0)
                <x-listado.vacio titulo="No se encontraron alumnos"
                                 texto="Prueba con otros filtros o limpia la búsqueda para consultar de nuevo." />
            @else
                <div class="gu-grid">
                    @foreach($boletasPagina as $inscripcion)
                        @php
                            $alumno = $inscripcion->alumno;
                            $nombreAlumno = trim(implode(' ', array_filter([
                                $alumno?->nombre,
                                $alumno?->apellido_paterno,
                                $alumno?->apellido_materno,
                            ]))) ?: 'Nombre no disponible';

                            // Conservar la asignación concreta al generar el PDF.
                            $asignacionesBoleta = $inscripcion->relationLoaded('asignacionesBoleta')
                                ? $inscripcion->asignacionesBoleta
                                : collect();
                            if ($asignacionesBoleta->isEmpty() && $inscripcion->asignacion) {
                                $asignacionesBoleta = collect([$inscripcion->asignacion]);
                            }
                            $asignacionUnica = $asignacionesBoleta->count() === 1 ? $asignacionesBoleta->first() : null;
                            $nivelTexto = $asignacionUnica?->nivel?->nivel
                                ?? ($asignacionesBoleta->count() > 1 ? 'Varias asignaciones' : 'Sin nivel');
                            $catequistaTexto = $asignacionUnica?->catequista?->name
                                ?? ($asignacionesBoleta->count() > 1 ? 'Varios catequistas' : 'Sin catequista');
                        @endphp

                        <x-listado.tarjeta :titulo="$nombreAlumno" subtitulo="Inscripción del periodo actual" data-inscripcion="{{ $inscripcion->id }}">
                            <x-slot:insignias>
                                <x-listado.insignia icono="bi-collection">Grupo: {{ $inscripcion->grupo?->nombre ?? 'Sin grupo' }}</x-listado.insignia>
                                <x-listado.insignia tono="gu-approved" icono="bi-mortarboard">{{ $nivelTexto }}</x-listado.insignia>
                            </x-slot:insignias>
                            <x-slot:datos>
                                <x-listado.dato icono="bi-person-workspace">Catequista: <strong>{{ $catequistaTexto }}</strong></x-listado.dato>
                            </x-slot:datos>

                            @if($asignacionUnica)
                                <a class="gu-card-edit" href="{{ route($rutaGenerar, $inscripcion->id) }}?asignacion_id={{ $asignacionUnica->id }}"
                                   target="_blank" rel="noopener noreferrer" title="Generar boleta" aria-label="Generar boleta PDF de {{ $nombreAlumno }}">
                                    <i class="bi bi-file-earmark-pdf-fill" aria-hidden="true"></i>
                                </a>
                            @endif

                            <div class="gu-card-actions boletas-card-actions">
                                @if($asignacionUnica)
                                    <a class="btn btn-sm btn-outline-primary"
                                       href="{{ route($rutaGenerar, $inscripcion->id) }}?asignacion_id={{ $asignacionUnica->id }}"
                                       target="_blank" rel="noopener noreferrer">
                                        <i class="bi bi-file-earmark-pdf me-1" aria-hidden="true"></i>Generar boleta
                                    </a>
                                @elseif($asignacionesBoleta->isNotEmpty())
                                    <details class="boletas-opciones">
                                        <summary class="btn btn-sm btn-outline-primary">
                                            <i class="bi bi-file-earmark-pdf me-1" aria-hidden="true"></i>Elegir boleta
                                            <i class="bi bi-chevron-down ms-1" aria-hidden="true"></i>
                                        </summary>
                                        <div class="boletas-opciones-enlaces">
                                            @foreach($asignacionesBoleta as $asignacionBoleta)
                                                <a href="{{ route($rutaGenerar, $inscripcion->id) }}?asignacion_id={{ $asignacionBoleta->id }}"
                                                   target="_blank" rel="noopener noreferrer">
                                                    <i class="bi bi-box-arrow-up-right" aria-hidden="true"></i>
                                                    {{ $asignacionBoleta->grupo?->nombre ?? $inscripcion->grupo?->nombre ?? 'Grupo' }}
                                                    · {{ $asignacionBoleta->nivel?->nivel ?? 'Nivel por confirmar' }}
                                                </a>
                                            @endforeach
                                        </div>
                                    </details>
                                @else
                                    <span class="small text-muted">Sin asignación válida para generar una boleta.</span>
                                @endif
                            </div>
                        </x-listado.tarjeta>
                    @endforeach
                </div>

                <div class="boletas-paginacion mt-3">
                    <span class="boletas-paginacion-info">Mostrando {{ $inicioPagina }}–{{ $finPagina }} de {{ $totalEncontrados }} alumnos</span>
                    @if($totalPaginas > 1)
                        <nav class="d-flex align-items-center gap-2" aria-label="Páginas de boletas">
                            @if($paginaActual > 1)
                                <a class="btn btn-outline-secondary btn-sm" href="{{ request()->fullUrlWithQuery(['pagina_boletas' => $paginaActual - 1]) }}">
                                    <i class="bi bi-chevron-left" aria-hidden="true"></i> Anterior
                                </a>
                            @endif
                            <span class="small text-muted">Página {{ $paginaActual }} de {{ $totalPaginas }}</span>
                            @if($paginaActual < $totalPaginas)
                                <a class="btn btn-outline-secondary btn-sm" href="{{ request()->fullUrlWithQuery(['pagina_boletas' => $paginaActual + 1]) }}">
                                    Siguiente <i class="bi bi-chevron-right" aria-hidden="true"></i>
                                </a>
                            @endif
                        </nav>
                    @endif
                </div>
            @endif
        </x-listado.resultados>

        <p class="gu-note mt-3">
            <i class="bi bi-info-circle me-1" aria-hidden="true"></i>
            Los indicadores muestran conteos de los datos disponibles para la vista. La búsqueda por nombre se aplica sobre los resultados de catequista, nivel o grupo.
        </p>
    </div>
@endsection
