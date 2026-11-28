@extends('layouts.app_parroquia')

@section('title', 'Alumnos - Secretaría')
@section('header_title', 'Alumnos')
@section('header_subtitle', 'Registro, búsqueda e inscripción de los alumnos de catequesis.')

@php
    // Formato de «Gestión de usuarios» con los componentes resources/views/components/listado/*.
    $esSecretaria = auth()->check() && auth()->user()->role === 'secretaria';
@endphp

@section('header_actions')
    @if($esSecretaria)
        <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#modalCrear">
            <i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Nuevo alumno
        </button>
    @endif
@endsection

@section('content')
    @php
        $ruta = ($route_prefix ?? 'secretaria.').'alumnos.index';
        $tarjetas = [
            'todos' => ['Todos los alumnos', 'bi-people-fill', 'gu-blue'],
            'inscritos' => ['Inscritos en el periodo actual', 'bi-person-check-fill', 'gu-green'],
            'sin_inscripcion' => ['Sin inscripción en el periodo actual', 'bi-person-dash-fill', 'gu-orange'],
            'sin_asignacion' => ['Inscritos sin asignación de grupo', 'bi-diagram-3-fill', 'gu-red'],
        ];
        $nombreDe = fn ($a) => trim(preg_replace('/\s+/u', ' ', "{$a->nombre} {$a->apellido_paterno} {$a->apellido_materno}"));
        $hayFiltros = $search !== '' || $comunidadId || $nivel !== '';
        $nivelesSinSacramento = $niveles->whereNotIn('sacramento', array_keys($sacramentos));
    @endphp

    <div class="gu-wrap lst-wrap">
        <x-listado.resumen etiqueta="Secciones de alumnos">
            @foreach($tarjetas as $clave => [$titulo, $icono, $color])
                <x-listado.tarjeta-resumen :href="route($ruta, ['seccion' => $clave])" :titulo="$titulo" :valor="$resumen[$clave] ?? 0"
                                           :icono="$icono" :color="$color" :activa="$seccion === $clave" />
            @endforeach
        </x-listado.resumen>

        <x-listado.filtros :action="route($ruta)" :limpiar="route($ruta, ['seccion' => $seccion])" :insignia="$tarjetas[$seccion][0]"
                           descripcion="Encuentra alumnos por nombre, comunidad, nivel o sacramento.">
            <input type="hidden" name="seccion" value="{{ $seccion }}">
            <div class="col-12 col-lg-4">
                <label for="search" class="form-label small fw-semibold mb-1">Buscar alumno</label>
                <input id="search" name="search" type="search" maxlength="100" class="form-control"
                       value="{{ $search }}" placeholder="Nombre, apellido o comunidad...">
            </div>
            <div class="col-6 col-md-4 col-lg-2">
                <label for="comunidad_id" class="form-label small fw-semibold mb-1">Comunidad</label>
                <select id="comunidad_id" name="comunidad_id" class="form-select">
                    <option value="">Todas</option>
                    @foreach($comunidades as $comunidad)
                        <option value="{{ $comunidad->id }}" @selected((int) $comunidadId === (int) $comunidad->id)>{{ $comunidad->comunidad }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-6 col-md-4 col-lg-2">
                <label for="nivel" class="form-label small fw-semibold mb-1">Nivel o sacramento</label>
                <select id="nivel" name="nivel" class="form-select">
                    <option value="">Todos</option>
                    @foreach($sacramentos as $valor => $etiqueta)
                        <optgroup label="{{ $etiqueta }}">
                            <option value="sacramento:{{ $valor }}" @selected($nivel === 'sacramento:'.$valor)>{{ $etiqueta }} (todos los niveles)</option>
                            @foreach($niveles->where('sacramento', $valor) as $opcion)
                                <option value="nivel:{{ $opcion->id }}" @selected($nivel === 'nivel:'.$opcion->id)>{{ $opcion->nivel }}</option>
                            @endforeach
                        </optgroup>
                    @endforeach
                    @if($nivelesSinSacramento->isNotEmpty())
                        <optgroup label="Sin sacramento">
                            @foreach($nivelesSinSacramento as $opcion)
                                <option value="nivel:{{ $opcion->id }}" @selected($nivel === 'nivel:'.$opcion->id)>{{ $opcion->nivel }}</option>
                            @endforeach
                        </optgroup>
                    @endif
                </select>
            </div>
            <x-listado.por-pagina :valor="$perPage" />
        </x-listado.filtros>

        <x-listado.resultados :titulo="$tarjetas[$seccion][0]" :total="$registros->total()" unidad="alumno" unidades="alumnos"
                              :ayuda="$esSecretaria ? 'Usa el botón del lápiz de una tarjeta para editar al alumno.' : 'Consulta de solo lectura.'">
            @if($registros->isEmpty())
                @if($hayFiltros)
                    <x-listado.vacio titulo="No encontramos alumnos con estos filtros" texto="Prueba con otro nombre o limpia los filtros." />
                @elseif(($resumen['todos'] ?? 0) === 0)
                    <x-listado.vacio titulo="Aún no hay alumnos registrados" :texto="$esSecretaria ? 'Usa «Nuevo alumno» para registrar el primero.' : null" />
                @else
                    <x-listado.vacio titulo="No hay alumnos en esta sección" texto="Selecciona otra tarjeta de resumen." />
                @endif
            @else
                <div class="gu-grid">
                    @foreach($registros as $registro)
                        @php
                            $nombreCompleto = $nombreDe($registro);
                            $nivelActual = $registro->nivel_periodo;
                        @endphp
                        <x-listado.tarjeta :titulo="$nombreCompleto" :subtitulo="$registro->comunidad_nombre ?? 'Sin comunidad'" data-alumno="{{ $registro->id }}">
                            <x-slot:insignias>
                                @if($registro->inscrito_periodo)
                                    @if($nivelActual)
                                        <x-listado.insignia icono="bi-mortarboard">{{ \App\Support\Sacramentos::etiquetaNivel($nivelActual->sacramento, $nivelActual->nivel) }}</x-listado.insignia>
                                    @else
                                        <x-listado.insignia tono="gu-pending" icono="bi-question-circle">Nivel por confirmar</x-listado.insignia>
                                    @endif
                                    <x-listado.insignia tono="gu-approved" icono="bi-check-circle">Inscrito</x-listado.insignia>
                                @else
                                    <x-listado.insignia tono="gu-neutral" icono="bi-dash-circle">Sin inscripción</x-listado.insignia>
                                @endif
                            </x-slot:insignias>
                            <x-slot:datos>
                                <x-listado.dato icono="bi-collection">Grupo actual: <strong>{{ $registro->grupos_periodo ? implode(', ', $registro->grupos_periodo) : '—' }}</strong></x-listado.dato>
                                <x-listado.dato icono="bi-calendar-plus">Registro: {{ $registro->created_at?->format('d/m/Y') ?? '—' }}</x-listado.dato>
                            </x-slot:datos>

                            @if($esSecretaria)
                                <button type="button" class="gu-card-edit" data-bs-toggle="modal" data-bs-target="#modalEditar{{ $registro->id }}"
                                        aria-label="Editar a {{ $nombreCompleto }}" title="Editar"><i class="bi bi-pencil-fill" aria-hidden="true"></i></button>
                                <div class="gu-card-actions">
                                    <form method="POST" action="{{ route('secretaria.alumnos.destroy', $registro->id) }}" class="js-confirm-form"
                                          data-confirm-title="¿Eliminar al alumno?"
                                          data-confirm-text="Se eliminará a {{ $nombreCompleto }}. Sus inscripciones y calificaciones dejarán de mostrarse en el sistema."
                                          data-confirm-button="Eliminar" data-confirm-danger="1">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-sm btn-outline-danger"><i class="bi bi-trash me-1" aria-hidden="true"></i>Eliminar</button>
                                    </form>
                                </div>
                            @endif
                        </x-listado.tarjeta>
                    @endforeach
                </div>
            @endif
        </x-listado.resultados>

        <div class="gu-pagination">{{ $registros->links() }}</div>
        <p class="gu-note mt-3"><i class="bi bi-info-circle me-1" aria-hidden="true"></i>Los indicadores superiores muestran los totales
            generales antes de aplicar filtros. «Inscritos sin asignación de grupo»: su grupo no tiene en el periodo una asignación
            válida (con catequista y nivel) o el grupo fue eliminado; necesitan una para poder evaluarse.</p>
    </div>

    @if(auth()->check() && auth()->user()->role === 'secretaria')
    <div class="modal fade" id="modalCrear" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered modal-lg">
            <div class="modal-content border-0 shadow">
                <div class="modal-header">
                    <h5 class="modal-title fw-bold">Registrar alumno</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>

                <form action="{{ route('secretaria.alumnos.store') }}" method="POST">
                    @csrf

                    <div class="modal-body row g-3">
                        <div class="col-md-4">
                            <label class="form-label">Nombre(s)</label>
                            <input
                                type="text"
                                name="nombre"
                                value="{{ old('nombre') }}"
                                class="form-control"
                                required
                            >
                        </div>

                        <div class="col-md-4">
                            <label class="form-label">Apellido paterno</label>
                            <input
                                type="text"
                                name="apellido_paterno"
                                value="{{ old('apellido_paterno') }}"
                                class="form-control"
                                required
                            >
                        </div>

                        <div class="col-md-4">
                            <label class="form-label">Apellido materno</label>
                            <input
                                type="text"
                                name="apellido_materno"
                                value="{{ old('apellido_materno') }}"
                                class="form-control"
                            >
                        </div>

                        <div class="col-md-8">
                            <label class="form-label">Comunidad</label>
                            <select name="comunidad_id" class="form-select" required>
                                <option value="">Selecciona una comunidad</option>
                                @foreach($comunidades as $comunidad)
                                    <option value="{{ $comunidad->id }}" {{ old('comunidad_id') == $comunidad->id ? 'selected' : '' }}>
                                        {{ $comunidad->comunidad ?? $comunidad->text }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div class="col-md-4">
                            <label class="form-label">Fecha de nacimiento</label>
                            <input
                                type="date"
                                name="fecha_nacimiento"
                                value="{{ old('fecha_nacimiento') }}"
                                class="form-control"
                                min="{{ now()->subYears(15)->format('Y-m-d') }}"
                                max="{{ now()->subYears()->endOfYear()->format('Y-m-d') }}"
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
                        <h5 class="modal-title fw-bold">Editar alumno</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>

                    <form action="{{ route('secretaria.alumnos.update', $registro->id) }}" method="POST">
                        @csrf
                        @method('PUT')

                        <div class="modal-body row g-3">
                            <div class="col-md-4">
                                <label class="form-label">Nombre(s)</label>
                                <input
                                    type="text"
                                    name="nombre"
                                    value="{{ old('nombre', $registro->nombre) }}"
                                    class="form-control"
                                    required
                                >
                            </div>

                            <div class="col-md-4">
                                <label class="form-label">Apellido paterno</label>
                                <input
                                    type="text"
                                    name="apellido_paterno"
                                    value="{{ old('apellido_paterno', $registro->apellido_paterno) }}"
                                    class="form-control"
                                    required
                                >
                            </div>

                            <div class="col-md-4">
                                <label class="form-label">Apellido materno</label>
                                <input
                                    type="text"
                                    name="apellido_materno"
                                    value="{{ old('apellido_materno', $registro->apellido_materno) }}"
                                    class="form-control"
                                >
                            </div>

                            <div class="col-md-8">
                                <label class="form-label">Comunidad</label>
                                <select name="comunidad_id" class="form-select" required>
                                    <option value="">Selecciona una comunidad</option>
                                    @foreach($comunidades as $comunidad)
                                        <option value="{{ $comunidad->id }}" {{ old('comunidad_id', $registro->comunidad_id) == $comunidad->id ? 'selected' : '' }}>
                                            {{ $comunidad->comunidad ?? $comunidad->text }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>

                            <div class="col-md-4">
                                <label class="form-label">Fecha de nacimiento</label>
                                <input
                                    type="date"
                                    name="fecha_nacimiento"
                                    value="{{ old('fecha_nacimiento', $registro->fecha_nacimiento ? \Carbon\Carbon::parse($registro->fecha_nacimiento)->format('Y-m-d') : '') }}"
                                    class="form-control"
                                    min="{{ now()->subYears(15)->format('Y-m-d') }}"
                                    max="{{ now()->subYears()->endOfYear()->format('Y-m-d') }}"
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
