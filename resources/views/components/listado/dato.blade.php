{{-- Dato con ícono de una tarjeta de resultado. --}}
@props(['icono'])
<div class="gu-info-line"><i class="bi {{ $icono }}" aria-hidden="true"></i><span>{{ $slot }}</span></div>
