@extends('layouts.base')

@section('titulo', $torneo->nombre)

{{--
    Sirve para GET /torneos/{slug} (reglamento vigente, con asistente) y para
    GET /torneos/{slug}/reglamento/{version} (sin asistente si no es la vigente).
    Variables:
      $torneo                  App\Models\Torneo
      $reglamento              App\Models\Reglamento con 'articulos' cargados (puede ser null si el torneo no tiene vigente)
      $esVigente               bool
      $haySesion               bool
      $consentimientoVigente   bool
      $esAdministrador         bool
      $claveIdempotencia       string (UUID v4 nuevo)
      $restantesHoy            int (para el administrador también es un número desde D-079)
--}}
@section('contenido')
    <p><a href="{{ url('/torneos') }}">Volver a la lista de torneos</a></p>

    <h1>{{ $torneo->nombre }}</h1>

    @if (session('mensaje'))
        <p class="mensaje" role="status">{{ session('mensaje') }}</p>
    @endif

    @include('partials.aviso-datos')

    <dl class="ficha">
        <div>
            <dt>Disciplina</dt>
            <dd>{{ $torneo->disciplina }}</dd>
        </div>
        <div>
            <dt>Fecha de inicio (ficticia)</dt>
            <dd>{{ $torneo->fecha_inicio?->format('Y-m-d') }}</dd>
        </div>
        <div>
            <dt>Descripción</dt>
            <dd>{{ $torneo->descripcion }}</dd>
        </div>
    </dl>

    @if ($reglamento === null)
        <p class="mensaje">Este torneo todavía no tiene un reglamento publicado.</p>
    @else
        @unless ($esVigente)
            <p class="aviso" role="note">
                <strong>Esta es una versión anterior del reglamento (versión {{ $reglamento->version }}).</strong>
                El asistente usa solo la versión vigente.
                <a href="{{ url('/torneos/'.$torneo->slug) }}">Ver el reglamento vigente</a>.
            </p>
        @endunless

        <section aria-labelledby="reglamento-titulo">
            <h2 id="reglamento-titulo">Reglamento, versión {{ $reglamento->version }}, publicado el {{ $reglamento->publicado_en?->format('Y-m-d') }}</h2>

            @foreach ($reglamento->articulos as $articulo)
                <article class="articulo" id="articulo-{{ $articulo->numero }}" aria-labelledby="articulo-{{ $articulo->numero }}-titulo">
                    <h3 id="articulo-{{ $articulo->numero }}-titulo">Artículo {{ $articulo->numero }}. {{ $articulo->titulo }}</h3>
                    <p>{{ $articulo->texto }}</p>
                </article>
            @endforeach
        </section>

        @if ($esVigente)
            @include('asistente.caja')
        @endif
    @endif
@endsection
