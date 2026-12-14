@extends('layouts.base')

@section('titulo', 'Estado del sitio')

@section('contenido')
  <div class="lectura">
    <h1>Estado del sitio</h1>

    <dl class="estado">
        <div>
            <dt>Nombre:</dt>
            <dd>{{ $nombre }}</dd>
        </div>
        <div>
            <dt>Sitio:</dt>
            <dd><span class="nivel">En línea</span></dd>
        </div>
        <div>
            <dt>Base de datos:</dt>
            <dd><span class="nivel {{ $base_disponible ? '' : 'critica' }}">{{ $base_disponible ? 'Disponible' : 'No disponible' }}</span></dd>
        </div>
        <div>
            <dt>Hora de la revisión:</dt>
            <dd>{{ $hora_argentina }} (hora de Argentina)</dd>
        </div>
    </dl>

    <p><a href="{{ route('inicio') }}">Volver al inicio</a></p>
  </div>
@endsection
