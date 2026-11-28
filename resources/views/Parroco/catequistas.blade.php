@extends('layouts.app_parroquia')

@section('title', 'Catequistas - Párroco')
@section('header_title', 'Catequistas de mi parroquia')
@section('header_subtitle', 'Consulta de catequistas y sus asignaciones en el periodo seleccionado.')

@section('content')
    @php
        // Los filtros y el resumen provienen de ParrocoController::catequistas().
        $busqueda = $busqueda ?? '';
        $perPage = $perPage ?? 25;
        $resumen = $resumen ?? [];
        $rutaListado = 'parroco.catequistas.index';
    @endphp

    <div class="gu-wrap lst-wrap">
        {{-- Mismos componentes y colores que Gestión de alumnos y los demás módulos. --}}
        @if($resumen !== [])
            <x-listado.resumen etiqueta="Resumen de catequistas">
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

        <x-listado.filtros
            :action="route($rutaListado)"
            :limpiar="route($rutaListado)"
            :insignia="$busqueda !== '' ? 'Catequistas filtrados' : 'Todos los catequistas'"
            descripcion="Busca catequistas por nombre o correo y selecciona cuántos mostrar por página.">
            <div class="col-12 col-md-8 col-lg-8">
                <label for="buscar-catequista" class="form-label small fw-semibold mb-1">Buscar catequista</label>
                <input id="buscar-catequista" type="search" name="search" maxlength="100"
                       class="form-control" value="{{ $busqueda }}"
                       placeholder="Nombre o correo del catequista...">
            </div>
            <x-listado.por-pagina :valor="$perPage" />
        </x-listado.filtros>

        <x-listado.resultados
            :titulo="$busqueda !== '' ? 'Resultados de búsqueda' : 'Todos los catequistas'"
            :total="$registros->total()"
            unidad="catequista"
            unidades="catequistas"
            ayuda="Consulta de solo lectura: los registros corresponden a los catequistas accesibles para el Párroco.">
            @if($registros->isEmpty())
                @if($busqueda !== '')
                    <x-listado.vacio
                        titulo="No se encontraron catequistas con esos filtros"
                        texto="Intenta con otro nombre o correo, o limpia la búsqueda." />
                @else
                    <x-listado.vacio
                        titulo="No hay catequistas disponibles"
                        texto="Todavía no existen catequistas disponibles para consultar." />
                @endif
            @else
                <div class="gu-grid">
                    @foreach($registros as $catequista)
                        <x-listado.tarjeta
                            :titulo="$catequista->name"
                            subtitulo="Catequista de la parroquia"
                            data-catequista="{{ $catequista->id }}">
                            <x-slot:insignias>
                                <x-listado.insignia icono="bi-person-check">Catequista</x-listado.insignia>
                            </x-slot:insignias>
                            <x-slot:datos>
                                <x-listado.dato icono="bi-envelope">
                                    Correo: <strong>{{ $catequista->email ?: 'Sin correo registrado' }}</strong>
                                </x-listado.dato>
                            </x-slot:datos>
                        </x-listado.tarjeta>
                    @endforeach
                </div>
            @endif
        </x-listado.resultados>

        <div class="gu-pagination">
            {{ $registros->withQueryString()->links() }}
        </div>

        @if($resumen !== [])
            <p class="gu-note mt-3">
                <i class="bi bi-info-circle me-1" aria-hidden="true"></i>
                Los indicadores son totales de catequistas accesibles, no cifras de la página actual.
                Las asignaciones se calculan para el periodo seleccionado en la barra superior.
                «—» significa que no hay un periodo activo.
            </p>
        @endif
    </div>
@endsection
