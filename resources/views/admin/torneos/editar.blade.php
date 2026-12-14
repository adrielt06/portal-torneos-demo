@extends('layouts.base')

@section('titulo', 'Editar torneo')

{{--
    GET /admin/torneos/{slug}/editar (R-PA-04) y las respuestas de error de POST (R-PA-05, incluidos los 409). Sin JavaScript.
    Variables:
      $torneo   array: slug, nombre, estado ('borrador'|'activo'|'comenzado'|'cancelado'), cancelado_motivo (texto o null),
                cancelado_en (texto dd/mm/aaaa HH:mm (hora de Argentina) o null), tiene_inscripciones (bool)
      $valores  array con los valores a mostrar (lo escrito si hubo error; si no, lo guardado). Claves: nombre, disciplina,
                descripcion, fecha_inicio (AAAA-MM-DD), titulares_por_equipo, permite_suplente (bool), cupo_equipos, cierre_inscripcion (AAAA-MM-DDTHH:MM)
      $aviso (texto o null), $error (null o ['codigo','mensaje']).
--}}
@section('contenido')
  @php
      $soloLectura = in_array($torneo['estado'], ['cancelado', 'comenzado'], true);
  @endphp
  <div class="lectura">
    <p class="volver-caja"><a class="volver" href="{{ url('/admin/torneos') }}"><svg class="icono" width="18" height="18" aria-hidden="true"><use href="#i-flecha-izq"/></svg>Volver a la lista de torneos</a></p>

    <h1>Editar: {{ $torneo['nombre'] }}</h1>

    @include('partials.aviso-datos')
    @include('amistades._mensajes')

    @if ($torneo['estado'] === 'cancelado')
        <section class="mensaje mensaje-aviso" aria-labelledby="cancelado-titulo">
            <h2 id="cancelado-titulo">Torneo cancelado</h2>
            <p>El torneo está cancelado: ya no se puede editar.</p>
            @if (! empty($torneo['cancelado_en']))
                <p>Cancelado el {{ $torneo['cancelado_en'] }}.</p>
            @endif
            <p>Motivo: {{ ! empty($torneo['cancelado_motivo']) ? $torneo['cancelado_motivo'] : 'sin motivo escrito' }}</p>
        </section>
    @elseif ($torneo['estado'] === 'comenzado')
        <p class="mensaje mensaje-aviso" role="status"><span class="etiqueta etiqueta-aviso">Solo lectura:</span> El torneo ya comenzó: ya no se puede editar.</p>
    @endif

    @include('admin.torneos._formulario', [
        'accion' => url('/admin/torneos/'.$torneo['slug'].'/editar'),
        'valores' => $valores,
        'soloLectura' => $soloLectura,
        'estructuraBloqueada' => ! empty($torneo['tiene_inscripciones']),
        'textoBoton' => 'Guardar cambios',
    ])
  </div>
@endsection
