{{-- Panel de resultados: título, ayuda, número de registros encontrados y el contenido (rejilla o mensaje vacío). --}}
@props([
    'titulo',
    'total',
    'ayuda' => null,
    'icono' => 'bi-people',
    'unidad' => 'resultado',
    'unidades' => 'resultados',
    'encontrado' => 'encontrado',
    'encontrados' => 'encontrados',
])
<div class="gu-panel">
    <div class="gu-panel-head">
        <div>
            <h2 class="gu-heading h6 mb-1"><i class="bi {{ $icono }} me-2" aria-hidden="true"></i>{{ $titulo }}</h2>
            @if($ayuda)
                <small class="text-muted">{{ $ayuda }}</small>
            @endif
        </div>
        <span class="badge bg-light text-secondary border rounded-pill px-3 py-2" data-total>{{ number_format($total) }} {{ (int) $total === 1 ? $unidad.' '.$encontrado : $unidades.' '.$encontrados }}</span>
    </div>
    <div class="gu-panel-body">
        {{ $slot }}
    </div>
</div>
