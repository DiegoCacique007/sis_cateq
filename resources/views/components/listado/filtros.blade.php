{{-- Panel «Filtros de búsqueda»: formulario GET con los campos del listado (slot), «Buscar» y limpiar filtros. --}}
@props(['action', 'limpiar', 'titulo' => 'Filtros de búsqueda', 'descripcion' => null, 'insignia' => null])
<div class="gu-panel">
    <div class="gu-panel-head">
        <div>
            <h2 class="gu-heading h6 mb-1"><i class="bi bi-funnel me-2" aria-hidden="true"></i>{{ $titulo }}</h2>
            @if($descripcion)
                <small class="text-muted">{{ $descripcion }}</small>
            @endif
        </div>
        @if($insignia)
            <span class="badge bg-light text-primary border rounded-pill px-3 py-2">{{ $insignia }}</span>
        @endif
    </div>
    <div class="gu-panel-body">
        <form method="GET" action="{{ $action }}" class="row g-3 align-items-end" role="search" data-filtros>
            {{ $slot }}
            <div class="col-6 col-lg-2 d-flex gap-2">
                <button class="btn btn-primary flex-grow-1" type="submit"><i class="bi bi-search me-1" aria-hidden="true"></i>Buscar</button>
                <a class="btn btn-outline-secondary" href="{{ $limpiar }}" title="Limpiar filtros" aria-label="Limpiar filtros"><i class="bi bi-x-lg" aria-hidden="true"></i></a>
            </div>
        </form>
    </div>
</div>
