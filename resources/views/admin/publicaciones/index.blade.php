@extends('layouts.base')

@section('titulo', 'Administrar publicaciones')

{{--
    GET /admin/publicaciones (R-PU-04) y respuestas de error de ocultar y mostrar. Sin JavaScript.
    Variables:
      $publicaciones lista de ['id','tipo','titulo','torneo' => nombre|null,'fecha_evento' => texto|null,'oculta' => bool]
      $aviso (texto o null), $error (null o ['codigo','mensaje']).
    Todo texto sale escapado con {{ }}.
--}}
@section('contenido')
  @php
      $tipos = ['noticia' => 'Noticia', 'evento' => 'Evento', 'aviso' => 'Aviso de torneo'];
  @endphp
  <div class="lectura">
    <h1>Administrar publicaciones</h1>

    @include('partials.aviso-datos')
    @include('amistades._mensajes')

    <p class="acciones"><a class="boton" href="{{ route('admin.publicaciones.crear') }}">Crear publicación</a></p>

    @forelse ($publicaciones as $p)
        <section class="bloque" aria-labelledby="pub-{{ $p['id'] }}-titulo" data-publicacion-estado="{{ $p['oculta'] ? 'oculta' : 'visible' }}">
            <h2 id="pub-{{ $p['id'] }}-titulo">{{ $p['titulo'] }}</h2>
            <dl class="ficha">
                <div><dt>Tipo</dt><dd>{{ $tipos[$p['tipo']] ?? $p['tipo'] }}</dd></div>
                @if (! empty($p['torneo']))
                    <div><dt>Torneo</dt><dd>{{ $p['torneo'] }}</dd></div>
                @endif
                @if (! empty($p['fecha_evento']))
                    <div><dt>Fecha del evento</dt><dd>{{ $p['fecha_evento'] }}</dd></div>
                @endif
                <div><dt>Estado</dt><dd><span class="chip">{{ $p['oculta'] ? 'Oculta' : 'Visible' }}</span></dd></div>
            </dl>

            <div class="acciones">
                <a class="boton boton-secundario" href="{{ route('admin.publicaciones.editar', ['id' => $p['id']]) }}">Editar<span class="solo-lectores"> {{ $p['titulo'] }}</span></a>
                <form method="POST" action="{{ route($p['oculta'] ? 'admin.publicaciones.mostrar' : 'admin.publicaciones.ocultar', ['id' => $p['id']]) }}">
                    @csrf
                    <button type="submit" class="boton boton-secundario">{{ $p['oculta'] ? 'Mostrar' : 'Ocultar' }}<span class="solo-lectores"> {{ $p['titulo'] }}</span></button>
                </form>
            </div>
        </section>
    @empty
        <p class="mensaje" role="status">Todavía no hay publicaciones.</p>
    @endforelse
  </div>
@endsection
