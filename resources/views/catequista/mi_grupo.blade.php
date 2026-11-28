@extends('layouts.app_parroquia')

@section('title', 'Mi Grupo | La Asunción de María')
@section('header_title', 'Mi Grupo Asignado')
@section('header_subtitle', 'Consulta tus grupos, alumnos inscritos y documentos de asistencia.')

@section('content')
    @php
        // Los datos y permisos siguen siendo los que entrega el controlador de Catequista.
        $rutaMiGrupo = route('catequista.mi_grupo');
        $buscarEntrada = request()->query('buscar', '');
        $buscar = is_string($buscarEntrada) ? mb_substr(trim($buscarEntrada), 0, 100) : '';
        $totalAlumnos = $asignacion ? $alumnos->count() : 0;
    @endphp

    <style>
        /* Tipografía proporcional en los cuatro bloques superiores. */
        #mgMiGrupo .gu-stat .gu-stat-info {
            min-width: 0;
            flex: 1 1 auto;
        }
        #mgMiGrupo .gu-stat .gu-stat-title {
            font-size: .82rem;
            line-height: 1.3;
            font-weight: 600;
        }
        #mgMiGrupo .gu-stat .gu-stat-value {
            display: block;
            font-size: 1.08rem;
            line-height: 1.35;
            font-weight: 700;
            letter-spacing: 0;
            overflow-wrap: anywhere;
        }

        /* Solo detalles específicos de Mi Grupo; las tarjetas y paneles usan x-listado.* */
        #mgMiGrupo .mg-pdf-link {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: .5rem;
            border: 1px solid #e5a5ae;
            border-radius: .65rem;
            background: #fff;
            color: #ba3546;
            padding: .6rem 1rem;
            font-size: .85rem;
            font-weight: 700;
            text-decoration: none;
            transition: background .15s ease, border-color .15s ease;
        }
        #mgMiGrupo .mg-pdf-link:hover,
        #mgMiGrupo .mg-pdf-link:focus-visible {
            background: #fff3f4;
            border-color: #cb4757;
            color: #a92a39;
        }
        #mgMiGrupo .mg-result-toolbar {
            display: flex;
            align-items: center;
            justify-content: flex-end;
            flex-wrap: wrap;
            gap: .8rem;
            margin-bottom: 1rem;
        }
        #mgMiGrupo .mg-visible-count { color: #64748b; font-size: .85rem; }
        #mgMiGrupo [data-mg-student][hidden],
        #mgMiGrupo .mg-search-empty[hidden] { display: none !important; }
    </style>

    <div class="gu-wrap lst-wrap" id="mgMiGrupo">
        {{-- Los cuatro indicadores usan los datos de la asignación activa. --}}
        @if($asignacion)
            <x-listado.resumen etiqueta="Resumen de mi grupo">
                <div class="gu-stat gu-blue">
                    <span class="gu-stat-icon"><i class="bi bi-geo-alt-fill" aria-hidden="true"></i></span>
                    <span class="gu-stat-info">
                        <span class="gu-stat-title">Comunidad catequética</span>
                        <strong class="gu-stat-value">{{ $asignacion->comunidad }}</strong>
                    </span>
                </div>
                <div class="gu-stat gu-orange">
                    <span class="gu-stat-icon"><i class="bi bi-collection-fill" aria-hidden="true"></i></span>
                    <span class="gu-stat-info">
                        <span class="gu-stat-title">Grupo asignado</span>
                        <strong class="gu-stat-value">{{ $asignacion->grupo }}</strong>
                    </span>
                </div>
                <div class="gu-stat gu-green">
                    <span class="gu-stat-icon"><i class="bi bi-layers-fill" aria-hidden="true"></i></span>
                    <span class="gu-stat-info">
                        <span class="gu-stat-title">Nivel de catequesis</span>
                        <strong class="gu-stat-value">{{ $asignacion->nivel }}</strong>
                    </span>
                </div>
                <div class="gu-stat gu-red">
                    <span class="gu-stat-icon"><i class="bi bi-people-fill" aria-hidden="true"></i></span>
                    <span class="gu-stat-info">
                        <span class="gu-stat-title">Alumnos inscritos</span>
                        <strong class="gu-stat-value">{{ number_format($totalAlumnos) }}</strong>
                    </span>
                </div>
            </x-listado.resumen>
        @endif

        {{-- Mismo panel de filtros utilizado en los otros módulos. --}}
        @if($asignaciones->count() > 1 || $asignacion)
            <x-listado.filtros
                :action="$rutaMiGrupo"
                :limpiar="route('catequista.mi_grupo', $asignacion ? ['asignacion_id' => $asignacion->asignacion_id] : [])"
                :insignia="$asignacion ? 'Mi grupo asignado' : 'Seleccionar grupo'"
                descripcion="Elige una asignación y encuentra alumnos por nombre. La búsqueda solo consulta los alumnos de tu grupo.">

                @if($asignaciones->count() > 1)
                    <div class="col-12 col-lg-6">
                        <label for="mgGroupSelect" class="form-label small fw-semibold mb-1">Grupo asignado</label>
                        <select id="mgGroupSelect" name="asignacion_id" class="form-select">
                            <option value="" @selected(!$asignacion)>Selecciona un grupo...</option>
                            @foreach($asignaciones as $asig)
                                <option value="{{ $asig->asignacion_id }}"
                                    @selected((int) $asignacionId === (int) $asig->asignacion_id)>
                                    {{ $asig->texto_asignacion }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                @elseif($asignacion)
                    <input type="hidden" name="asignacion_id" value="{{ $asignacion->asignacion_id }}">
                @endif

                @if($asignacion)
                    <div class="col-12 {{ $asignaciones->count() > 1 ? 'col-lg-6' : 'col-lg-8' }}">
                        <label for="mgBuscarAlumno" class="form-label small fw-semibold mb-1">Buscar alumno</label>
                        <input id="mgBuscarAlumno"
                               name="buscar"
                               type="search"
                               maxlength="100"
                               class="form-control"
                               autocomplete="off"
                               value="{{ $buscar }}"
                               placeholder="Escribe el nombre del alumno..."
                               aria-controls="mgStudentGrid">
                    </div>
                @endif
            </x-listado.filtros>
        @endif

        @if($asignacion)
            <div class="mg-result-toolbar">
                <span class="mg-visible-count" aria-live="polite">
                    <i class="bi bi-people me-1" aria-hidden="true"></i>
                    <span id="mgVisibleCount">{{ $totalAlumnos }}</span> de {{ $totalAlumnos }} alumnos
                </span>
                <a class="mg-pdf-link"
                   href="{{ route('catequista.asistencia.pdf', ['asignacion_id' => $asignacion->asignacion_id]) }}">
                    <i class="bi bi-file-earmark-pdf" aria-hidden="true"></i>
                    Descargar PDF de asistencia
                </a>
            </div>

            <x-listado.resultados
                titulo="Lista de alumnos y asistencia"
                :total="$totalAlumnos"
                unidad="alumno"
                unidades="alumnos"
                ayuda="Consulta los alumnos inscritos en la asignación seleccionada. La búsqueda se realiza dentro de esta lista.">

                @if($alumnos->isEmpty())
                    <x-listado.vacio
                        titulo="No hay alumnos inscritos"
                        texto="En este momento no aparecen alumnos vinculados al grupo seleccionado." />
                @else
                    <div class="gu-grid" id="mgStudentGrid">
                        @foreach($alumnos as $index => $alumno)
                            <x-listado.tarjeta
                                :titulo="$alumno->alumno"
                                :subtitulo="'Alumno '.($index + 1).' de la lista'"
                                data-mg-student="1"
                                data-search="{{ $alumno->alumno }}">
                                <x-slot:insignias>
                                    <x-listado.insignia icono="bi-person-check">
                                        Alumno inscrito
                                    </x-listado.insignia>
                                    <x-listado.insignia tono="gu-approved" icono="bi-check-circle">
                                        En tu grupo
                                    </x-listado.insignia>
                                </x-slot:insignias>
                                <x-slot:datos>
                                    <x-listado.dato icono="bi-collection">
                                        Grupo: <strong>{{ $asignacion->grupo }}</strong>
                                    </x-listado.dato>
                                    <x-listado.dato icono="bi-layers">
                                        Nivel: <strong>{{ $asignacion->nivel }}</strong>
                                    </x-listado.dato>
                                </x-slot:datos>
                            </x-listado.tarjeta>
                        @endforeach
                    </div>

                    <div class="mg-search-empty mt-3" id="mgNoSearchResults" hidden>
                        <x-listado.vacio
                            titulo="No se encontraron alumnos"
                            texto="Prueba con otro nombre o limpia la búsqueda para mostrar toda la lista." />
                    </div>
                @endif
            </x-listado.resultados>
        @else
            <x-listado.resultados
                titulo="Mi grupo de catequesis"
                :total="0"
                unidad="alumno"
                unidades="alumnos"
                ayuda="Los grupos disponibles dependen de tus asignaciones durante el periodo activo.">
                @if($asignaciones->count() > 1)
                    <x-listado.vacio
                        titulo="Selecciona una asignación"
                        texto="Tienes varios grupos disponibles. Elige uno en los filtros para consultar sus alumnos." />
                @else
                    <x-listado.vacio
                        titulo="Sin grupo asignado"
                        texto="Todavía no tienes un grupo disponible para este periodo. Si consideras que debería aparecer, comunícate con Secretaría." />
                @endif
            </x-listado.resultados>
        @endif
    </div>

    <script>
        (() => {
            const root = document.getElementById('mgMiGrupo');
            if (!root) return;

            const groupSelect = root.querySelector('#mgGroupSelect');
            groupSelect?.addEventListener('change', () => {
                // El formulario GET del componente conserva la selección y la búsqueda.
                groupSelect.form?.requestSubmit();
            });

            const input = root.querySelector('#mgBuscarAlumno');
            const cards = Array.from(root.querySelectorAll('[data-mg-student]'));
            const counter = root.querySelector('#mgVisibleCount');
            const empty = root.querySelector('#mgNoSearchResults');
            if (!input || cards.length === 0) return;

            const normalize = value => String(value ?? '')
                .normalize('NFD')
                .replace(/[\u0300-\u036f]/g, '')
                .toLocaleLowerCase('es')
                .trim();

            const filter = () => {
                const term = normalize(input.value);
                let visible = 0;
                cards.forEach(card => {
                    const matches = normalize(card.dataset.search).includes(term);
                    card.hidden = !matches;
                    if (matches) visible++;
                });
                if (counter) counter.textContent = String(visible);
                if (empty) empty.hidden = visible !== 0;
            };

            input.addEventListener('input', filter);
            // Aplicar también la búsqueda recuperada tras consultar otra asignación.
            filter();
        })();
    </script>
@endsection
