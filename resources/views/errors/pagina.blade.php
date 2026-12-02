@extends('layouts.base')

@section('titulo', $titulo)

@section('contenido')
    <h1>{{ $titulo }}</h1>

    <p class="mensaje mensaje-error" role="alert"><span class="etiqueta">Error {{ $codigo }}:</span> {{ $mensaje }}</p>

    <p><a class="boton" href="{{ route('inicio') }}">Ir al inicio</a></p>
@endsection
