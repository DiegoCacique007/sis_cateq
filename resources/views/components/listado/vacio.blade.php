{{-- Mensaje amable cuando un listado no tiene resultados. --}}
@props(['titulo', 'texto' => null, 'icono' => 'bi-person-x'])
<div class="gu-empty">
    <i class="bi {{ $icono }}" aria-hidden="true"></i>
    <h3 class="h6 fw-semibold">{{ $titulo }}</h3>
    @if($texto)
        <span>{{ $texto }}</span>
    @endif
</div>
