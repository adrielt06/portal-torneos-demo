@extends('layouts.base')

@section('titulo', 'Inicio')

@section('contenido')
    <div class="heroe">
        <div class="heroe-texto">
            <h1>Inicio</h1>

            @if (session('mensaje'))
                <p class="mensaje" role="status">{{ session('mensaje') }}</p>
            @endif

            @if ($apodo !== null)
                <p class="sesion">Sesión iniciada como <strong class="apodo">{{ $apodo }}</strong>.</p>

                <form method="POST" action="{{ route('salida') }}">
                    @csrf
                    <button type="submit" class="boton boton-secundario">Salir</button>
                </form>
            @else
                <p>No iniciaste sesión. Creá una cuenta de prueba o ingresá con una que ya tengas.</p>

                <p class="acciones">
                    <a class="boton" href="{{ route('registro') }}">Crear cuenta</a>
                    <a class="boton boton-secundario" href="{{ route('ingreso') }}">Ingresar</a>
                </p>
            @endif
        </div>

        <svg class="heroe-arte" width="360" height="297" viewBox="0 0 460 380" role="img" aria-label="Ilustración: trofeo y portadas de tres torneos"><use href="#arte-heroe"/></svg>
    </div>

    @if (isset($torneos) && $torneos->isNotEmpty())
        <section class="carrusel" aria-roledescription="carrusel" aria-labelledby="carrusel-titulo" data-carrusel>
            <div class="carrusel-cabeza">
                <h2 id="carrusel-titulo">Torneos destacados</h2>
                <div class="carrusel-controles" data-controles hidden>
                    <button type="button" class="ctrl" data-accion="anterior" aria-label="Torneo anterior"><svg class="icono" width="20" height="20" aria-hidden="true"><use href="#i-flecha-izq"/></svg></button>
                    <button type="button" class="ctrl" data-accion="siguiente" aria-label="Torneo siguiente"><svg class="icono flip" width="20" height="20" aria-hidden="true"><use href="#i-flecha-izq"/></svg></button>
                </div>
            </div>

            <ul class="carrusel-pista" data-pista tabindex="0" aria-label="Lista de torneos destacados; desplazá hacia los costados">
                @foreach ($torneos as $torneo)
                    @php
                        $d = \Illuminate\Support\Str::lower(\Illuminate\Support\Str::ascii((string) $torneo->disciplina));
                        $portada = $torneo->reglamentoVigente === null ? 'portada-vacia'
                            : (str_contains($d, 'shooter') ? 'portada-shooter'
                            : (str_contains($d, 'futbol') ? 'portada-futbol'
                            : (str_contains($d, 'carta') ? 'portada-cartas' : 'portada-general')));
                    @endphp
                    <li class="diapo tarjeta" aria-roledescription="diapositiva" aria-label="{{ $loop->iteration }} de {{ $loop->count }}">
                        <svg class="portada" width="320" height="180" viewBox="0 0 400 225" preserveAspectRatio="xMidYMid slice" aria-hidden="true" focusable="false"><use href="#{{ $portada }}"/></svg>
                        <div class="cuerpo">
                            <h3><a href="{{ route('torneos.mostrar', $torneo->slug) }}">{{ $torneo->nombre }}</a></h3>
                            <p class="detalle">
                                <span class="chip"><svg class="icono" width="16" height="16" aria-hidden="true"><use href="#i-mando"/></svg>{{ $torneo->disciplina }}</span>
                            </p>
                        </div>
                    </li>
                @endforeach
            </ul>

            <div class="puntitos" data-puntitos hidden></div>
        </section>
    @endif

    @include('partials.aviso-datos')

    <script src="{{ asset('js/carrusel.js') }}?v={{ @filemtime(public_path('js/carrusel.js')) }}" defer></script>
@endsection
