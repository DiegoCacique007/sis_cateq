{{-- Tarjeta de resultado: ícono, título, subtítulo, insignias, datos con ícono y acciones (slot). --}}
@props(['titulo', 'icono' => 'bi-person-fill', 'subtitulo' => null])
<article {{ $attributes->merge(['class' => 'gu-user-card']) }}>
    <div class="gu-person">
        <span class="gu-avatar"><i class="bi {{ $icono }}" aria-hidden="true"></i></span>
        <div class="gu-person-main">
            <h3 class="gu-name">{{ $titulo }}</h3>
            @if($subtitulo)
                <span class="gu-mail">{{ $subtitulo }}</span>
            @endif
        </div>
    </div>
    @isset($insignias)
        <div class="gu-tags">{{ $insignias }}</div>
    @endisset
    @isset($datos)
        <div class="gu-info">{{ $datos }}</div>
    @endisset
    {{ $slot }}
</article>
