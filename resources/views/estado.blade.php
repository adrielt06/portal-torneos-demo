@extends('layouts.base')

@section('titulo', 'Estado del sitio')

@section('contenido')
    <h1>Estado del sitio</h1>

    <dl class="estado">
        <div>
            <dt>Nombre:</dt>
            <dd>{{ $nombre }}</dd>
        </div>
        <div>
            <dt>Sitio:</dt>
            <dd>En línea</dd>
        </div>
        <div>
            <dt>Base de datos:</dt>
            <dd>{{ $base_disponible ? 'Disponible' : 'No disponible' }}</dd>
        </div>
        <div>
            <dt>Hora de la revisión:</dt>
            <dd>{{ $hora_utc }} UTC</dd>
        </div>
    </dl>

    <p><a href="{{ route('inicio') }}">Volver al inicio</a></p>
@endsection
