{{-- Insignia de color de una tarjeta de resultado (tonos: gu-approved, gu-pending, gu-blocked, gu-neutral o azul por defecto). --}}
@props(['tono' => '', 'icono' => null])
<span class="gu-pill {{ $tono }}">@if($icono)<i class="bi {{ $icono }}" aria-hidden="true"></i>@endif{{ $slot }}</span>
