@extends('layouts.base')

@section('titulo', 'Crear publicación')

{{--
    GET /admin/publicaciones/nueva (R-PU-05) y respuestas de error de POST (R-PU-06).
    Variables: $clave_envio (UUID v4 nuevo por carga), $torneos (lista de ['slug','nombre','estado']),
    $anterior (array con lo escrito, o []), $aviso (texto o null), $error (null o ['codigo','mensaje']).
--}}
@section('contenido')
  <div class="lectura">
    <p class="volver-caja"><a class="volver" href="{{ route('admin.publicaciones.index') }}"><svg class="icono" width="18" height="18" aria-hidden="true"><use href="#i-flecha-izq"/></svg>Volver a la lista de publicaciones</a></p>

    <h1>Crear publicación</h1>

    @include('partials.aviso-datos')
    @include('amistades._mensajes')

    @include('admin.publicaciones._formulario', [
        'accion' => route('admin.publicaciones.guardar'),
        'valores' => $anterior ?? [],
        'claveEnvio' => $clave_envio,
        'torneos' => $torneos,
        'textoBoton' => 'Crear publicación',
    ])
  </div>
@endsection
