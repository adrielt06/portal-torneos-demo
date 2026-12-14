@extends('layouts.base')

@section('titulo', 'Editar publicación')

{{--
    GET /admin/publicaciones/{id}/editar (R-PU-07) y respuestas de error de POST (R-PU-08, incluido el 409).
    Variables: $publicacion (id, tipo, titulo, texto, fecha_evento datetime-local o '', torneo nombre o null, oculta bool, version int),
    $anterior (array con lo escrito si hubo error, o []), $aviso (texto o null), $error (null o ['codigo','mensaje']).
--}}
@section('contenido')
  <div class="lectura">
    <p class="volver-caja"><a class="volver" href="{{ route('admin.publicaciones.index') }}"><svg class="icono" width="18" height="18" aria-hidden="true"><use href="#i-flecha-izq"/></svg>Volver a la lista de publicaciones</a></p>

    <h1>Editar publicación</h1>

    @include('partials.aviso-datos')
    @include('amistades._mensajes')

    @if (! empty($publicacion['oculta']))
        <p class="mensaje mensaje-aviso" role="status"><span class="etiqueta etiqueta-aviso">Oculta:</span> Esta publicación no se ve en el sitio. Podés editarla igual y mostrarla desde la lista.</p>
    @endif

    @include('admin.publicaciones._formulario', [
        'accion' => route('admin.publicaciones.actualizar', ['id' => $publicacion['id']]),
        'valores' => ! empty($anterior) ? array_merge($anterior, ['tipo' => $publicacion['tipo'] ?? '', 'torneo' => $publicacion['torneo'] ?? null]) + $publicacion : $publicacion,
        'editando' => true,
        'versionBase' => $publicacion['version'],
        'textoBoton' => 'Guardar cambios',
    ])
  </div>
@endsection
