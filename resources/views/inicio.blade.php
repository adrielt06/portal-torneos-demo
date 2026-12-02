@extends('layouts.base')

@section('titulo', 'Inicio')

@section('contenido')
    <h1>Inicio</h1>

    @if (session('mensaje'))
        <p class="mensaje" role="status">{{ session('mensaje') }}</p>
    @endif

    @include('partials.aviso-datos')

    @if ($apodo !== null)
        <p>Sesión iniciada como <strong class="apodo">{{ $apodo }}</strong>.</p>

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
@endsection
