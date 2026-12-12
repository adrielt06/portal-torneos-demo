@extends('layouts.base')

@section('titulo', 'Crear torneo')

{{--
    GET /admin/torneos/nuevo (R-PA-02) y las respuestas de error de POST /admin/torneos (R-PA-03). Sin JavaScript.
    Variables: $claveEnvio (UUID v4 nuevo por carga), $anterior (array con lo escrito, o []), $aviso (texto o null),
    $error (null o ['codigo','mensaje']).
--}}
@section('contenido')
  <div class="lectura">
    <p class="volver-caja"><a class="volver" href="{{ url('/admin/torneos') }}"><svg class="icono" width="18" height="18" aria-hidden="true"><use href="#i-flecha-izq"/></svg>Volver a la lista de torneos</a></p>

    <h1>Crear torneo</h1>

    @include('partials.aviso-datos')
    @include('amistades._mensajes')

    <p>El torneo se crea como borrador: no lo ve nadie más hasta que cargues un reglamento y lo publiques.</p>

    @include('admin.torneos._formulario', [
        'accion' => url('/admin/torneos'),
        'valores' => $anterior ?? [],
        'claveEnvio' => $claveEnvio,
        'textoBoton' => 'Crear torneo',
    ])
  </div>
@endsection
