@extends('layouts.base')

@section('titulo', 'Inscriptos')

{{--
    GET /admin/torneos/{slug}/inscriptos (R-PA-06) y respuestas de error de descalificar (R-PA-08). Sin JavaScript.
    Solo apodos: nunca correos, edades ni números de usuario (D-118).
    Variables:
      $torneo  array: slug, nombre, estado ('borrador'|'activo'|'comenzado'|'cancelado'), ocupan (int), cupo (int o null),
               descalificados (int), bajas (int),
               cancelacion (null o ['en' => 'dd/mm/aaaa HH:mm (hora de Argentina)', 'por' => apodo, 'motivo' => texto o null])
      $inscripciones  lista de arrays, de la más antigua a la más nueva, máximo 300, cada una con:
               id (int, solo para la ruta del formulario), equipo (texto o null = Individual), estado ('activa'|'descalificada'),
               creada_en ('dd/mm/aaaa HH:mm (hora de Argentina)'), reglamento_version (int), reglamento_vigente (int o null),
               integrantes [['apodo', 'rol' => 'capitan'|'titular'|'suplente']],
               descalificacion (null o ['en' => texto, 'por' => apodo, 'motivo' => texto, 'libero_cupo' => bool])
      $truncado (bool: hay más de 300)
      $aviso (texto o null), $error (null o ['codigo','mensaje','inscripcion_id' => opcional]), $anterior (null o ['inscripcion_id', 'motivo']).
    Todo texto sale escapado con {{ }}.
--}}
@section('contenido')
  @php
      $roles = ['capitan' => 'Capitán', 'titular' => 'Titular', 'suplente' => 'Suplente'];
      $cancelado = $torneo['estado'] === 'cancelado';
      $erroresMotivo = ['motivo_invalido', 'motivo_con_datos_personales', 'confirmacion_requerida'];
  @endphp
  <div class="lectura">
    <p class="volver-caja"><a class="volver" href="{{ url('/admin/torneos') }}"><svg class="icono" width="18" height="18" aria-hidden="true"><use href="#i-flecha-izq"/></svg>Volver a la lista de torneos</a></p>

    <h1>Inscriptos: {{ $torneo['nombre'] }}</h1>

    @include('partials.aviso-datos')
    @include('amistades._mensajes')

    <section class="bloque" aria-labelledby="resumen-titulo">
        <h2 id="resumen-titulo">Resumen</h2>
        <dl class="ficha">
            <div><dt>Lugares ocupados</dt><dd>{{ $torneo['cupo'] !== null ? $torneo['ocupan'].' de '.$torneo['cupo'] : $torneo['ocupan'].' (sin cupo)' }}</dd></div>
            <div><dt>Equipos descalificados</dt><dd>{{ $torneo['descalificados'] }}</dd></div>
            <div><dt>Equipos que se dieron de baja</dt><dd>{{ $torneo['bajas'] }}</dd></div>
        </dl>
        <p class="ayuda">Acá se ven solo apodos. Los equipos dados de baja no se listan.</p>
        @if ($cancelado && ! empty($torneo['cancelacion']))
            <p class="mensaje mensaje-aviso" role="status" data-estado="cancelado">
                <span class="etiqueta etiqueta-aviso">Torneo cancelado.</span>
                El {{ $torneo['cancelacion']['en'] }}, por {{ $torneo['cancelacion']['por'] }}.
                Motivo: {{ ! empty($torneo['cancelacion']['motivo']) ? $torneo['cancelacion']['motivo'] : 'sin motivo escrito' }}
            </p>
        @elseif ($cancelado)
            <p class="mensaje mensaje-aviso" role="status" data-estado="cancelado"><span class="etiqueta etiqueta-aviso">Torneo cancelado.</span></p>
        @endif
    </section>

    @forelse ($inscripciones as $ins)
        @php
            $descalificada = $ins['estado'] === 'descalificada';
            $falloAca = ! empty($error) && (int) ($error['inscripcion_id'] ?? 0) === (int) $ins['id'];
            $motivoEscrito = (int) ($anterior['inscripcion_id'] ?? 0) === (int) $ins['id'] ? (string) ($anterior['motivo'] ?? '') : '';
            $errorMotivo = $falloAca && in_array($error['codigo'], ['motivo_invalido', 'motivo_con_datos_personales'], true);
            $rotulo = $ins['equipo'] ?? 'Individual';
        @endphp
        <section class="bloque" aria-labelledby="ins-{{ $ins['id'] }}-titulo" data-estado-inscripcion="{{ $ins['estado'] }}">
            <h2 id="ins-{{ $ins['id'] }}-titulo">{{ $rotulo }}</h2>
            <dl class="ficha">
                <div><dt>Estado</dt><dd><span class="chip">{{ $descalificada ? 'Descalificada' : 'Activa' }}</span></dd></div>
                <div><dt>Inscripta el</dt><dd>{{ $ins['creada_en'] }}</dd></div>
                <div><dt>Reglamento aceptado</dt><dd>Versión {{ $ins['reglamento_version'] }}@if (($ins['reglamento_vigente'] ?? null) !== null && (int) $ins['reglamento_vigente'] !== (int) $ins['reglamento_version']) (vigente: {{ $ins['reglamento_vigente'] }})@endif</dd></div>
            </dl>

            <h3>Integrantes</h3>
            <ul class="lista-integrantes">
                @foreach ($ins['integrantes'] as $integrante)
                    <li><span class="apodo">{{ $integrante['apodo'] }}</span> <span class="chip">{{ $roles[$integrante['rol']] ?? $integrante['rol'] }}</span></li>
                @endforeach
            </ul>

            @if ($descalificada && ! empty($ins['descalificacion']))
                @php $d = $ins['descalificacion']; @endphp
                <p class="mensaje mensaje-aviso">
                    <span class="etiqueta etiqueta-aviso">Descalificada</span>
                    el {{ $d['en'] }}, por {{ $d['por'] }}.
                    Motivo: {{ $d['motivo'] }}.
                    {{ ! empty($d['libero_cupo']) ? 'Su lugar en el cupo quedó libre.' : 'Su lugar en el cupo sigue ocupado.' }}
                </p>
            @elseif (! $descalificada && ! $cancelado)
                <details class="confirmar" @if ($falloAca && in_array($error['codigo'], $erroresMotivo, true)) open @endif>
                    <summary>Descalificar<span class="solo-lectores"> a {{ $rotulo }}</span></summary>
                    <form method="POST" action="{{ url('/admin/torneos/'.$torneo['slug'].'/inscripciones/'.$ins['id'].'/descalificar') }}" novalidate>
                        @csrf
                        <p class="ayuda">Se puede descalificar aunque el torneo ya haya empezado. No se puede deshacer.</p>
                        <p class="aviso" role="note">No escribas datos personales reales.</p>
                        <div class="campo">
                            <label for="desc-{{ $ins['id'] }}-motivo">Motivo de la descalificación</label>
                            <p class="ayuda" id="desc-{{ $ins['id'] }}-ayuda">Entre 10 y 300 caracteres, en una sola línea. Lo van a ver los integrantes del equipo.</p>
                            <input type="text" id="desc-{{ $ins['id'] }}-motivo" name="motivo" value="{{ $motivoEscrito }}" maxlength="300" required autocomplete="off"
                                   @if ($errorMotivo) aria-invalid="true" aria-describedby="error-pagina desc-{{ $ins['id'] }}-ayuda" @else aria-describedby="desc-{{ $ins['id'] }}-ayuda" @endif>
                        </div>
                        <div class="casilla">
                            <input type="checkbox" id="desc-{{ $ins['id'] }}-confirmar" name="confirmar" value="1" required>
                            <label for="desc-{{ $ins['id'] }}-confirmar">Entiendo que esto no se puede deshacer.</label>
                        </div>
                        <button type="submit" class="boton boton-peligro">Descalificar<span class="solo-lectores"> a {{ $rotulo }}</span></button>
                    </form>
                </details>
            @endif
        </section>
    @empty
        <p class="mensaje" role="status">Todavía no hay equipos inscriptos en este torneo.</p>
    @endforelse

    @if (! empty($truncado))
        <p class="mensaje mensaje-aviso" role="status">Se muestran los primeros 300.</p>
    @endif
  </div>
@endsection
