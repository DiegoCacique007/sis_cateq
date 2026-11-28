{{-- Fila de tarjetas de resumen que funcionan como filtro (formato de «Gestión de usuarios»). --}}
@props(['etiqueta'])
<nav class="gu-stats" aria-label="{{ $etiqueta }}" data-resumen>
    {{ $slot }}
</nav>
