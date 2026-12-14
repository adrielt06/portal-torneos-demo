{{--
    Campos comunes de crear y editar publicación (R-PU-06 / R-PU-08). Funciona sin JavaScript: sin él se ven todos los
    campos, cada uno con su ayuda; con él se ocultan los que no corresponden al tipo elegido (public/js/interfaz.js).
    Variables:
      $accion      URL del POST
      $valores     array con lo que se muestra: tipo, titulo, texto, fecha_evento (AAAA-MM-DDTHH:MM o ''), torneo (slug al crear; nombre al editar)
      $error       null o ['codigo','mensaje'] (el aviso ya lo dibuja la página, con id="error-pagina")
      $claveEnvio  (solo al crear) UUID v4 nuevo
      $torneos     (solo al crear) lista de ['slug','nombre','estado']
      $editando    bool: el tipo y el torneo se muestran como texto y no se envían
      $versionBase (solo al editar) entero
      $textoBoton  texto del botón
    Todo texto sale escapado con {{ }}.
--}}
@php
    $editando = $editando ?? false;
    $tipoActual = $valores['tipo'] ?? '';
    $tiposRotulos = ['noticia' => 'Noticia', 'evento' => 'Evento', 'aviso' => 'Aviso de torneo'];
    $estadosRotulos = ['borrador' => 'borrador', 'activo' => 'activo', 'cancelado' => 'cancelado'];
    $codigoError = $error['codigo'] ?? null;
    $campoConError = [
        'clave_invalida' => null,
        'tipo_invalido' => 'tipo',
        'titulo_invalido' => 'titulo',
        'texto_invalido' => 'texto',
        'fecha_invalida' => 'fecha_evento',
        'torneo_invalido' => 'torneo',
        'publicacion_con_datos_personales' => 'texto',
    ][$codigoError] ?? null;
    $invalido = fn (string $campo) => ($campoConError === $campo || ($codigoError === 'publicacion_con_datos_personales' && $campo === 'titulo')) ? 'true' : 'false';
    $describe = fn (string $campo, string $ids) => ($invalido($campo) === 'true' ? 'error-pagina ' : '').$ids;
    $largoTexto = mb_strlen((string) ($valores['texto'] ?? ''));
@endphp

<form method="POST" action="{{ $accion }}" novalidate data-formulario-publicacion>
    @csrf
    @isset($claveEnvio)
        <input type="hidden" name="clave_envio" value="{{ $claveEnvio }}">
    @endisset
    @isset($versionBase)
        <input type="hidden" name="version_base" value="{{ $versionBase }}">
    @endisset

    <fieldset class="grupo">
        <legend>Datos de la publicación</legend>
        <p class="aviso" role="note">Usá datos inventados: no escribas datos personales reales. Texto plano: no se admite formato ni enlaces.</p>

        @if ($editando)
            <p><strong>Tipo:</strong> {{ $tiposRotulos[$tipoActual] ?? $tipoActual }}</p>
            @if (! empty($valores['torneo']))
                <p><strong>Torneo:</strong> {{ $valores['torneo'] }}</p>
            @endif
            <p class="ayuda">El tipo y el torneo no se pueden cambiar. Para eso, creá otra publicación y ocultá esta.</p>
        @else
            <div class="campo">
                <label for="tipo">Tipo</label>
                <p class="ayuda" id="tipo-ayuda">Una noticia o un evento los ve todo el mundo. Un aviso aparece en la ficha de un torneo.</p>
                <select id="tipo" name="tipo" required data-tipo
                        aria-invalid="{{ $invalido('tipo') }}" aria-describedby="{{ $describe('tipo', 'tipo-ayuda') }}">
                    <option value="" @selected($tipoActual === '')>Elegí un tipo</option>
                    @foreach ($tiposRotulos as $valor => $rotulo)
                        <option value="{{ $valor }}" @selected($tipoActual === $valor)>{{ $rotulo }}</option>
                    @endforeach
                </select>
            </div>
        @endif

        <div class="campo">
            <label for="titulo">Título</label>
            <p class="ayuda" id="titulo-ayuda">De 3 a 100 caracteres, en una sola línea.</p>
            <input type="text" id="titulo" name="titulo" value="{{ $valores['titulo'] ?? '' }}" maxlength="100" required autocomplete="off"
                   aria-invalid="{{ $invalido('titulo') }}" aria-describedby="{{ $describe('titulo', 'titulo-ayuda') }}">
        </div>

        <div class="campo">
            <label for="texto">Texto</label>
            <p class="ayuda" id="texto-ayuda">De 10 a 2.000 caracteres. Se muestra como texto, con los saltos de línea que escribas.</p>
            <textarea id="texto" name="texto" rows="6" maxlength="2000" required data-contador="texto-contador"
                      aria-invalid="{{ $invalido('texto') }}" aria-describedby="{{ $describe('texto', 'texto-ayuda texto-contador') }}">{{ $valores['texto'] ?? '' }}</textarea>
            <p class="ayuda" id="texto-contador" data-maximo="2000">{{ $largoTexto }} de 2.000 caracteres.</p>
        </div>

        @if (! $editando || $tipoActual === 'evento')
            <div class="campo" data-solo-tipo="evento">
                <label for="fecha_evento">Fecha y hora (hora de Argentina)</label>
                <p class="ayuda" id="fecha_evento-ayuda">{{ $editando ? '' : 'Solo para eventos, y obligatoria en ese caso. ' }}Es la hora de Argentina, sin convertir. Hasta un año atrás y hasta 2 años adelante.</p>
                <input type="datetime-local" id="fecha_evento" name="fecha_evento" value="{{ $valores['fecha_evento'] ?? '' }}"
                       aria-invalid="{{ $invalido('fecha_evento') }}" aria-describedby="{{ $describe('fecha_evento', 'fecha_evento-ayuda') }}">
            </div>
        @endif

        @unless ($editando)
            <div class="campo" data-solo-tipo="aviso">
                <label for="torneo">Torneo del aviso</label>
                <p class="ayuda" id="torneo-ayuda">Solo para avisos, y obligatorio en ese caso. La lista incluye los borradores: un aviso de un borrador se ve cuando el torneo se publica.</p>
                <select id="torneo" name="torneo"
                        aria-invalid="{{ $invalido('torneo') }}" aria-describedby="{{ $describe('torneo', 'torneo-ayuda') }}">
                    <option value="" @selected(($valores['torneo'] ?? '') === '')>Elegí un torneo</option>
                    @foreach ($torneos as $t)
                        <option value="{{ $t['slug'] }}" @selected(($valores['torneo'] ?? '') === $t['slug'])>{{ $t['nombre'] }} ({{ $estadosRotulos[$t['estado']] ?? $t['estado'] }})</option>
                    @endforeach
                </select>
            </div>
        @endunless
    </fieldset>

    <p class="acciones">
        <button type="submit" class="boton">{{ $textoBoton }}</button>
        <a class="boton boton-secundario" href="{{ route('admin.publicaciones.index') }}">Volver a la lista</a>
    </p>
</form>
