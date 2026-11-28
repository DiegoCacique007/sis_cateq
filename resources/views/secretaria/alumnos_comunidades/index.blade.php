@extends('layouts.app_parroquia')

@section('title', 'Alumnos por comunidad')
@section('header_title', 'Alumnos por comunidad')
@section('header_subtitle', 'Alumnos inscritos en el periodo actual, por comunidad, sacramento y nivel.')

@section('content')
    @php
        // Reporte con el formato de «Gestión de usuarios» (componentes resources/views/components/listado/*).
        // $ruta, $esSecretaria y todas las cifras vienen de AlumnoComunidadController (capa Accessible*).
        $nombreDe = fn ($a) => trim(preg_replace('/\s+/u', ' ', "{$a->nombre} {$a->apellido_paterno} {$a->apellido_materno}"));
        $hayFiltros = $search !== '' || request()->filled('comunidad_id') || request()->filled('sacramento') || request()->filled('numero_nivel');
        $titulos = ['todos' => 'Alumnos inscritos', 'sin_asignacion' => 'Sin asignación de grupo válida'];
        $totalPeriodo = $tarjetas[0][1] ?? 0;
    @endphp

    <div class="gu-wrap lst-wrap">
        <x-listado.resumen etiqueta="Resumen de alumnos por comunidad">
            @foreach($tarjetas as [$titulo, $valor, $href, $icono, $color, $activa])
                <x-listado.tarjeta-resumen :href="$href" :titulo="$titulo" :valor="$valor" :icono="$icono" :color="$color" :activa="$activa" />
            @endforeach
        </x-listado.resumen>

        <x-listado.filtros :action="route($ruta)" :limpiar="route($ruta, ['seccion' => $seccion])" :insignia="$titulos[$seccion]"
                           descripcion="Encuentra alumnos por nombre, comunidad, sacramento o número de nivel.">
            <input type="hidden" name="seccion" value="{{ $seccion }}">
            <div class="col-12 col-lg-3">
                <label for="search" class="form-label small fw-semibold mb-1">Buscar alumno</label>
                <input id="search" name="search" type="search" maxlength="100" class="form-control"
                       value="{{ $search }}" placeholder="Nombre o apellido...">
            </div>
            <div class="col-6 col-md-4 col-lg-2">
                <label for="comunidad_id" class="form-label small fw-semibold mb-1">Comunidad</label>
                <select id="comunidad_id" name="comunidad_id" class="form-select">
                    <option value="">Todas</option>
                    @foreach($comunidades as $comunidad)
                        <option value="{{ $comunidad->id }}" @selected((int) request('comunidad_id') === (int) $comunidad->id)>{{ $comunidad->comunidad }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-6 col-md-4 col-lg-2">
                <label for="sacramento" class="form-label small fw-semibold mb-1">Sacramento</label>
                <select id="sacramento" name="sacramento" class="form-select">
                    <option value="">Todos</option>
                    @foreach(\App\Support\Sacramentos::ETIQUETAS as $valor => $etiqueta)
                        <option value="{{ $valor }}" @selected(request('sacramento') === $valor)>{{ $etiqueta }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-6 col-md-4 col-lg-1">
                <label for="numero_nivel" class="form-label small fw-semibold mb-1">Nivel</label>
                <select id="numero_nivel" name="numero_nivel" class="form-select">
                    <option value="">Todos</option>
                    @foreach($nivelesDisponibles as $nivel)
                        <option value="{{ $nivel->numero }}" @selected((int) request('numero_nivel') === (int) $nivel->numero)>{{ $nivel->numero }}.º nivel</option>
                    @endforeach
                </select>
            </div>
            <x-listado.por-pagina :valor="$perPage" :opciones="$porPagina" />
        </x-listado.filtros>

        @if($esSecretaria)
            <section id="resumen-comunidades" class="gu-panel" aria-labelledby="resumen-comunidades-titulo">
                <div class="gu-panel-head">
                    <div>
                        <h2 id="resumen-comunidades-titulo" class="gu-heading h6 mb-1"><i class="bi bi-geo-alt me-2" aria-hidden="true"></i>Resumen por comunidad</h2>
                        <small class="text-muted">Respeta los filtros de búsqueda, sacramento y nivel.</small>
                    </div>
                </div>
                <div class="gu-panel-body">
                    @if($resumen->isEmpty())
                        <x-listado.vacio titulo="Sin comunidades que mostrar" texto="Ninguna comunidad tiene alumnos con estos filtros." icono="bi-geo-alt" />
                    @else
                        {{-- Datos de la gráfica: solo nombres de comunidad y cifras (JSON escapado; no se ejecuta). --}}
                        <script type="application/json" id="datos-comunidades">{!! json_encode($datosGrafica, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}</script>
                        <div id="alumnosComunidadChart" class="mb-4" aria-label="Alumnos inscritos por comunidad" style="min-height: 160px;"></div>
                        <table class="visually-hidden">
                            <caption>Alumnos inscritos por comunidad</caption>
                            <tbody>
                            @foreach($resumen as $fila)
                                <tr><th scope="row">{{ $fila['nombre'] }}</th><td>{{ $fila['total'] }}</td></tr>
                            @endforeach
                            </tbody>
                        </table>

                        <div class="gu-grid">
                            @foreach($resumen as $fila)
                                <article class="gu-user-card" data-comunidad="{{ $fila['id'] }}">
                                    <div class="gu-person">
                                        <span class="gu-avatar"><i class="bi bi-geo-alt-fill" aria-hidden="true"></i></span>
                                        <div class="gu-person-main">
                                            <h3 class="gu-name">{{ $fila['nombre'] }}</h3>
                                            <span class="gu-mail">{{ $fila['total'] }} {{ $fila['total'] === 1 ? 'alumno inscrito' : 'alumnos inscritos' }}</span>
                                        </div>
                                    </div>
                                    <div class="gu-info">
                                        <x-listado.dato icono="bi-mortarboard">Primera comunión: <strong>{{ $fila['primera_comunion'] }}</strong></x-listado.dato>
                                        <x-listado.dato icono="bi-award">Confirmación: <strong>{{ $fila['confirmacion'] }}</strong></x-listado.dato>
                                        <x-listado.dato icono="bi-question-circle">Nivel por confirmar: <strong>{{ $fila['por_confirmar'] }}</strong></x-listado.dato>
                                    </div>
                                    <div class="gu-card-actions">
                                        <a class="btn btn-sm btn-outline-primary" href="{{ route($ruta, $filtros + ['comunidad_id' => $fila['id']]) }}#lista-alumnos">
                                            <i class="bi bi-people me-1" aria-hidden="true"></i>Ver alumnos</a>
                                    </div>
                                </article>
                            @endforeach
                        </div>
                    @endif
                </div>
            </section>
        @endif

        <div id="lista-alumnos">
            <x-listado.resultados :titulo="$titulos[$seccion]" :total="$registros->total()" unidad="alumno" unidades="alumnos"
                                  ayuda="Ordenados por comunidad y después por nombre. Consulta de solo lectura.">
                @if($registros->isEmpty())
                    @if($hayFiltros)
                        <x-listado.vacio titulo="No encontramos alumnos con estos filtros" texto="Prueba con otro nombre o limpia los filtros." />
                    @elseif($totalPeriodo === 0)
                        <x-listado.vacio titulo="Aún no hay alumnos inscritos en este periodo" />
                    @else
                        <x-listado.vacio titulo="No hay alumnos en esta sección" texto="Selecciona otra tarjeta de resumen." />
                    @endif
                @else
                    <div class="gu-grid">
                        @foreach($registros as $alumno)
                            <x-listado.tarjeta :titulo="$nombreDe($alumno)" :subtitulo="$alumno->comunidad?->comunidad ?? 'Sin comunidad'" data-alumno="{{ $alumno->id }}">
                                <x-slot:insignias>
                                    @if($alumno->etiqueta_nivel !== null)
                                        <x-listado.insignia icono="bi-mortarboard">{{ $alumno->etiqueta_nivel }}</x-listado.insignia>
                                    @elseif($alumno->aviso_nivel === 'sin')
                                        <x-listado.insignia tono="gu-blocked" icono="bi-exclamation-triangle">Sin asignación de grupo</x-listado.insignia>
                                    @else
                                        <x-listado.insignia tono="gu-pending" icono="bi-question-circle">Nivel por confirmar</x-listado.insignia>
                                    @endif
                                </x-slot:insignias>
                                <x-slot:datos>
                                    <x-listado.dato icono="bi-collection">Grupo: <strong>{{ $alumno->grupos ? implode(', ', $alumno->grupos) : '—' }}</strong></x-listado.dato>
                                </x-slot:datos>
                            </x-listado.tarjeta>
                        @endforeach
                    </div>
                @endif
            </x-listado.resultados>
        </div>

        <div class="gu-pagination">{{ $registros->links() }}</div>
        <p class="gu-note mt-3"><i class="bi bi-info-circle me-1" aria-hidden="true"></i>Los indicadores superiores muestran los totales
            del periodo actual antes de aplicar filtros. «Nivel por confirmar»: el grupo del alumno tiene más de una asignación en el
            periodo.@if($esSecretaria) «Sin asignación de grupo válida»: su grupo no tiene en el periodo una asignación válida (con
            catequista y nivel) o el grupo fue eliminado.@endif</p>
    </div>

    @if($esSecretaria && $resumen->isNotEmpty())
        @vite(['resources/js/alumnos-comunidad.js'])
    @endif
@endsection
