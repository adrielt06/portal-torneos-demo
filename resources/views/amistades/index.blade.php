@extends('layouts.base')

@section('titulo', 'Amigos')

{{--
    GET /amigos y sus respuestas 409.
    Variables: $amigos, $recibidas, $enviadas, $bloqueados (items ['id', 'apodo']), $codigoAmigo, $aviso, $error, $anterior.
    Eliminar y bloquear: cada ícono es el summary de su details; el formulario POST solo existe dentro del panel (sin JavaScript también funciona).
    Todo apodo sale escapado con {{ }}.
--}}
@section('contenido')
  <div class="lectura">
    <h1>Amigos</h1>

    @include('partials.aviso-datos')
    @include('amistades._mensajes')

    <section class="bloque" aria-labelledby="codigo-titulo">
        <h2 id="codigo-titulo">Tu código de amigo</h2>
        <p class="ayuda">Pasale este código a otra persona para que te encuentre sin escribir tu apodo. Es ficticio y solo lo ves vos.</p>
        <p><code class="codigo-amigo">{{ $codigoAmigo }}</code></p>
    </section>

    <section class="bloque" aria-labelledby="enviar-titulo">
        <h2 id="enviar-titulo">Enviar una solicitud</h2>
        <form method="POST" action="{{ url('/amigos/solicitudes') }}" novalidate>
            @csrf
            <p class="ayuda" id="destino-ayuda">Completá <strong>uno solo</strong> de los dos campos: el apodo o el código de amigo de la otra persona. No los dos.</p>
            <div class="campo">
                <label for="apodo">Apodo de la otra persona</label>
                <input type="text" id="apodo" name="apodo" value="{{ $anterior['apodo'] ?? '' }}" maxlength="60" autocomplete="off" aria-describedby="destino-ayuda">
            </div>
            <p class="ayuda" aria-hidden="true"><strong>o bien</strong></p>
            <div class="campo">
                <label for="codigo">Código de amigo de la otra persona</label>
                <input type="text" id="codigo" name="codigo" value="{{ $anterior['codigo'] ?? '' }}" maxlength="20" autocomplete="off" autocapitalize="characters" spellcheck="false" aria-describedby="destino-ayuda">
            </div>
            <span class="con-tip">
                <button type="submit" class="btn-icono btn-icono-principal"><svg class="icono" width="22" height="22" aria-hidden="true" focusable="false"><use href="#i-enviar"/></svg><span class="solo-lectores">Enviar solicitud</span></button>
                <span class="tip" aria-hidden="true">Enviar solicitud</span>
            </span>
        </form>
    </section>

    <section class="bloque" aria-labelledby="recibidas-titulo">
        <h2 id="recibidas-titulo">Solicitudes recibidas ({{ count($recibidas) }})</h2>
        @forelse ($recibidas as $item)
            <div class="fila-persona">
                <span class="apodo" id="ap-r{{ $item['id'] }}">{{ $item['apodo'] }}</span>
                <div class="acciones">
                    <form method="POST" action="{{ url('/amigos/solicitudes/'.$item['id'].'/aceptar') }}">@csrf<button type="submit" class="boton" aria-describedby="ap-r{{ $item['id'] }}">Aceptar</button></form>
                    <form method="POST" action="{{ url('/amigos/solicitudes/'.$item['id'].'/rechazar') }}">@csrf<button type="submit" class="boton boton-secundario" aria-describedby="ap-r{{ $item['id'] }}">Rechazar</button></form>
                    <details class="accion-panel" name="panel-r{{ $item['id'] }}">
                        <summary class="btn-icono btn-icono-peligro con-tip">
                            <svg class="icono ic-abrir" width="22" height="22" aria-hidden="true" focusable="false"><use href="#i-bloquear"/></svg>
                            <svg class="icono ic-cerrar" width="22" height="22" aria-hidden="true" focusable="false"><use href="#i-cerrar"/></svg>
                            <span class="solo-lectores">Bloquear a {{ $item['apodo'] }}</span>
                            <span class="tip tip-abrir" aria-hidden="true">Bloquear</span>
                            <span class="tip tip-cerrar" aria-hidden="true">Cancelar</span>
                        </summary>
                        <div class="panel" role="group" aria-labelledby="pt-r{{ $item['id'] }}">
                            <p class="panel-titulo" id="pt-r{{ $item['id'] }}">¿Bloquear a {{ $item['apodo'] }}?</p>
                            <p class="panel-texto">No podrá enviarte solicitudes y no se entera. La solicitud se borra. Lo vas a ver en «Personas bloqueadas» y podés desbloquearlo.</p>
                            <form method="POST" action="{{ url('/amigos/solicitudes/'.$item['id'].'/bloquear') }}">@csrf<button type="submit" class="boton boton-peligro">Sí, bloquear a {{ $item['apodo'] }}</button></form>
                            <button type="button" class="boton boton-secundario panel-cancelar">Cancelar</button>
                        </div>
                    </details>
                </div>
            </div>
        @empty
            <p class="ayuda">No tenés solicitudes pendientes.</p>
        @endforelse
    </section>

    <section class="bloque" aria-labelledby="enviadas-titulo">
        <h2 id="enviadas-titulo">Solicitudes enviadas ({{ count($enviadas) }})</h2>
        @forelse ($enviadas as $item)
            <div class="fila-persona">
                <span class="apodo" id="ap-s{{ $item['id'] }}">{{ $item['apodo'] }}</span>
                <form method="POST" action="{{ url('/amigos/solicitudes/'.$item['id'].'/cancelar') }}">@csrf<button type="submit" class="boton boton-secundario" aria-describedby="ap-s{{ $item['id'] }}">Cancelar</button></form>
            </div>
        @empty
            <p class="ayuda">No tenés solicitudes enviadas esperando respuesta.</p>
        @endforelse
    </section>

    {{-- Desplegable cerrado en toda carga (sin atributo open). La lista viaja en el HTML. --}}
    <details class="bloque desplegable">
        <summary>
            <svg class="icono" width="24" height="24" aria-hidden="true" focusable="false"><use href="#i-amigos"/></svg>
            <h2 id="amigos-titulo">Mis amigos ({{ count($amigos) }})</h2>
            <svg class="icono chevron" width="20" height="20" aria-hidden="true" focusable="false"><use href="#i-abajo"/></svg>
        </summary>
        <div class="desplegable-cuerpo">
        @forelse ($amigos as $item)
            <div class="fila-persona">
                <span class="apodo">{{ $item['apodo'] }}</span>
                <div class="acciones">
                    <details class="accion-panel" name="panel-a{{ $item['id'] }}">
                        <summary class="btn-icono btn-icono-secundario con-tip">
                            <svg class="icono ic-abrir" width="22" height="22" aria-hidden="true" focusable="false"><use href="#i-amigo-menos"/></svg>
                            <svg class="icono ic-cerrar" width="22" height="22" aria-hidden="true" focusable="false"><use href="#i-cerrar"/></svg>
                            <span class="solo-lectores">Eliminar a {{ $item['apodo'] }} de tus amigos</span>
                            <span class="tip tip-abrir" aria-hidden="true">Eliminar amigo</span>
                            <span class="tip tip-cerrar" aria-hidden="true">Cancelar</span>
                        </summary>
                        <div class="panel" role="group" aria-labelledby="pt-e{{ $item['id'] }}">
                            <p class="panel-titulo" id="pt-e{{ $item['id'] }}">¿Eliminar a {{ $item['apodo'] }} de tus amigos?</p>
                            <p class="panel-texto">Dejarán de ser amigos. Podrán volver a enviarse una solicitud. Si están en un equipo inscripto, siguen en él.</p>
                            <form method="POST" action="{{ url('/amigos/'.$item['id'].'/eliminar') }}">@csrf<button type="submit" class="boton boton-peligro">Sí, eliminar a {{ $item['apodo'] }}</button></form>
                            <button type="button" class="boton boton-secundario panel-cancelar">Cancelar</button>
                        </div>
                    </details>
                    <details class="accion-panel" name="panel-a{{ $item['id'] }}">
                        <summary class="btn-icono btn-icono-peligro con-tip">
                            <svg class="icono ic-abrir" width="22" height="22" aria-hidden="true" focusable="false"><use href="#i-bloquear"/></svg>
                            <svg class="icono ic-cerrar" width="22" height="22" aria-hidden="true" focusable="false"><use href="#i-cerrar"/></svg>
                            <span class="solo-lectores">Bloquear a {{ $item['apodo'] }}</span>
                            <span class="tip tip-abrir" aria-hidden="true">Bloquear amigo</span>
                            <span class="tip tip-cerrar" aria-hidden="true">Cancelar</span>
                        </summary>
                        <div class="panel" role="group" aria-labelledby="pt-b{{ $item['id'] }}">
                            <p class="panel-titulo" id="pt-b{{ $item['id'] }}">¿Bloquear a {{ $item['apodo'] }}?</p>
                            <p class="panel-texto">Dejarán de ser amigos y no podrá enviarte solicitudes. No se entera. Lo vas a ver en «Personas bloqueadas» y podés desbloquearlo. Si están en un equipo inscripto, siguen en él.</p>
                            <form method="POST" action="{{ url('/amigos/'.$item['id'].'/bloquear') }}">@csrf<button type="submit" class="boton boton-peligro">Sí, bloquear a {{ $item['apodo'] }}</button></form>
                            <button type="button" class="boton boton-secundario panel-cancelar">Cancelar</button>
                        </div>
                    </details>
                </div>
            </div>
        @empty
            <p class="ayuda">Todavía no tenés amigos agregados.</p>
        @endforelse
        </div>
    </details>

    <section class="bloque" aria-labelledby="bloqueados-titulo">
        <h2 id="bloqueados-titulo">Personas bloqueadas ({{ count($bloqueados) }})</h2>
        <p class="ayuda">Si bloqueás a alguien, no se entera y no puede enviarte solicitudes.</p>
        @forelse ($bloqueados as $item)
            <div class="fila-persona">
                <span class="apodo" id="ap-d{{ $item['id'] }}">{{ $item['apodo'] }}</span>
                <form method="POST" action="{{ url('/amigos/bloqueos/'.$item['id'].'/desbloquear') }}">@csrf<button type="submit" class="boton boton-secundario" aria-describedby="ap-d{{ $item['id'] }}">Desbloquear</button></form>
            </div>
        @empty
            <p class="ayuda">No bloqueaste a nadie.</p>
        @endforelse
    </section>
  </div>
@endsection
