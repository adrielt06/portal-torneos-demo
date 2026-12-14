{{-- Un ítem del calendario. Variables: $item (tipo, fecha, titulo, texto, url), $tipos (rótulos), $nivel (3 o 4). Todo se escapa. --}}
<li class="bloque">
    <p class="ayuda">{{ $item['fecha'] }} <span class="chip">{{ $tipos[$item['tipo']] ?? $item['tipo'] }}</span></p>
    <h{{ $nivel }} class="calendario-titulo">
        @if (! empty($item['url']))
            <a href="{{ $item['url'] }}">{{ $item['titulo'] }}</a>
        @else
            {{ $item['titulo'] }}
        @endif
    </h{{ $nivel }}>
    @if (! empty($item['texto']))
        <p class="texto-plano">{{ $item['texto'] }}</p>
    @endif
</li>
