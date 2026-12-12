@extends('layouts.base')

@section('titulo', 'Inscripción')

{{--
    GET/POST /torneos/{slug}/inscripcion. Sin JavaScript.
    Variables: $torneo, $estado (data-estado), $equipo, $formulario, $aviso, $error, $anterior.
    Nuevas (panel del administrador): $estado también puede ser 'cancelado' (con $motivoCancelacion, texto o null, solo si la persona puede verlo)
    o 'descalificada' (con $motivoDescalificacion, texto o null, solo para integrantes de ese equipo);
    $avisoReglamento (null o ['version' => int, 'url' => reglamento vigente]) en la vista 'inscripto'.
--}}
@section('contenido')
  <div class="lectura" data-estado="{{ $estado }}">
    <p class="volver-caja"><a class="volver" href="{{ url('/torneos/'.$torneo->slug) }}"><svg class="icono" width="18" height="18" aria-hidden="true"><use href="#i-flecha-izq"/></svg>Volver al torneo</a></p>

    @php $roles = ['capitan' => 'Capitán', 'titular' => 'Titular', 'suplente' => 'Suplente']; @endphp

    <h1>Inscripción: {{ $torneo->nombre }}</h1>

    @include('partials.aviso-datos')
    @include('amistades._mensajes')

    @if ($estado === 'cancelado')
        <section class="bloque" aria-labelledby="cancelado-titulo">
            <h2 id="cancelado-titulo">Torneo cancelado</h2>
            <p class="mensaje mensaje-aviso" role="status">Este torneo fue cancelado.</p>
            @if (! empty($motivoCancelacion))
                <p>Motivo: {{ $motivoCancelacion }}</p>
            @endif
        </section>
    @elseif ($estado === 'descalificada')
        <section class="bloque" aria-labelledby="descalificada-titulo">
            <h2 id="descalificada-titulo">Equipo descalificado</h2>
            <p class="mensaje mensaje-aviso" role="status">Tu equipo fue descalificado de este torneo.</p>
            @if (! empty($motivoDescalificacion))
                <p>Motivo: {{ $motivoDescalificacion }}</p>
            @endif
        </section>
    @elseif ($estado === 'inscripto')
        @include('partials.aviso-reglamento')
        <section class="bloque" aria-labelledby="equipo-titulo">
            <h2 id="equipo-titulo">Estás inscripto</h2>
            <dl class="ficha">
                <div>
                    <dt>{{ $equipo['individual'] ? 'Modalidad' : 'Equipo' }}</dt>
                    <dd class="apodo">{{ $equipo['individual'] ? 'Individual' : $equipo['nombre'] }}</dd>
                </div>
                <div>
                    <dt>Tu rol</dt>
                    <dd>{{ $roles[$equipo['mi_rol']] ?? $equipo['mi_rol'] }}</dd>
                </div>
                <div>
                    <dt>Reglamento aceptado</dt>
                    <dd>Versión {{ $equipo['reglamento_version'] }}</dd>
                </div>
            </dl>

            <h3>Integrantes</h3>
            <ul class="lista-integrantes">
                @foreach ($equipo['integrantes'] as $integrante)
                    <li><span class="apodo">{{ $integrante['apodo'] }}</span> <span class="chip">{{ $roles[$integrante['rol']] ?? $integrante['rol'] }}</span></li>
                @endforeach
            </ul>

            @if ($equipo['puede_dar_de_baja'])
                <details class="confirmar">
                    <summary>Dar de baja la inscripción</summary>
                    <form method="POST" action="{{ url('/inscripciones/'.$equipo['inscripcion_id'].'/baja') }}">
                        @csrf
                        <input type="hidden" name="confirmar" value="1">
                        <p>Si das de baja la inscripción, se baja todo el equipo y el lugar queda libre. Tu equipo y sus integrantes dejan de aparecer en la lista.</p>
                        <button type="submit" class="boton boton-peligro">Sí, dar de baja la inscripción</button>
                    </form>
                </details>
            @endif
            @if ($equipo['puede_salir'])
                <details class="confirmar">
                    <summary>Salir del equipo</summary>
                    <form method="POST" action="{{ url('/inscripciones/'.$equipo['inscripcion_id'].'/salir') }}">
                        @csrf
                        <input type="hidden" name="confirmar" value="1">
                        <p>Si salís, dejás de formar parte del equipo. Si hay un suplente, pasa a ser titular.</p>
                        <button type="submit" class="boton boton-peligro">Sí, salir del equipo</button>
                    </form>
                </details>
            @endif
        </section>
    @elseif ($estado === 'no_habilitada')
        <p class="mensaje" role="status">Este torneo todavía no tiene inscripciones abiertas.</p>
    @elseif ($estado === 'cerrada')
        <p class="mensaje" role="status">Las inscripciones de este torneo están cerradas.</p>
    @elseif ($estado === 'cupo_completo')
        <section class="bloque" aria-labelledby="cupo-completo-titulo">
            <h2 id="cupo-completo-titulo">Cupo completo</h2>
            <p class="mensaje" role="status">El cupo de este torneo se completó.</p>
        </section>
    @elseif ($estado === 'sin_reglamento')
        <p class="mensaje" role="status">Este torneo todavía no tiene reglamento publicado.</p>
    @elseif ($estado === 'abierta')
        @php
            $f = $formulario;
            $requeridos = (int) $f['amigos_requeridos'];
            $faltan = (int) $f['faltan_amigos'];
            $previos = $anterior['integrantes'] ?? [];
        @endphp

        <section class="bloque" aria-labelledby="abierta-titulo">
            <h2 id="abierta-titulo">Inscripciones abiertas</h2>
            <dl class="ficha">
                <div>
                    <dt>Cierre</dt>
                    <dd>{{ $f['cierre_texto'] }}</dd>
                </div>
                @if ($f['cupo_libre'] !== null)
                    <div>
                        <dt>Lugares libres</dt>
                        <dd>{{ $f['cupo_libre'] }}</dd>
                    </div>
                @endif
                <div>
                    <dt>Modalidad</dt>
                    <dd>{{ $f['es_equipo'] ? 'Por equipos de '.$f['titulares_por_equipo'] : 'Individual' }}</dd>
                </div>
            </dl>

            @if ($f['es_equipo'] && $faltan > 0)
                <p class="mensaje mensaje-aviso" role="status" data-faltan-amigos="{{ $faltan }}">
                    <span class="etiqueta etiqueta-aviso">Atención:</span>
                    Para inscribir un equipo necesitás {{ $requeridos }} {{ $requeridos === 1 ? 'amigo' : 'amigos' }} y te {{ $faltan === 1 ? 'falta 1' : 'faltan '.$faltan }}.
                    <a href="{{ url('/amigos') }}">Ir a Amigos para enviar solicitudes</a>.
                </p>
            @else
                <form method="POST" action="{{ url('/torneos/'.$torneo->slug.'/inscripcion') }}" novalidate>
                    @csrf
                    <input type="hidden" name="reglamento_version" value="{{ $f['reglamento_version'] }}">
                    <input type="hidden" name="clave_envio" value="{{ $f['clave_envio'] }}">

                    <p class="aviso" role="note">Usá nombres inventados. No escribas datos reales.</p>

                    @if ($f['es_equipo'])
                        <div class="campo">
                            <label for="nombre_equipo">Nombre del equipo (inventado)</label>
                            <p class="ayuda" id="nombre_equipo-ayuda">De 3 a 40 caracteres: letras, números, espacios, guion, guion bajo o punto.</p>
                            <input type="text" id="nombre_equipo" name="nombre_equipo" value="{{ $anterior['nombre_equipo'] ?? '' }}" maxlength="80" required autocomplete="off" aria-describedby="nombre_equipo-ayuda">
                        </div>

                        @for ($i = 0; $i < $requeridos; $i++)
                            <div class="campo">
                                <label for="integrante-{{ $i }}">Integrante {{ $i + 1 }} (de tus amigos)</label>
                                <select id="integrante-{{ $i }}" name="integrantes[]" required>
                                    <option value="">Elegí un amigo</option>
                                    @foreach ($f['amigos'] as $amigo)
                                        <option value="{{ $amigo['id'] }}" @selected((string) ($previos[$i] ?? '') === (string) $amigo['id'])>{{ $amigo['apodo'] }}</option>
                                    @endforeach
                                </select>
                            </div>
                        @endfor

                        @if ($f['permite_suplente'])
                            <div class="campo">
                                <label for="suplente">Suplente (opcional)</label>
                                <p class="ayuda" id="suplente-ayuda">Tiene que ser otro amigo, distinto de los integrantes ya elegidos.</p>
                                <select id="suplente" name="suplente" aria-describedby="suplente-ayuda">
                                    <option value="">Sin suplente</option>
                                    @foreach ($f['amigos'] as $amigo)
                                        <option value="{{ $amigo['id'] }}" @selected((string) ($anterior['suplente'] ?? '') === (string) $amigo['id'])>{{ $amigo['apodo'] }}</option>
                                    @endforeach
                                </select>
                            </div>
                        @endif
                    @else
                        <p>Te inscribís vos solo, como participante individual.</p>
                    @endif

                    <div class="campo campo-casilla">
                        <div class="casilla">
                            <input type="checkbox" id="acepta_reglamento" name="acepta_reglamento" value="1" required>
                            <label for="acepta_reglamento">Leí y acepto el <a href="{{ $f['reglamento_url'] }}" target="_blank" rel="noopener">reglamento del torneo, versión {{ $f['reglamento_version'] }} (se abre en otra pestaña)</a></label>
                        </div>
                    </div>

                    <button type="submit" class="boton">Inscribirme</button>
                </form>
            @endif
        </section>
    @endif
  </div>
@endsection
