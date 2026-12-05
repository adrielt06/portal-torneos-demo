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

    @include('partials.aviso-datos')
@endsection
