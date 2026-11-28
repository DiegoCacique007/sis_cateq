@extends('layouts.app_parroquia')

@section('title', 'Catequistas - Coordinación de Comunidades')
@section('header_title', 'Catequistas de mi comunidad')
@section('header_subtitle', 'Consulta de los catequistas que puedes supervisar en el periodo seleccionado.')

@section('content')
    @php
        // Los datos y los filtros se calculan en CoordComunidadController::catequistas().
        $busqueda = $busqueda ?? '';
        $perPage = $perPage ?? 25;
        $resumen = $resumen ?? [];
        $rutaListado = 'coordinador_comunidades.catequistas.index';
    @endphp

    <div class="gu-wrap lst-wrap">
        {{-- Cuatro indicadores de la consulta autorizada: no dependen de la página actual. --}}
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
            descripcion="Busca por nombre o correo entre los catequistas que puedes consultar. La búsqueda incluye todas las páginas.">
            <div class="col-12 col-md-8 col-lg-8">
                <label for="buscar-catequista-comunidad" class="form-label small fw-semibold mb-1">Buscar catequista</label>
                <input id="buscar-catequista-comunidad" type="search" name="search" maxlength="100"
                       class="form-control" value="{{ $busqueda }}"
                       placeholder="Nombre o correo del catequista...">
            </div>
            <x-listado.por-pagina :valor="$perPage" />
        </x-listado.filtros>

        <x-listado.resultados
            :titulo="$busqueda !== '' ? 'Resultados de búsqueda' : 'Listado de catequistas'"
            :total="$registros->total()"
            unidad="catequista"
            unidades="catequistas"
            ayuda="Consulta de solo lectura. Los registros respetan las comunidades autorizadas para tu cuenta.">
            @if($registros->isEmpty())
                @if($busqueda !== '')
                    <x-listado.vacio
                        titulo="No se encontraron catequistas"
                        texto="Prueba con otro nombre o correo, o limpia la búsqueda." />
                @else
                    <x-listado.vacio
                        titulo="No hay catequistas disponibles"
                        texto="Todavía no hay catequistas disponibles dentro de las comunidades que puedes consultar." />
                @endif
            @else
                <div class="gu-grid">
                    @foreach($registros as $catequista)
                        <x-listado.tarjeta
                            :titulo="$catequista->name"
                            subtitulo="Catequista de la comunidad"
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
                Los indicadores corresponden a todos los catequistas accesibles para tu coordinación, no solo a los de la página actual.
                La asignación a grupos se consulta en el periodo seleccionado desde la barra superior.
                «—» significa que no se ha identificado un periodo activo.
            </p>
        @endif
    </div>
@endsection
