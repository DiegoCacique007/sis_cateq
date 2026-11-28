{{-- Tarjeta de resumen: enlace a una sección del listado con su total (antes de aplicar filtros). --}}
@props(['href', 'titulo', 'valor', 'icono', 'color' => 'gu-blue', 'activa' => false])
<a href="{{ $href }}" class="gu-stat {{ $color }}" @if($activa) aria-current="page" @endif>
    <span class="gu-stat-icon"><i class="bi {{ $icono }}" aria-hidden="true"></i></span>
    <span class="gu-stat-info"><span class="gu-stat-title">{{ $titulo }}</span><strong class="gu-stat-value">{{ number_format($valor) }}</strong></span>
</a>
