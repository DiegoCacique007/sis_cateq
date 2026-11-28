@extends('layouts.app_parroquia')

@section('title', 'Inscripciones - Secretaría')
@section('header_title', 'Inscripciones')
@section('header_subtitle', 'Alumnos inscritos en los grupos del periodo actual.')

@php
    // Formato de «Gestión de usuarios» con los componentes resources/views/components/listado/*.
    // Siempre el periodo actual (se cambia con «Periodo actual»). Sin estado «Alta/Baja»: la columna no existe.
    $esSecretaria = auth()->check() && auth()->user()->role === 'secretaria';
@endphp

@section('header_actions')
    @if($esSecretaria)
        <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#modalCrear">
            <i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Nueva inscripción
        </button>
    @endif
@endsection

@section('content')

    @php
        $ruta = ($route_prefix ?? 'secretaria.').'inscripciones.index';
        $iconos = ['primera_comunion' => ['bi-mortarboard-fill', 'gu-green'], 'confirmacion' => ['bi-award-fill', 'gu-orange']];
        $tarjetas = ['todos' => ['Inscripciones del periodo actual', 'bi-card-checklist', 'gu-blue']];
        foreach ($sacramentos as $valor => $etiqueta) {
            $tarjetas[$valor] = [$etiqueta, ...($iconos[$valor] ?? ['bi-bookmark-fill', 'gu-green'])];
        }
        if ($esSecretaria) {
            $tarjetas['sin_asignacion'] = ['Sin asignación de grupo válida', 'bi-diagram-3-fill', 'gu-red'];
        }
        $hayFiltros = $search !== '' || $comunidadId || $grupoId || $nivel !== '';
        $nivelesSinSacramento = $niveles->whereNotIn('sacramento', array_keys(\App\Http\Controllers\Secretaria\AlumnoController::SACRAMENTOS));
    @endphp

    <div class="gu-wrap lst-wrap">
        <x-listado.resumen etiqueta="Secciones de inscripciones">
            @foreach($tarjetas as $clave => [$titulo, $icono, $color])
                <x-listado.tarjeta-resumen :href="route($ruta, ['seccion' => $clave])" :titulo="$titulo" :valor="$resumen[$clave] ?? 0"
                                           :icono="$icono" :color="$color" :activa="$seccion === $clave" />
            @endforeach
        </x-listado.resumen>

        <x-listado.filtros :action="route($ruta)" :limpiar="route($ruta, ['seccion' => $seccion])" :insignia="$tarjetas[$seccion][0]"
                           descripcion="Encuentra inscripciones del periodo actual por alumno, grupo, comunidad, nivel o sacramento.">
            <input type="hidden" name="seccion" value="{{ $seccion }}">
            <div class="col-12 col-lg-3">
                <label for="search" class="form-label small fw-semibold mb-1">Buscar alumno o grupo</label>
                <input id="search" name="search" type="search" maxlength="100" class="form-control" value="{{ $search }}"
                       placeholder="Nombre del alumno o del grupo...">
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
                <label for="grupo_id" class="form-label small fw-semibold mb-1">Grupo</label>
                <select id="grupo_id" name="grupo_id" class="form-select">
                    <option value="">Todos</option>
                    @foreach($grupos as $grupo)
                        <option value="{{ $grupo->id }}" @selected((int) $grupoId === (int) $grupo->id)>{{ $grupo->nombre }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-6 col-md-4 col-lg-1">
                <label for="nivel" class="form-label small fw-semibold mb-1">Nivel</label>
                <select id="nivel" name="nivel" class="form-select">
                    <option value="">Todos</option>
                    @foreach(\App\Http\Controllers\Secretaria\AlumnoController::SACRAMENTOS as $valor => $etiqueta)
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

        <x-listado.resultados :titulo="$tarjetas[$seccion][0]" :total="$registros->total()" icono="bi-card-checklist"
                              unidad="inscripción" unidades="inscripciones" encontrado="encontrada" encontrados="encontradas"
                              :ayuda="$esSecretaria ? 'Usa el botón del lápiz de una tarjeta para cambiar el alumno o el grupo.' : 'Consulta de solo lectura.'">
            @if($registros->isEmpty())
                @if($hayFiltros)
                    <x-listado.vacio icono="bi-card-checklist" titulo="No encontramos inscripciones con estos filtros" texto="Prueba con otro nombre o limpia los filtros." />
                @elseif(($resumen['todos'] ?? 0) === 0)
                    <x-listado.vacio icono="bi-card-checklist" titulo="Aún no hay inscripciones en este periodo" :texto="$esSecretaria ? 'Usa «Nueva inscripción» para inscribir al primer alumno.' : null" />
                @else
                    <x-listado.vacio icono="bi-card-checklist" titulo="No hay inscripciones en esta sección" texto="Selecciona otra tarjeta de resumen." />
                @endif
            @else
                <div class="gu-grid">
                    @foreach($registros as $registro)
                        @php
                            $nombreAlumno = $registro->alumno_nombre ?? 'Alumno no disponible';
                            $nombreGrupo = $registro->grupo?->nombre ?? $registro->grupo_nombre ?? 'Sin grupo';
                            $nivelActual = $registro->nivel_actual;
                            $avisoCalificaciones = match (true) {
                                $registro->calificaciones_count === 1 => ' Tiene 1 calificación registrada.',
                                $registro->calificaciones_count > 1 => ' Tiene '.$registro->calificaciones_count.' calificaciones registradas.',
                                default => '',
                            };
                        @endphp
                        <x-listado.tarjeta icono="bi-card-checklist" :titulo="$nombreAlumno" :subtitulo="$registro->alumno?->comunidad?->comunidad ?? 'Sin comunidad'"
                                           data-inscripcion="{{ $registro->id }}">
                            <x-slot:insignias>
                                @if($registro->grupo_eliminado)
                                    <x-listado.insignia tono="gu-blocked" icono="bi-x-octagon">Grupo eliminado</x-listado.insignia>
                                @elseif($registro->asignacion === 'nivel' && $nivelActual)
                                    <x-listado.insignia icono="bi-mortarboard">{{ \App\Support\Sacramentos::etiquetaNivel($nivelActual->sacramento, $nivelActual->nivel) }}</x-listado.insignia>
                                @elseif($registro->asignacion === 'ambigua')
                                    <x-listado.insignia tono="gu-pending" icono="bi-question-circle">Nivel por confirmar</x-listado.insignia>
                                @else
                                    <x-listado.insignia tono="gu-blocked" icono="bi-exclamation-triangle">Sin asignación de grupo</x-listado.insignia>
                                @endif
                            </x-slot:insignias>
                            <x-slot:datos>
                                <x-listado.dato icono="bi-collection">Grupo: <strong>{{ $nombreGrupo }}</strong></x-listado.dato>
                                <x-listado.dato icono="bi-calendar-plus">Fecha de inscripción: {{ $registro->created_at?->format('d/m/Y') ?? '—' }}</x-listado.dato>
                            </x-slot:datos>

                            @if($esSecretaria)
                                <button type="button" class="gu-card-edit" data-bs-toggle="modal" data-bs-target="#modalEditar{{ $registro->id }}"
                                        aria-label="Editar la inscripción de {{ $nombreAlumno }}" title="Editar"><i class="bi bi-pencil-fill" aria-hidden="true"></i></button>
                                <div class="gu-card-actions">
                                    <form method="POST" action="{{ route('secretaria.inscripciones.destroy', $registro->id) }}" class="js-confirm-form"
                                          data-confirm-title="¿Eliminar la inscripción?"
                                          data-confirm-text="Se eliminará la inscripción de {{ $nombreAlumno }} en el grupo {{ $nombreGrupo }}. Sus calificaciones de este periodo dejarán de mostrarse en el sistema.{{ $avisoCalificaciones }}"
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
        <p class="gu-note mt-3"><i class="bi bi-info-circle me-1" aria-hidden="true"></i>Se muestran las inscripciones del periodo
            actual; para ver otro periodo, cámbialo con «Periodo actual». Los indicadores superiores muestran los totales antes de
            aplicar filtros y pueden no sumar: un grupo con asignaciones de los dos sacramentos cuenta en ambos, y las inscripciones sin
            asignación de grupo válida no cuentan en ninguno.</p>
    </div>

    @if(auth()->check() && auth()->user()->role === 'secretaria')
    <div class="modal fade" id="modalCrear" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered modal-lg">
            <div class="modal-content border-0 shadow">
                <div class="modal-header">
                    <h5 class="modal-title fw-bold">Registrar inscripción</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>

                <form action="{{ route('secretaria.inscripciones.store') }}" method="POST">
                    @csrf

                    <div class="modal-body row g-3">
                        <div class="col-md-12">
                            <label class="form-label">Alumno</label>
                            <select name="alumno_id" class="form-select" required>
                                <option value="">Selecciona un alumno</option>
                                @foreach($alumnos as $alumno)
                                    <option value="{{ $alumno->id }}" {{ old('alumno_id') == $alumno->id ? 'selected' : '' }}>
                                        {{ $alumno->text ?? ($alumno->nombre . ' ' . $alumno->apellido_paterno . ' ' . ($alumno->apellido_materno ?? '')) }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">Grupo</label>
                            <select name="grupo_id" class="form-select" required>
                                <option value="">Selecciona un grupo</option>
                                @foreach($grupos as $grupo)
                                    <option value="{{ $grupo->id }}" {{ old('grupo_id') == $grupo->id ? 'selected' : '' }}>
                                        {{ $grupo->text ?? $grupo->nombre }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary rounded-pill px-4" data-bs-dismiss="modal">Cancelar</button>
                        <button class="btn btn-parroquia rounded-pill px-4">Guardar</button>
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
                        <h5 class="modal-title fw-bold">Editar inscripción</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>

                    <form action="{{ route('secretaria.inscripciones.update', $registro->id) }}" method="POST">
                        @csrf
                        @method('PUT')

                        <div class="modal-body row g-3">
                            <div class="col-md-12">
                                <label class="form-label">Alumno</label>
                                <select name="alumno_id" class="form-select" required>
                                    <option value="">Selecciona un alumno</option>
                                    @foreach($alumnos as $alumno)
                                        <option value="{{ $alumno->id }}" {{ old('alumno_id', $registro->alumno_id) == $alumno->id ? 'selected' : '' }}>
                                            {{ $alumno->text ?? ($alumno->nombre . ' ' . $alumno->apellido_paterno . ' ' . ($alumno->apellido_materno ?? '')) }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>

                            <div class="col-md-6">
                                <label class="form-label">Grupo</label>
                                <select name="grupo_id" class="form-select" required>
                                    <option value="">Selecciona un grupo</option>
                                    @foreach($grupos as $grupo)
                                        <option value="{{ $grupo->id }}" {{ old('grupo_id', $registro->grupo_id) == $grupo->id ? 'selected' : '' }}>
                                            {{ $grupo->text ?? $grupo->nombre }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                        </div>

                        <div class="modal-footer">
                            <button type="button" class="btn btn-secondary rounded-pill px-4" data-bs-dismiss="modal">Cancelar</button>
                            <button class="btn btn-parroquia rounded-pill px-4">Actualizar</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    @endforeach

    <x-listado.confirmaciones />
    @endif
@endsection
