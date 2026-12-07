@extends('layouts.base')

@section('titulo', 'Mis inscripciones')

{{--
    GET /mis-inscripciones. Sin JavaScript.
    Variables: $inscripciones, $aviso, $error.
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
                    <dd data-estado-inscripcion="{{ $ins['estado'] }}">{{ $ins['estado'] === 'activa' ? 'Activa' : 'Dada de baja' }}</dd>
                </div>
            </dl>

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
