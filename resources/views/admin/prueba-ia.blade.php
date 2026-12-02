@extends('layouts.base')

@section('titulo', 'Prueba de conexión con la IA')

@section('contenido')
    @php
        $sinCupo = $llamadasUsadas >= $tope;
        $variantes = [
            'A' => 'Variante A: sin cambios',
            'B' => 'Variante B: razonamiento desactivado',
            'C' => 'Variante C: B más esquema JSON',
        ];
        $estados = [
            'reservada' => 'Reservada, sin terminar',
            'ok' => 'Correcto',
            'timeout' => 'Tiempo agotado',
            'conexion' => 'Sin conexión',
            'clave' => 'Clave rechazada',
            'limite_cloudflare' => 'Límite de Cloudflare',
            'json_mode_no_cumplido' => 'Esquema JSON no cumplido',
            'http_4xx' => 'Error 4xx de Cloudflare',
            'http_5xx' => 'Error 5xx de Cloudflare',
            'respuesta_invalida' => 'Respuesta inválida',
        ];
        $siNo = fn ($v) => $v === null ? 'no evaluado' : ($v ? 'Sí' : 'No');
        $tok = fn ($v) => $v === null ? 'no informado' : $v;
    @endphp

    <style>
        .prueba-botones { display: grid; gap: 0.75rem; margin: 1rem 0; }
        .prueba-botones .boton { width: 100%; }
        .prueba-botones .boton:disabled { cursor: not-allowed; opacity: 1; color: var(--texto-suave); background: var(--superficie); border-color: var(--borde); border-style: dashed; }
        .prueba-ficha { border: 2px solid var(--borde); border-radius: 6px; padding: 0.75rem 1rem; margin: 1rem 0; background: var(--superficie); }
        .prueba-ficha h3 { font-size: 1.05rem; margin: 0 0 0.5rem; }
        .prueba-datos { margin: 0; }
        .prueba-datos div { display: flex; flex-wrap: wrap; gap: 0 0.75rem; padding: 0.3rem 0; border-bottom: 1px solid var(--borde); }
        .prueba-datos dt { font-weight: 600; min-width: 10rem; }
        .prueba-datos dd { margin: 0; overflow-wrap: anywhere; }
        .prueba-texto { margin: 0.25rem 0 0; padding: 0.75rem; max-height: 16rem; overflow: auto; white-space: pre-wrap; overflow-wrap: anywhere; font: 0.9rem/1.4 ui-monospace, Consolas, monospace; background: var(--fondo); color: var(--texto); border: 2px solid var(--borde); border-radius: 6px; }
        .prueba-texto:focus-visible { outline: 3px solid var(--foco); outline-offset: 2px; }
        @media (min-width: 40rem) { .prueba-botones { grid-template-columns: repeat(3, 1fr); } }
    </style>

    <h1>Prueba de conexión con la IA</h1>

    <p class="aviso"><strong>Demo académica con datos ficticios.</strong> Esta pantalla es temporal, es solo para administración y no es el asistente. La pregunta y el reglamento que se envían son fijos y ficticios.</p>

    @if ($mensaje)
        <p class="mensaje" role="status">{{ $mensaje }}</p>
    @endif

    <section aria-labelledby="titulo-uso">
        <h2 id="titulo-uso">Llamadas usadas</h2>
        <p><strong>{{ $llamadasUsadas }} de {{ $tope }}</strong> llamadas del tope.</p>
    </section>

    <section aria-labelledby="titulo-variantes">
        <h2 id="titulo-variantes">Ejecutar una prueba</h2>
        <ul>
            <li><strong>A:</strong> sin cambios.</li>
            <li><strong>B:</strong> igual que A, con el razonamiento desactivado.</li>
            <li><strong>C:</strong> igual que B, más un esquema JSON.</li>
        </ul>
        <p>Cada pulsación gasta una llamada real del tope, aunque falle. La respuesta puede tardar hasta 20 segundos: esperá sin recargar la página.</p>

        @if ($sinCupo)
            <p class="mensaje-error" id="sin-cupo" role="status"><span class="etiqueta">Sin cupo:</span> No hay llamadas disponibles</p>
        @endif

        <div class="prueba-botones">
            @foreach ($variantes as $letra => $texto)
                <form method="POST" action="{{ route('admin.prueba-ia.ejecutar') }}" class="prueba-form">
                    @csrf
                    <input type="hidden" name="variante" value="{{ $letra }}">
                    <input type="hidden" name="clave_idempotencia" value="{{ $claves[$letra] }}">
                    <button type="submit" class="boton" @if ($sinCupo) disabled aria-describedby="sin-cupo" @endif>{{ $texto }}</button>
                </form>
            @endforeach
        </div>
        <p id="esperando" class="ayuda" role="status"></p>
    </section>

    <section aria-labelledby="titulo-resultados">
        <h2 id="titulo-resultados">Resultados</h2>

        @forelse ($pruebas as $p)
            @php
                $estructura = is_array($p->estructura_respuesta) ? $p->estructura_respuesta : [];
            @endphp
            <article class="prueba-ficha" aria-labelledby="prueba-{{ $loop->index }}">
                <h3 id="prueba-{{ $loop->index }}">Variante {{ $p->variante }} · {{ $p->created_at?->format('d/m/Y H:i:s (P)') ?? 'hora no informada' }}</h3>
                <dl class="prueba-datos">
                    <div><dt>Estado:</dt><dd>{{ $estados[$p->estado] ?? $p->estado }} ({{ $p->estado }})</dd></div>
                    <div><dt>Código HTTP:</dt><dd>{{ $p->http ?? 'sin respuesta' }}</dd></div>
                    <div><dt>Tiempo (ms):</dt><dd>{{ $p->ms ?? 'no informado' }}</dd></div>
                    <div><dt>Forma de la respuesta:</dt><dd>{{ $p->forma_respuesta ?? 'no informada' }}</dd></div>
                    <div><dt>Motivo de fin:</dt><dd>{{ $p->finish_reason ?? 'no informado' }}</dd></div>
                    <div><dt>JSON válido:</dt><dd>{{ $siNo($p->json_valido) }}</dd></div>
                    <div><dt>Esquema correcto:</dt><dd>{{ $siNo($p->esquema_ok) }}</dd></div>
                    <div><dt>Cita el artículo esperado:</dt><dd>{{ $siNo($p->cita_esperada) }}</dd></div>
                    <div><dt>Tokens de entrada:</dt><dd>{{ $tok($p->tokens_entrada) }}</dd></div>
                    <div><dt>Tokens de salida:</dt><dd>{{ $tok($p->tokens_salida) }}</dd></div>
                    <div><dt>Tokens en total:</dt><dd>{{ $tok($p->tokens_total) }}</dd></div>
                    <div><dt>Tokens de razonamiento:</dt><dd>{{ $tok($p->tokens_razonamiento) }}</dd></div>
                    <div>
                        <dt>Estructura de la respuesta:</dt>
                        <dd>
                            @if (count($estructura) > 0)
                                {{ implode(', ', array_map('strval', $estructura)) }}
                            @else
                                no informada
                            @endif
                        </dd>
                    </div>
                </dl>

                <h4 id="texto-{{ $loop->index }}">Texto de la respuesta</h4>
                @if ($p->texto_respuesta !== null && $p->texto_respuesta !== '')
                    <pre class="prueba-texto" tabindex="0" role="region" aria-labelledby="texto-{{ $loop->index }}">{{ $p->texto_respuesta }}</pre>
                @else
                    <p>Sin texto.</p>
                @endif
            </article>
        @empty
            <p>Todavía no se hizo ninguna llamada.</p>
        @endforelse
    </section>

    <script>
        (function () {
            var formularios = document.querySelectorAll('.prueba-form');
            var aviso = document.getElementById('esperando');
            function botones() { return document.querySelectorAll('.prueba-form button'); }
            formularios.forEach(function (f) {
                f.addEventListener('submit', function () {
                    botones().forEach(function (b) { b.disabled = true; });
                    aviso.textContent = 'Esperando la respuesta. Puede tardar hasta 20 segundos.';
                });
            });
            window.addEventListener('pageshow', function (e) {
                if (e.persisted) { window.location.reload(); }
            });
        })();
    </script>
@endsection
