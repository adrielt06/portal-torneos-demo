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
    @php
        // Portada genérica propia (SVG en línea), elegida según la disciplina.
        $d = \Illuminate\Support\Str::lower(\Illuminate\Support\Str::ascii((string) $torneo->disciplina));
        $portada = $reglamento === null ? 'portada-vacia'
            : (str_contains($d, 'shooter') ? 'portada-shooter'
            : (str_contains($d, 'futbol') ? 'portada-futbol'
            : (str_contains($d, 'carta') ? 'portada-cartas' : 'portada-general')));
    @endphp

    <div class="banner"><svg viewBox="0 0 400 225" preserveAspectRatio="xMidYMid meet" aria-hidden="true" focusable="false"><use href="#{{ $portada }}" width="400" height="225"/></svg></div>

    <p class="volver-caja"><a class="volver" href="{{ url('/torneos') }}"><svg class="icono" width="18" height="18" aria-hidden="true"><use href="#i-flecha-izq"/></svg>Volver a la lista de torneos</a></p>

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

        <div class="dos-columnas @unless ($esVigente) una-columna @endunless">
            <section aria-labelledby="reglamento-titulo">
                <h2 id="reglamento-titulo">Reglamento, versión {{ $reglamento->version }}, publicado el {{ $reglamento->publicado_en?->format('Y-m-d') }}</h2>

                @foreach ($reglamento->articulos as $articulo)
                    <article class="articulo" id="articulo-{{ $articulo->numero }}" aria-labelledby="articulo-{{ $articulo->numero }}-titulo">
                        <div class="num" aria-hidden="true">{{ $articulo->numero }}</div>
                        <div>
                            <h3 id="articulo-{{ $articulo->numero }}-titulo">Artículo {{ $articulo->numero }}. {{ $articulo->titulo }}</h3>
                            <p>{{ $articulo->texto }}</p>
                        </div>
                    </article>
                @endforeach
            </section>

            @if ($esVigente)
                @include('asistente.caja')
            @endif
        </div>
    @endif
@endsection
