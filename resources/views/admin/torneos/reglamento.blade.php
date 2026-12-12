@extends('layouts.base')

@section('titulo', 'Reglamento del torneo')

{{--
    GET /admin/torneos/{slug}/reglamento (R-PA-09), respuesta de R-PA-10 (vista previa, 200) y de R-PA-11 con error (422/409). Sin JavaScript.
    Variables:
      $torneo  array: slug, nombre, estado ('borrador'|'activo'|'comenzado'|'cancelado'), version_vigente (int o null),
               solo_lectura (bool: cancelado o fecha de inicio alcanzada; la vista previa sigue disponible),
               puede_publicar (bool: es borrador)
      $texto (string: lo pegado, o el reglamento vigente reconstruido, o ''), $versionBase (int >= 0)
      $vistaPrevia  null (todavía no hubo vista previa) o array:
               errores_globales [['codigo','mensaje']],
               articulos [['numero', 'titulo', 'texto', 'sobra' => bool opcional, 'errores' => [['codigo','mensaje']]]],
               cantidad (int), palabras (int), total_errores (int), valido (bool)
      $aviso (texto o null), $error (null o ['codigo','mensaje']).
    El texto pegado y los artículos son texto de personas: salen siempre escapados con {{ }}.
--}}
@section('contenido')
  @php
      $slug = $torneo['slug'];
      $soloLectura = ! empty($torneo['solo_lectura']);
      $hayVista = ! empty($vistaPrevia);
      $puedeGuardar = $hayVista && ! empty($vistaPrevia['valido']) && ! $soloLectura;
      $sinReglamento = ($torneo['version_vigente'] ?? null) === null;
  @endphp
  <div class="lectura">
    <p class="volver-caja"><a class="volver" href="{{ url('/admin/torneos') }}"><svg class="icono" width="18" height="18" aria-hidden="true"><use href="#i-flecha-izq"/></svg>Volver a la lista de torneos</a></p>

    <h1>Reglamento: {{ $torneo['nombre'] }}</h1>

    @include('partials.aviso-datos')
    @include('amistades._mensajes')

    <p>
        @if ($sinReglamento)
            Este torneo todavía no tiene reglamento.
        @else
            Versión vigente: <strong>{{ $torneo['version_vigente'] }}</strong>.
        @endif
    </p>

    @if ($soloLectura)
        <p class="mensaje mensaje-aviso" role="status"><span class="etiqueta etiqueta-aviso">Solo lectura:</span>
            {{ $torneo['estado'] === 'cancelado' ? 'El torneo está cancelado: ya no se puede cambiar el reglamento.' : 'Ya se alcanzó la fecha de inicio: el reglamento ya no se puede cambiar.' }}
            Podés seguir usando la vista previa.</p>
    @endif

    <section class="bloque" aria-labelledby="guia-titulo">
        <h2 id="guia-titulo">Cómo escribirlo</h2>
        <p class="aviso" role="note">Usá un reglamento inventado: no pegues el de una organización real.</p>
        <p>El texto es una sucesión de artículos. Cada artículo empieza con una línea <strong>«Artículo N: título»</strong> y su texto es todo lo que sigue hasta el próximo encabezado. Los números van 1, 2, 3... sin saltos.</p>
        <pre class="ejemplo-codigo" tabindex="0" aria-label="Ejemplo de reglamento">Artículo 1: Inscripción
Cada equipo se inscribe una sola vez.
Los cambios se avisan por el sitio.

Artículo 2: Duración de las partidas
Cada partida dura 30 minutos.</pre>
        <ul>
            <li>Se aceptan «ARTICULO 3: título» y «artículo   3 :   título» (sin importar mayúsculas, tildes ni espacios de más).</li>
            <li>No sirven «Art. 3: título», «Artículo 3 - título», «Artículo 3. título» ni «Artículo tres: título».</li>
            <li>Cualquier línea que empiece con «Artículo N:» es un encabezado. Para nombrar otro artículo dentro de un texto, no empieces la línea con esa frase.</li>
            <li>Límites: 25 artículos y 2.500 palabras. Texto plano: no se admiten «&lt;» ni «&gt;».</li>
            <li>No escribas datos personales reales ni instrucciones dirigidas al asistente.</li>
        </ul>
    </section>

    <section aria-labelledby="texto-titulo">
        <h2 id="texto-titulo">Texto del reglamento</h2>
        <form method="POST" action="{{ url('/admin/torneos/'.$slug.'/reglamento') }}" novalidate>
            @csrf
            <input type="hidden" name="version_base" value="{{ (int) $versionBase }}">
            <div class="campo">
                <label for="reglamento_texto">Pegá el texto del reglamento</label>
                <p class="ayuda" id="reglamento_texto-ayuda">Primero mirá la vista previa. Si no tiene errores, se habilita «Guardar reglamento».</p>
                <textarea id="reglamento_texto" name="reglamento_texto" rows="16" spellcheck="false" @if ($soloLectura) readonly @endif
                          @if (! empty($error) && str_starts_with($error['codigo'], 'reglamento_')) aria-invalid="true" aria-describedby="error-pagina reglamento_texto-ayuda" @else aria-describedby="reglamento_texto-ayuda" @endif>{{ $texto }}</textarea>
            </div>
            <p class="acciones">
                <button type="submit" class="boton boton-secundario" formaction="{{ url('/admin/torneos/'.$slug.'/reglamento/vista-previa') }}">Vista previa</button>
                <button type="submit" class="boton" @disabled(! $puedeGuardar) @unless ($puedeGuardar) aria-describedby="guardar-ayuda" @endunless>Guardar reglamento</button>
            </p>
            @unless ($puedeGuardar)
                <p class="ayuda" id="guardar-ayuda">
                    @if ($soloLectura)
                        El reglamento ya no se puede guardar en este torneo.
                    @elseif (! $hayVista)
                        «Guardar reglamento» se habilita cuando la vista previa no tenga errores.
                    @else
                        Corregí los errores de la vista previa para poder guardar.
                    @endif
                </p>
            @endunless
        </form>
    </section>

    @if ($hayVista)
        <section class="bloque" aria-labelledby="vista-titulo" data-vista-previa="{{ $vistaPrevia['valido'] ? 'valida' : 'con_errores' }}">
            <h2 id="vista-titulo">Vista previa</h2>
            <p>{{ $vistaPrevia['cantidad'] }} {{ (int) $vistaPrevia['cantidad'] === 1 ? 'artículo' : 'artículos' }} y {{ $vistaPrevia['palabras'] }} {{ (int) $vistaPrevia['palabras'] === 1 ? 'palabra' : 'palabras' }}.</p>
            @if ($vistaPrevia['valido'])
                <p class="mensaje mensaje-ok" role="status"><span class="etiqueta etiqueta-ok">Reglamento válido.</span> Ya podés guardarlo.</p>
            @else
                <p class="mensaje mensaje-error" role="status"><span class="etiqueta">Reglamento con {{ $vistaPrevia['total_errores'] }} {{ (int) $vistaPrevia['total_errores'] === 1 ? 'error' : 'errores' }}.</span> Corregilos y volvé a pedir la vista previa.</p>
            @endif

            @if (! empty($vistaPrevia['errores_globales']))
                <ul class="lista-errores">
                    @foreach ($vistaPrevia['errores_globales'] as $e)
                        <li data-error="{{ $e['codigo'] }}"><span class="etiqueta">Error:</span> {{ $e['mensaje'] }}</li>
                    @endforeach
                </ul>
            @endif

            @if (! empty($vistaPrevia['articulos']))
                <ol class="vista-previa">
                    @foreach ($vistaPrevia['articulos'] as $a)
                        <li class="articulo-previa @if (! empty($a['errores'])) con-error @endif">
                            <h3>Artículo {{ $a['numero'] }}: {{ $a['titulo'] }}</h3>
                            <p class="texto-previa">{{ $a['texto'] }}</p>
                            @if (! empty($a['sobra']))
                                <p class="error-campo"><span class="etiqueta">Error:</span> Este artículo supera el máximo de 25.</p>
                            @endif
                            @foreach ($a['errores'] ?? [] as $e)
                                <p class="error-campo" data-error="{{ $e['codigo'] }}"><span class="etiqueta">Error:</span> {{ $e['mensaje'] }}</p>
                            @endforeach
                        </li>
                    @endforeach
                </ol>
            @endif
        </section>
    @endif

    @if (! empty($torneo['puede_publicar']))
        <section class="bloque" aria-labelledby="publicar-titulo">
            <h2 id="publicar-titulo">Publicar torneo</h2>
            <form method="POST" action="{{ url('/admin/torneos/'.$slug.'/publicar') }}">
                @csrf
                @if ($sinReglamento)
                    <p class="ayuda" id="publicar-ayuda">Cargá y guardá un reglamento válido antes de publicar.</p>
                @endif
                <div class="casilla">
                    <input type="checkbox" id="publicar-confirmar" name="confirmar" value="1" required @disabled($sinReglamento)>
                    <label for="publicar-confirmar">Entiendo que el torneo pasa a ser público y no se puede volver a borrador.</label>
                </div>
                <p class="acciones"><button type="submit" class="boton" @disabled($sinReglamento) @if ($sinReglamento) aria-describedby="publicar-ayuda" @endif>Publicar torneo</button></p>
            </form>
        </section>
    @endif
  </div>
@endsection
