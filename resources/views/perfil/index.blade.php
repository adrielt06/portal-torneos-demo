@extends('layouts.base')

@section('titulo', 'Mi perfil')

{{--
    GET /perfil y las respuestas 409 y 429 de POST /perfil/apodo. Sin JavaScript.
    Variables:
      $apodo, $correo, $fechaAlta (dd/mm/aaaa), $reglasVersion, $reglasFecha (dd/mm/aaaa).
      $bloqueo: null, o ['codigo' => 'apodo_bloqueado'|'apodo_espera', 'mensaje' => texto]. Con bloqueo no hay formulario.
      $historial: filas ya ordenadas y con el tope aplicado:
        ['inscripcion_id', 'torneo_nombre', 'torneo_slug', 'disciplina', 'fecha_inicio' (dd/mm/aaaa),
         'equipo' (texto o null), 'mi_rol', 'companeros' => [['apodo', 'rol']], 'situacion' => 'baja'|'comenzado'|'por_jugarse'|'descalificada';
         opcionales: 'torneo_cancelado' (bool), 'motivo_cancelacion', 'motivo_descalificacion' (textos o null)].
      $aviso (texto o null), $error (null o ['codigo','mensaje']), $anterior (['apodo' => lo escrito]).
    Todo texto sale escapado con {{ }}.
--}}
@section('contenido')
  @php
      $roles = ['capitan' => 'Capitán', 'titular' => 'Titular', 'suplente' => 'Suplente'];
      $situaciones = ['baja' => 'Dada de baja', 'comenzado' => 'Ya comenzó', 'por_jugarse' => 'Por jugarse', 'descalificada' => 'Descalificada'];
      $errorDeCampo = ! empty($error) && in_array($error['codigo'], ['apodo_invalido', 'apodo_prohibido', 'apodo_tomado'], true);
      $escrito = $anterior['apodo'] ?? '';
      $escrito = is_string($escrito) ? $escrito : '';
  @endphp

  <div class="lectura">
    <h1>Mi perfil</h1>

    @include('partials.aviso-datos')
    @include('amistades._mensajes')

    <section class="bloque" aria-labelledby="datos-titulo">
        <h2 id="datos-titulo">Mis datos</h2>
        <dl class="ficha">
            <div>
                <dt>Apodo</dt>
                <dd class="apodo">{{ $apodo }}</dd>
            </div>
            <div>
                <dt>Correo</dt>
                <dd class="apodo">{{ $correo }}</dd>
            </div>
            <div>
                <dt>Cuenta creada el</dt>
                <dd>{{ $fechaAlta }}</dd>
            </div>
            <div>
                <dt>Reglas de uso aceptadas</dt>
                <dd>Versión {{ $reglasVersion }}, el {{ $reglasFecha }}</dd>
            </div>
        </dl>
    </section>

    <section class="bloque" aria-labelledby="apodo-titulo">
        <h2 id="apodo-titulo">Cambiar apodo</h2>

        @if (! empty($bloqueo))
            <p class="mensaje mensaje-aviso" data-estado="{{ $bloqueo['codigo'] }}"><span class="etiqueta">Por ahora no se puede:</span> {{ $bloqueo['mensaje'] }}</p>
            @if ($bloqueo['codigo'] === 'apodo_bloqueado')
                <p class="ayuda">Ese bloqueo termina cuando comienza el torneo, o antes si das de baja la inscripción o salís del equipo desde <a href="{{ url('/mis-inscripciones') }}">Mis inscripciones</a>.</p>
            @endif
        @else
            <form method="POST" action="{{ url('/perfil/apodo') }}" novalidate>
                @csrf
                <div class="campo">
                    <label for="apodo">Apodo nuevo (inventado)</label>
                    <p class="ayuda" id="apodo-ayuda">De 3 a 30 caracteres: letras, números, espacios o los símbolos . _ - ! ? * + $ &amp; ~ ^</p>
                    <p class="ayuda" id="apodo-espera">Después de cambiarlo vas a tener que esperar 7 días para volver a hacerlo.</p>
                    @if ($errorDeCampo)
                        <p class="error-campo" id="apodo-error"><span class="etiqueta">Error:</span> {{ $error['mensaje'] }}</p>
                    @endif
                    <input type="text" id="apodo" name="apodo" value="{{ $escrito }}" required maxlength="60" autocomplete="off" spellcheck="false"
                           @if ($errorDeCampo) aria-invalid="true" aria-describedby="apodo-ayuda apodo-espera apodo-error" @else aria-describedby="apodo-ayuda apodo-espera" @endif>
                </div>
                <button type="submit" class="boton">Cambiar apodo</button>
            </form>
        @endif
    </section>

    <section aria-labelledby="historial-titulo">
        <h2 id="historial-titulo">Mi historial de torneos</h2>

        @forelse ($historial as $fila)
            <article class="bloque" aria-labelledby="hist-{{ $fila['inscripcion_id'] }}-titulo">
                <h3 id="hist-{{ $fila['inscripcion_id'] }}-titulo"><a href="{{ url('/torneos/'.$fila['torneo_slug']) }}">{{ $fila['torneo_nombre'] }}</a></h3>
                <dl class="ficha">
                    <div>
                        <dt>Disciplina</dt>
                        <dd>{{ $fila['disciplina'] }}</dd>
                    </div>
                    <div>
                        <dt>Fecha de inicio</dt>
                        <dd>{{ $fila['fecha_inicio'] }}</dd>
                    </div>
                    <div>
                        <dt>Equipo</dt>
                        <dd class="apodo">{{ $fila['equipo'] ?? 'Individual' }}</dd>
                    </div>
                    <div>
                        <dt>Mi rol</dt>
                        <dd>{{ $roles[$fila['mi_rol']] ?? $fila['mi_rol'] }}</dd>
                    </div>
                    <div>
                        <dt>Situación</dt>
                        <dd data-situacion="{{ $fila['situacion'] }}">{{ $situaciones[$fila['situacion']] ?? $fila['situacion'] }}</dd>
                    </div>
                    @if (! empty($fila['torneo_cancelado']))
                        <div>
                            <dt>Torneo</dt>
                            <dd data-torneo-cancelado>Torneo cancelado</dd>
                        </div>
                        @if (! empty($fila['motivo_cancelacion']))
                            <div>
                                <dt>Motivo de la cancelación</dt>
                                <dd>{{ $fila['motivo_cancelacion'] }}</dd>
                            </div>
                        @endif
                    @endif
                    @if ($fila['situacion'] === 'descalificada' && ! empty($fila['motivo_descalificacion']))
                        <div>
                            <dt>Motivo de la descalificación</dt>
                            <dd>{{ $fila['motivo_descalificacion'] }}</dd>
                        </div>
                    @endif
                </dl>

                @if ($fila['situacion'] !== 'baja' && ! empty($fila['equipo']) && ! empty($fila['companeros']))
                    <h4>Compañeros</h4>
                    <ul class="lista-integrantes">
                        @foreach ($fila['companeros'] as $companero)
                            <li><span class="apodo">{{ $companero['apodo'] }}</span> <span class="chip">{{ $roles[$companero['rol']] ?? $companero['rol'] }}</span></li>
                        @endforeach
                    </ul>
                @endif
            </article>
        @empty
            <p class="mensaje">Todavía no participaste en ningún torneo. <a href="{{ url('/torneos') }}">Ver los torneos</a>.</p>
        @endforelse
    </section>
  </div>
@endsection
