@extends('layouts.base')

@section('titulo', 'Mis inscripciones')

{{--
    GET /mis-inscripciones. Sin JavaScript.
    Variables: $inscripciones, $aviso, $error. Cada fila puede traer además: estado 'descalificada', torneo_cancelado (bool),
    motivo_cancelacion (texto o null), motivo_descalificacion (texto o null), aviso_reglamento (null o ['version','url']).
--}}
@section('contenido')
  <div class="lectura">
    <h1>Mis inscripciones</h1>

    @include('partials.aviso-datos')
    @include('amistades._mensajes')

    @php $roles = ['capitan' => 'Capitán', 'titular' => 'Titular', 'suplente' => 'Suplente']; @endphp

    @forelse ($inscripciones as $ins)
        <section class="bloque" aria-labelledby="ins-{{ $ins['inscripcion_id'] }}-titulo">
            <h2 id="ins-{{ $ins['inscripcion_id'] }}-titulo"><a href="{{ url('/torneos/'.$ins['torneo_slug']) }}">{{ $ins['torneo_nombre'] }}</a></h2>
            <dl class="ficha">
                <div>
                    <dt>Equipo</dt>
                    <dd class="apodo">{{ $ins['equipo'] ?? 'Individual' }}</dd>
                </div>
                <div>
                    <dt>Tu rol</dt>
                    <dd>{{ $roles[$ins['mi_rol']] ?? $ins['mi_rol'] }}</dd>
                </div>
                <div>
                    <dt>Estado</dt>
                    <dd data-estado-inscripcion="{{ $ins['estado'] }}">{{ ['activa' => 'Activa', 'descalificada' => 'Descalificada'][$ins['estado']] ?? 'Dada de baja' }}</dd>
                </div>
                @if (! empty($ins['torneo_cancelado']))
                    <div>
                        <dt>Torneo</dt>
                        <dd data-torneo-cancelado>Torneo cancelado</dd>
                    </div>
                    @if (! empty($ins['motivo_cancelacion']))
                        <div>
                            <dt>Motivo de la cancelación</dt>
                            <dd>{{ $ins['motivo_cancelacion'] }}</dd>
                        </div>
                    @endif
                @endif
                @if ($ins['estado'] === 'descalificada' && ! empty($ins['motivo_descalificacion']))
                    <div>
                        <dt>Motivo de la descalificación</dt>
                        <dd>{{ $ins['motivo_descalificacion'] }}</dd>
                    </div>
                @endif
            </dl>

            @php $avisoReglamento = $ins['aviso_reglamento'] ?? null; @endphp
            @include('partials.aviso-reglamento')

            @if (! empty($ins['integrantes']))
                <h3>Integrantes</h3>
                <ul class="lista-integrantes">
                    @foreach ($ins['integrantes'] as $integrante)
                        <li><span class="apodo">{{ $integrante['apodo'] }}</span> <span class="chip">{{ $roles[$integrante['rol']] ?? $integrante['rol'] }}</span></li>
                    @endforeach
                </ul>
            @endif

            @if (! empty($ins['puede_dar_de_baja']))
                <details class="confirmar">
                    <summary>Dar de baja la inscripción</summary>
                    <form method="POST" action="{{ url('/inscripciones/'.$ins['inscripcion_id'].'/baja') }}">
                        @csrf
                        <input type="hidden" name="confirmar" value="1">
                        <p>Si das de baja la inscripción, se baja todo el equipo y el lugar queda libre.</p>
                        <button type="submit" class="boton boton-peligro">Sí, dar de baja<span class="solo-lectores"> la inscripción en {{ $ins['torneo_nombre'] }}</span></button>
                    </form>
                </details>
            @endif
            @if (! empty($ins['puede_salir']))
                <details class="confirmar">
                    <summary>Salir del equipo</summary>
                    <form method="POST" action="{{ url('/inscripciones/'.$ins['inscripcion_id'].'/salir') }}">
                        @csrf
                        <input type="hidden" name="confirmar" value="1">
                        <p>Si salís, dejás de formar parte del equipo. Si hay un suplente, pasa a ser titular.</p>
                        <button type="submit" class="boton boton-peligro">Sí, salir del equipo<span class="solo-lectores"> de {{ $ins['torneo_nombre'] }}</span></button>
                    </form>
                </details>
            @endif
        </section>
    @empty
        <p class="mensaje" role="status">Todavía no te inscribiste en ningún torneo. Mirá la <a href="{{ url('/torneos') }}">lista de torneos</a>.</p>
    @endforelse
  </div>
@endsection
