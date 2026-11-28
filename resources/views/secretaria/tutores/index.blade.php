@extends('layouts.app_parroquia')

@section('title', 'Tutores - Secretaría')
@section('header_title', 'Tutores')
@section('header_subtitle', 'Responsables de los alumnos de catequesis.')

@php
    // Formato de «Gestión de usuarios» con los componentes resources/views/components/listado/*.
    // El teléfono del tutor es un dato personal: nunca se muestra en el listado; solo está en el modal de edición de Secretaría.
    $esSecretaria = auth()->check() && auth()->user()->role === 'secretaria';
@endphp

@section('header_actions')
    @if($esSecretaria)
        <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#modalCrear">
            <i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Nuevo tutor
        </button>
    @endif
@endsection

@section('content')
    @php
        $ruta = ($route_prefix ?? 'secretaria.').'tutores.index';
        $tarjetas = [
            'todos' => ['Todos los tutores', 'bi-person-hearts', 'gu-blue'],
            'inscritos' => ['De alumnos inscritos en el periodo actual', 'bi-person-check-fill', 'gu-green'],
            'sin_inscripcion' => ['De alumnos sin inscripción en el periodo actual', 'bi-person-dash-fill', 'gu-orange'],
            'sin_telefono' => ['Sin teléfono registrado', 'bi-telephone-x-fill', 'gu-red'],
        ];
        $hayFiltros = $search !== '' || $comunidadId;
    @endphp

    <div class="gu-wrap lst-wrap">
        <x-listado.resumen etiqueta="Secciones de tutores">
            @foreach($tarjetas as $clave => [$titulo, $icono, $color])
                <x-listado.tarjeta-resumen :href="route($ruta, ['seccion' => $clave])" :titulo="$titulo" :valor="$resumen[$clave] ?? 0"
                                           :icono="$icono" :color="$color" :activa="$seccion === $clave" />
            @endforeach
        </x-listado.resumen>

        <x-listado.filtros :action="route($ruta)" :limpiar="route($ruta, ['seccion' => $seccion])" :insignia="$tarjetas[$seccion][0]"
                           :descripcion="$esSecretaria ? 'Encuentra tutores por su nombre o teléfono, por el nombre del alumno o por comunidad.' : 'Encuentra tutores por su nombre, por el nombre del alumno o por comunidad.'">
            <input type="hidden" name="seccion" value="{{ $seccion }}">
            <div class="col-12 col-lg-6">
                <label for="search" class="form-label small fw-semibold mb-1">Buscar tutor o alumno</label>
                <input id="search" name="search" type="search" maxlength="100" class="form-control" value="{{ $search }}"
                       placeholder="{{ $esSecretaria ? 'Nombre del tutor o del alumno, o teléfono...' : 'Nombre del tutor o del alumno...' }}">
            </div>
            <div class="col-6 col-md-4 col-lg-2">
                <label for="comunidad_id" class="form-label small fw-semibold mb-1">Comunidad del alumno</label>
                <select id="comunidad_id" name="comunidad_id" class="form-select">
                    <option value="">Todas</option>
                    @foreach($comunidades as $comunidad)
                        <option value="{{ $comunidad->id }}" @selected((int) $comunidadId === (int) $comunidad->id)>{{ $comunidad->comunidad }}</option>
                    @endforeach
                </select>
            </div>
            <x-listado.por-pagina :valor="$perPage" />
        </x-listado.filtros>

        <x-listado.resultados :titulo="$tarjetas[$seccion][0]" :total="$registros->total()" icono="bi-person-hearts" unidad="tutor" unidades="tutores"
                              :ayuda="$esSecretaria ? 'Usa el botón del lápiz de una tarjeta para editar al tutor, incluido su teléfono.' : 'Consulta de solo lectura.'">
            @if($registros->isEmpty())
                @if($hayFiltros)
                    <x-listado.vacio icono="bi-person-hearts" titulo="No encontramos tutores con estos filtros" texto="Prueba con otro nombre o limpia los filtros." />
                @elseif(($resumen['todos'] ?? 0) === 0)
                    <x-listado.vacio icono="bi-person-hearts" titulo="Aún no hay tutores registrados" :texto="$esSecretaria ? 'Usa «Nuevo tutor» para registrar el primero.' : null" />
                @else
                    <x-listado.vacio icono="bi-person-hearts" titulo="No hay tutores en esta sección" texto="Selecciona otra tarjeta de resumen." />
                @endif
            @else
                <div class="gu-grid">
                    @foreach($registros as $registro)
                        @php
                            $nombreTutor = $registro->nombre_completo;
                            $nombreAlumno = $registro->alumno_nombre ?? 'Sin alumno';
                            $sinTelefono = trim((string) $registro->telefono) === '';
                        @endphp
                        <x-listado.tarjeta icono="bi-person-hearts" :titulo="$nombreTutor" :subtitulo="'Tutor de '.$nombreAlumno" data-tutor="{{ $registro->id }}">
                            <x-slot:insignias>
                                @if($registro->alumno_inscrito)
                                    <x-listado.insignia tono="gu-approved" icono="bi-check-circle">Alumno inscrito</x-listado.insignia>
                                @else
                                    <x-listado.insignia tono="gu-neutral" icono="bi-dash-circle">Alumno sin inscripción</x-listado.insignia>
                                @endif
                                @if($sinTelefono)
                                    <x-listado.insignia tono="gu-blocked" icono="bi-telephone-x">Sin teléfono</x-listado.insignia>
                                @endif
                            </x-slot:insignias>
                            <x-slot:datos>
                                <x-listado.dato icono="bi-geo-alt">Comunidad: <strong>{{ $registro->alumno?->comunidad?->comunidad ?? 'Sin comunidad' }}</strong></x-listado.dato>
                            </x-slot:datos>

                            @if($esSecretaria)
                                <button type="button" class="gu-card-edit" data-bs-toggle="modal" data-bs-target="#modalEditar{{ $registro->id }}"
                                        aria-label="Editar a {{ $nombreTutor }}" title="Editar"><i class="bi bi-pencil-fill" aria-hidden="true"></i></button>
                                <div class="gu-card-actions">
                                    <form method="POST" action="{{ route('secretaria.tutores.destroy', $registro->id) }}" class="js-confirm-form"
                                          data-confirm-title="¿Eliminar al tutor?"
                                          data-confirm-text="Se eliminará a {{ $nombreTutor }} como tutor de {{ $nombreAlumno }}. El alumno no se elimina."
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
            generales antes de aplicar filtros. Cada tutor está registrado para un alumno; el teléfono solo se consulta y edita desde el
            botón del lápiz.</p>
    </div>

    @if(auth()->check() && auth()->user()->role === 'secretaria')
    <div class="modal fade" id="modalCrear" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered modal-lg">
            <div class="modal-content border-0 shadow">
                <div class="modal-header">
                    <h5 class="modal-title fw-bold">Registrar tutor</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>

                <form action="{{ route('secretaria.tutores.store') }}" method="POST">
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
                                name="ap"
                                value="{{ old('ap') }}"
                                class="form-control"
                                required
                            >
                        </div>

                        <div class="col-md-4">
                            <label class="form-label">Apellido materno</label>
                            <input
                                type="text"
                                name="am"
                                value="{{ old('am') }}"
                                class="form-control"
                            >
                        </div>

                        <div class="col-md-4">
                            <label class="form-label">Teléfono</label>
                            <input
                                type="text"
                                name="telefono"
                                value="{{ old('telefono') }}"
                                class="form-control"
                                maxlength="20"
                            >
                        </div>

                        <div class="col-md-8">
                            <label class="form-label">Alumno asignado</label>
                            <select name="alumno_id" class="form-select" required>
                                <option value="">Selecciona un alumno</option>
                                @foreach($alumnos as $alumno)
                                    <option value="{{ $alumno->id }}" {{ old('alumno_id') == $alumno->id ? 'selected' : '' }}>
                                        {{ $alumno->text ?? ($alumno->nombre . ' ' . $alumno->apellido_paterno . ' ' . ($alumno->apellido_materno ?? '')) }}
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
                        <h5 class="modal-title fw-bold">Editar tutor</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>

                    <form action="{{ route('secretaria.tutores.update', $registro->id) }}" method="POST">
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
                                    name="ap"
                                    value="{{ old('ap', $registro->ap) }}"
                                    class="form-control"
                                    required
                                >
                            </div>

                            <div class="col-md-4">
                                <label class="form-label">Apellido materno</label>
                                <input
                                    type="text"
                                    name="am"
                                    value="{{ old('am', $registro->am) }}"
                                    class="form-control"
                                >
                            </div>

                            <div class="col-md-4">
                                <label class="form-label">Teléfono</label>
                                <input
                                    type="text"
                                    name="telefono"
                                    value="{{ old('telefono', $registro->telefono) }}"
                                    class="form-control"
                                    maxlength="20"
                                >
                            </div>

                            <div class="col-md-8">
                                <label class="form-label">Alumno asignado</label>
                                <select name="alumno_id" class="form-select" required>
                                    <option value="">Selecciona un alumno</option>
                                    @foreach($alumnos as $alumno)
                                        <option value="{{ $alumno->id }}" {{ old('alumno_id', $registro->alumno_id) == $alumno->id ? 'selected' : '' }}>
                                            {{ $alumno->text ?? ($alumno->nombre . ' ' . $alumno->apellido_paterno . ' ' . ($alumno->apellido_materno ?? '')) }}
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
    @endif
@endsection
