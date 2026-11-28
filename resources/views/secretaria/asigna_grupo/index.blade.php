@extends('layouts.app_parroquia')

@section('title', 'Asignar grupos - Secretaría')
@section('header_title', 'Asignar grupos')
@section('header_subtitle', 'Grupos del periodo actual con su comunidad, nivel y catequista.')

@section('header_actions')
    <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#modalCrear">
        <i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Nueva asignación
    </button>
@endsection

@section('content')
    @php
        $catequistasLista = $catequistas ?? $users ?? collect();
        // Formato de «Gestión de usuarios» con los componentes resources/views/components/listado/*. Solo Secretaría
        // tiene ruta a esta pantalla; siempre el periodo actual (se cambia con «Periodo actual»).
        $sacramentos = \App\Http\Controllers\Secretaria\AlumnoController::SACRAMENTOS;
        $ruta = 'secretaria.asigna_grupo.index';
        $tarjetas = [
            'todos' => ['Asignaciones del periodo', 'bi-diagram-3-fill', 'gu-blue'],
            'catequista_sin_acceso' => ['Catequista sin acceso', 'bi-person-x-fill', 'gu-red'],
            'varias' => ['Grupo con varias asignaciones', 'bi-intersect', 'gu-orange'],
            'sin_alumnos' => ['Sin alumnos inscritos', 'bi-people', 'gu-green'],
        ];
        $estadoCatequista = ['bloqueado' => 'bloqueado', 'pendiente' => 'pendiente'];
        $hayFiltros = $search !== '' || $comunidadId || $catequistaId || $nivel !== '';
    @endphp

    <div class="gu-wrap lst-wrap">
        <x-listado.resumen etiqueta="Secciones de asignaciones">
            @foreach($tarjetas as $clave => [$titulo, $icono, $color])
                <x-listado.tarjeta-resumen :href="route($ruta, ['seccion' => $clave])" :titulo="$titulo" :valor="$resumen[$clave] ?? 0"
                                           :icono="$icono" :color="$color" :activa="$seccion === $clave" />
            @endforeach
        </x-listado.resumen>

        <p class="gu-note mb-3" data-catequistas-sin-grupo>
            <i class="bi bi-person-exclamation me-1" aria-hidden="true"></i>{{ match (true) {
                $catequistasSinGrupo === 0 => 'Todos los catequistas aprobados tienen grupo en este periodo.',
                $catequistasSinGrupo === 1 => '1 catequista aprobado sin grupo en este periodo.',
                default => $catequistasSinGrupo.' catequistas aprobados sin grupo en este periodo.',
            } }}
        </p>

        <x-listado.filtros :action="route($ruta)" :limpiar="route($ruta, ['seccion' => $seccion])" :insignia="$tarjetas[$seccion][0]"
                           descripcion="Encuentra asignaciones del periodo actual por grupo, comunidad, nivel o catequista.">
            <input type="hidden" name="seccion" value="{{ $seccion }}">
            <div class="col-12 col-lg-3">
                <label for="search" class="form-label small fw-semibold mb-1">Buscar</label>
                <input id="search" name="search" type="search" maxlength="100" class="form-control" value="{{ $search }}"
                       placeholder="Grupo, comunidad, nivel o catequista...">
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
            <div class="col-6 col-md-4 col-lg-1">
                <label for="nivel" class="form-label small fw-semibold mb-1">Nivel</label>
                <select id="nivel" name="nivel" class="form-select">
                    <option value="">Todos</option>
                    @foreach($sacramentos as $valor => $etiqueta)
                        <optgroup label="{{ $etiqueta }}">
                            <option value="sacramento:{{ $valor }}" @selected($nivel === 'sacramento:'.$valor)>{{ $etiqueta }} (todos los niveles)</option>
                            @foreach($nivelesFiltro->where('sacramento', $valor) as $opcion)
                                <option value="nivel:{{ $opcion->id }}" @selected($nivel === 'nivel:'.$opcion->id)>{{ $opcion->nivel }}</option>
                            @endforeach
                        </optgroup>
                    @endforeach
                    @if($nivelesFiltro->whereNotIn('sacramento', array_keys($sacramentos))->isNotEmpty())
                        <optgroup label="Sin sacramento">
                            @foreach($nivelesFiltro->whereNotIn('sacramento', array_keys($sacramentos)) as $opcion)
                                <option value="nivel:{{ $opcion->id }}" @selected($nivel === 'nivel:'.$opcion->id)>{{ $opcion->nivel }}</option>
                            @endforeach
                        </optgroup>
                    @endif
                </select>
            </div>
            <div class="col-6 col-md-4 col-lg-2">
                <label for="catequista_id" class="form-label small fw-semibold mb-1">Catequista</label>
                <select id="catequista_id" name="catequista_id" class="form-select">
                    <option value="">Todos</option>
                    @foreach($catequistasFiltro as $opcion)
                        @php
                            $aviso = $opcion->role !== 'catequista' ? 'sin rol de catequista'
                                : ($opcion->status !== 'aprobado' ? ($estadoCatequista[$opcion->status] ?? 'sin aprobar') : null);
                        @endphp
                        <option value="{{ $opcion->id }}" @selected((int) $catequistaId === (int) $opcion->id)>{{ $opcion->name }}{{ $aviso ? ' ('.$aviso.')' : '' }}</option>
                    @endforeach
                </select>
            </div>
            <x-listado.por-pagina :valor="$perPage" />
        </x-listado.filtros>

        <x-listado.resultados :titulo="$tarjetas[$seccion][0]" :total="$registros->total()" icono="bi-diagram-3"
                              unidad="asignación" unidades="asignaciones" encontrado="encontrada" encontrados="encontradas"
                              ayuda="Usa el botón del lápiz de una tarjeta para cambiar el catequista, el nivel o el grupo.">
            @if($registros->isEmpty())
                @if($hayFiltros)
                    <x-listado.vacio icono="bi-diagram-3" titulo="No encontramos asignaciones con estos filtros" texto="Prueba con otro nombre o limpia los filtros." />
                @elseif(($resumen['todos'] ?? 0) === 0)
                    <x-listado.vacio icono="bi-diagram-3" titulo="Aún no hay asignaciones en este periodo" texto="Usa «Nueva asignación» para asignar el primer grupo." />
                @else
                    <x-listado.vacio icono="bi-diagram-3" titulo="No hay asignaciones en esta sección" texto="Selecciona otra tarjeta de resumen." />
                @endif
            @else
                <div class="gu-grid">
                    @foreach($registros as $registro)
                        @php
                            $grupo = $registro->grupo_nombre ?? 'Sin grupo';
                            $comunidadNombre = $registro->comunidad_nombre ?? 'Sin comunidad';
                            $catequistaNombre = $registro->catequista_nombre;
                            $sacramento = $sacramentos[$registro->nivel_sacramento] ?? null;
                            $textoEliminar = 'Se eliminará la asignación del grupo '.$grupo.' ('.$comunidadNombre.') '
                                .($catequistaNombre !== null ? 'con '.$catequistaNombre : 'sin catequista').'.'
                                .match (true) {
                                    $registro->alumnos_count === 1 => ' El alumno inscrito y sus calificaciones dejarán de mostrarse en Evaluaciones y Boletas, y el catequista dejará de ver el grupo, mientras no tenga otra asignación válida.',
                                    $registro->alumnos_count > 1 => ' Los '.$registro->alumnos_count.' alumnos inscritos y sus calificaciones dejarán de mostrarse en Evaluaciones y Boletas, y el catequista dejará de ver el grupo, mientras no tenga otra asignación válida.',
                                    default => '',
                                }
                                .match (true) {
                                    $registro->calificaciones_count === 1 => ' Tiene 1 calificación registrada.',
                                    $registro->calificaciones_count > 1 => ' Tiene '.$registro->calificaciones_count.' calificaciones registradas.',
                                    default => '',
                                };
                        @endphp
                        <x-listado.tarjeta icono="bi-diagram-3" :titulo="$grupo" :subtitulo="$comunidadNombre" data-asignacion="{{ $registro->id }}">
                            <x-slot:insignias>
                                @if($registro->nivel_id === null || $registro->nivel_nombre === null)
                                    <x-listado.insignia tono="gu-blocked" icono="bi-exclamation-triangle">Sin nivel</x-listado.insignia>
                                @elseif($registro->nivel_eliminado)
                                    <x-listado.insignia tono="gu-blocked" icono="bi-x-octagon">Nivel eliminado</x-listado.insignia>
                                @elseif($sacramento)
                                    <x-listado.insignia icono="bi-mortarboard">{{ \App\Support\Sacramentos::etiquetaNivel($registro->nivel_sacramento, $registro->nivel_nombre) }}</x-listado.insignia>
                                @else
                                    <x-listado.insignia tono="gu-neutral" icono="bi-layers">{{ $registro->nivel_nombre }} (sin sacramento)</x-listado.insignia>
                                @endif
                                @if($registro->aviso_catequista)
                                    <x-listado.insignia :tono="$registro->aviso_catequista === 'Cuenta del catequista pendiente' ? 'gu-pending' : 'gu-blocked'"
                                                        icono="bi-person-x">{{ $registro->aviso_catequista }}</x-listado.insignia>
                                @endif
                                @if($registro->grupo_repetido)
                                    <x-listado.insignia tono="gu-pending" icono="bi-intersect">Grupo con varias asignaciones</x-listado.insignia>
                                @endif
                            </x-slot:insignias>
                            <x-slot:datos>
                                <x-listado.dato icono="bi-person-badge">Catequista: <strong>{{ $catequistaNombre ?? '—' }}</strong></x-listado.dato>
                                <x-listado.dato icono="bi-people">Alumnos inscritos: <strong>{{ $registro->alumnos_count }}</strong></x-listado.dato>
                            </x-slot:datos>

                            <button type="button" class="gu-card-edit" data-bs-toggle="modal" data-bs-target="#modalEditar{{ $registro->id }}"
                                    aria-label="Editar la asignación del grupo {{ $grupo }}" title="Editar"><i class="bi bi-pencil-fill" aria-hidden="true"></i></button>
                            <div class="gu-card-actions">
                                <form method="POST" action="{{ route('secretaria.asigna_grupo.destroy', $registro->id) }}" class="js-confirm-form"
                                      data-confirm-title="¿Eliminar la asignación?" data-confirm-text="{{ $textoEliminar }}"
                                      data-confirm-button="Eliminar" data-confirm-danger="1">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-sm btn-outline-danger"><i class="bi bi-trash me-1" aria-hidden="true"></i>Eliminar</button>
                                </form>
                            </div>
                        </x-listado.tarjeta>
                    @endforeach
                </div>
            @endif
        </x-listado.resultados>

        <div class="gu-pagination">{{ $registros->links() }}</div>
        <p class="gu-note mt-3"><i class="bi bi-info-circle me-1" aria-hidden="true"></i>Se muestran las asignaciones del periodo
            actual; para ver otro periodo, cámbialo con «Periodo actual». Los indicadores superiores muestran los totales antes de
            aplicar filtros. «Catequista sin acceso»: sin catequista, o con una cuenta bloqueada, pendiente o sin rol de catequista.
            «Grupo con varias asignaciones»: el nivel de sus alumnos queda por confirmar.</p>
    </div>

    <div class="modal fade" id="modalCrear" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered modal-lg">
            <div class="modal-content border-0 shadow">
                <div class="modal-header">
                    <h5 class="modal-title fw-bold">Nueva asignación</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>

                <form action="{{ route('secretaria.asigna_grupo.store') }}" method="POST">
                    @csrf

                    <input type="hidden" name="periodo_id" value="{{ session('periodo_activo_id') }}">

                    <div class="modal-body row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Comunidad</label>
                            <select name="comunidad_id" class="form-select" required>
                                <option value="">Selecciona una comunidad</option>
                                @foreach($comunidades as $comunidad)
                                    <option value="{{ $comunidad->id }}" {{ old('comunidad_id') == $comunidad->id ? 'selected' : '' }}>
                                        {{ $comunidad->text ?? $comunidad->comunidad }}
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

                        <div class="col-md-6">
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

                        <div class="col-md-6">
                            <label class="form-label">Catequista responsable</label>
                            <select name="catequista_id" class="form-select" required>
                                <option value="">Selecciona un catequista</option>
                                @foreach($catequistasLista as $catequista)
                                    <option value="{{ $catequista->id }}" {{ old('catequista_id') == $catequista->id ? 'selected' : '' }}>
                                        {{ $catequista->text ?? $catequista->name }}
                                    </option>
                                @endforeach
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
            <div class="modal-dialog modal-dialog-centered modal-lg">
                <div class="modal-content border-0 shadow">
                    <div class="modal-header">
                        <h5 class="modal-title fw-bold">Editar asignación</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>

                    {{-- Si la asignación tiene alumnos inscritos, guardar pide confirmación (los números solo van en data-*). --}}
                    <form action="{{ route('secretaria.asigna_grupo.update', $registro->id) }}" method="POST"
                          @if($registro->alumnos_count > 0)
                              class="js-confirm-form" data-confirm-title="¿Guardar los cambios de la asignación?"
                              data-confirm-text="{{ $registro->alumnos_count === 1
                                  ? 'Cambiar el grupo o el nivel puede hacer que el alumno inscrito y sus calificaciones dejen de mostrarse. Cambiar solo el catequista lo conserva.'
                                  : 'Cambiar el grupo o el nivel puede hacer que los '.$registro->alumnos_count.' alumnos inscritos y sus calificaciones dejen de mostrarse. Cambiar solo el catequista los conserva.' }}"
                              data-confirm-button="Guardar"
                          @endif>
                        @csrf
                        @method('PUT')

                        <input type="hidden" name="periodo_id"
                               value="{{ session('periodo_activo_id') ?? $registro->periodo_id }}">

                        <div class="modal-body row g-3">
                            <div class="col-md-6">
                                <label class="form-label">Comunidad</label>
                                <select name="comunidad_id" class="form-select" required>
                                    @foreach($comunidades as $comunidad)
                                        <option value="{{ $comunidad->id }}" {{ old('comunidad_id', $registro->comunidad_id) == $comunidad->id ? 'selected' : '' }}>
                                            {{ $comunidad->text ?? $comunidad->comunidad }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>

                            <div class="col-md-6">
                                <label class="form-label">Grupo</label>
                                <select name="grupo_id" class="form-select" required>
                                    @foreach($grupos as $grupo)
                                        <option value="{{ $grupo->id }}" {{ old('grupo_id', $registro->grupo_id) == $grupo->id ? 'selected' : '' }}>
                                            {{ $grupo->text ?? $grupo->nombre }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>

                            <div class="col-md-6">
                                <label class="form-label">Nivel</label>
                                <select name="nivel_id" class="form-select" required>
                                    @foreach($niveles as $nivel)
                                        <option value="{{ $nivel->id }}" {{ old('nivel_id', $registro->nivel_id) == $nivel->id ? 'selected' : '' }}>
                                            {{ $nivel->text ?? $nivel->nivel }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>

                            <div class="col-md-6">
                                <label class="form-label">Catequista responsable</label>
                                <select name="catequista_id" class="form-select" required>
                                    @foreach($catequistasLista as $catequista)
                                        <option value="{{ $catequista->id }}" {{ old('catequista_id', $registro->catequista_id) == $catequista->id ? 'selected' : '' }}>
                                            {{ $catequista->text ?? $catequista->name }}
                                        </option>
                                    @endforeach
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
@endsection
