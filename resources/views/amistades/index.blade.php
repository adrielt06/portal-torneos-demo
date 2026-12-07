@extends('layouts.base')

@section('titulo', 'Amigos')

{{--
    GET /amigos y sus respuestas 409. Sin JavaScript.
    Variables: $amigos, $recibidas, $enviadas, $bloqueados (items ['id', 'apodo']), $codigoAmigo, $aviso, $error, $anterior.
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
            <button type="submit" class="boton">Enviar solicitud</button>
        </form>
    </section>

    <section class="bloque" aria-labelledby="recibidas-titulo">
        <h2 id="recibidas-titulo">Solicitudes recibidas ({{ count($recibidas) }})</h2>
        @forelse ($recibidas as $item)
            <div class="fila-persona">
                <span class="apodo">{{ $item['apodo'] }}</span>
                <div class="acciones">
                    <form method="POST" action="{{ url('/amigos/solicitudes/'.$item['id'].'/aceptar') }}">@csrf<button type="submit" class="boton">Aceptar<span class="solo-lectores"> la solicitud de {{ $item['apodo'] }}</span></button></form>
                    <form method="POST" action="{{ url('/amigos/solicitudes/'.$item['id'].'/rechazar') }}">@csrf<button type="submit" class="boton boton-secundario">Rechazar<span class="solo-lectores"> la solicitud de {{ $item['apodo'] }}</span></button></form>
                    <form method="POST" action="{{ url('/amigos/solicitudes/'.$item['id'].'/bloquear') }}">@csrf<button type="submit" class="boton boton-peligro">Bloquear<span class="solo-lectores"> a {{ $item['apodo'] }}</span></button></form>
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
                <span class="apodo">{{ $item['apodo'] }}</span>
                <form method="POST" action="{{ url('/amigos/solicitudes/'.$item['id'].'/cancelar') }}">@csrf<button type="submit" class="boton boton-secundario">Cancelar<span class="solo-lectores"> la solicitud a {{ $item['apodo'] }}</span></button></form>
            </div>
        @empty
            <p class="ayuda">No tenés solicitudes enviadas esperando respuesta.</p>
        @endforelse
    </section>

    <section class="bloque" aria-labelledby="amigos-titulo">
        <h2 id="amigos-titulo">Mis amigos ({{ count($amigos) }})</h2>
        @forelse ($amigos as $item)
            <div class="fila-persona">
                <span class="apodo">{{ $item['apodo'] }}</span>
                <div class="acciones">
                    <form method="POST" action="{{ url('/amigos/'.$item['id'].'/eliminar') }}">@csrf<button type="submit" class="boton boton-secundario">Eliminar amistad<span class="solo-lectores"> con {{ $item['apodo'] }}</span></button></form>
                    <form method="POST" action="{{ url('/amigos/'.$item['id'].'/bloquear') }}">@csrf<button type="submit" class="boton boton-peligro">Bloquear<span class="solo-lectores"> a {{ $item['apodo'] }}</span></button></form>
                </div>
            </div>
        @empty
            <p class="ayuda">Todavía no tenés amigos agregados.</p>
        @endforelse
    </section>

    <section class="bloque" aria-labelledby="bloqueados-titulo">
        <h2 id="bloqueados-titulo">Personas bloqueadas ({{ count($bloqueados) }})</h2>
        <p class="ayuda">Si bloqueás a alguien, no se entera y no puede enviarte solicitudes.</p>
        @forelse ($bloqueados as $item)
            <div class="fila-persona">
                <span class="apodo">{{ $item['apodo'] }}</span>
                <form method="POST" action="{{ url('/amigos/bloqueos/'.$item['id'].'/desbloquear') }}">@csrf<button type="submit" class="boton boton-secundario">Desbloquear<span class="solo-lectores"> a {{ $item['apodo'] }}</span></button></form>
            </div>
        @empty
            <p class="ayuda">No bloqueaste a nadie.</p>
        @endforelse
    </section>
  </div>
@endsection
