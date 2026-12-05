@extends('layouts.base')

@section('titulo', $titulo)

@section('contenido')
    <div class="error-pagina">
        <div>
            <h1>{{ $titulo }}</h1>

            <p class="mensaje mensaje-error" role="alert"><svg class="icono" aria-hidden="true"><use href="#i-error"/></svg><span><span class="etiqueta">Error {{ $codigo }}:</span> {{ $mensaje }}</span></p>

            <p><a class="boton" href="{{ route('inicio') }}">Ir al inicio</a></p>
        </div>

        <svg viewBox="0 0 360 300" role="img" aria-label="Ilustración: mira fuera de foco"><use href="#arte-error"/></svg>
    </div>
@endsection
