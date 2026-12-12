@extends('layouts.base')

@section('titulo', 'Administrar torneos')

{{--
    GET /admin/torneos (R-PA-01) y respuestas de error de cancelar y publicar. Sin JavaScript.
    Variables:
      $torneos  lista de arrays (ya ordenada, máximo 30), cada uno con:
                slug, nombre, disciplina, fecha_inicio (dd/mm/aaaa),
                estado ('borrador'|'activo'|'comenzado'|'cancelado'),
                ocupan (int: equipos que ocupan lugar), cupo (int o null),
                reglamento_version (int o null),
                puede_editar (bool: borrador o activo no comenzado), puede_cancelar (bool: no cancelado),
                puede_publicar (bool: borrador)
      $aviso (texto o null), $error (null o ['codigo','mensaje','slug' => torneo del formulario que falló, 'accion' => 'cancelar'|'publicar'; ambas opcionales]),
      $anterior (null o ['slug' => ..., 'motivo' => lo escrito]).
    Todo texto sale escapado con {{ }}.
--}}
@section('contenido')
  @php
      $estados = ['borrador' => 'Borrador', 'activo' => 'Activo', 'comenzado' => 'Comenzado', 'cancelado' => 'Cancelado'];
      $erroresMotivo = ['motivo_invalido', 'motivo_con_datos_personales', 'confirmacion_requerida'];
  @endphp
  <div class="lectura">
    <h1>Administrar torneos</h1>

    @include('partials.aviso-datos')
    @include('amistades._mensajes')

    <p class="acciones"><a class="boton" href="{{ url('/admin/torneos/nuevo') }}">Crear torneo</a></p>

    @forelse ($torneos as $t)
        @php
            $slug = $t['slug'];
            $esBorrador = $t['estado'] === 'borrador';
            $falloAca = ! empty($error) && ($error['slug'] ?? null) === $slug;
            $motivoEscrito = ($anterior['slug'] ?? null) === $slug ? (string) ($anterior['motivo'] ?? '') : '';
            $errorMotivo = $falloAca && in_array($error['codigo'], ['motivo_invalido', 'motivo_con_datos_personales'], true);
        @endphp
        <section class="bloque" aria-labelledby="t-{{ $slug }}-titulo" data-torneo-estado="{{ $t['estado'] }}">
            <h2 id="t-{{ $slug }}-titulo">{{ $t['nombre'] }}</h2>
            <dl class="ficha">
                <div><dt>Disciplina</dt><dd>{{ $t['disciplina'] }}</dd></div>
                <div><dt>Fecha de inicio</dt><dd>{{ $t['fecha_inicio'] }}</dd></div>
                <div><dt>Estado</dt><dd><span class="chip">{{ $estados[$t['estado']] ?? $t['estado'] }}</span></dd></div>
                <div><dt>Lugares ocupados</dt><dd>{{ $t['cupo'] !== null ? $t['ocupan'].' de '.$t['cupo'] : $t['ocupan'].' (sin cupo)' }}</dd></div>
                <div><dt>Reglamento</dt><dd>{{ $t['reglamento_version'] !== null ? 'Sí (versión '.$t['reglamento_version'].')' : 'No' }}</dd></div>
            </dl>

            <p class="acciones">
                @if (! empty($t['puede_editar']))
                    <a class="boton boton-secundario" href="{{ url('/admin/torneos/'.$slug.'/editar') }}">Editar<span class="solo-lectores"> {{ $t['nombre'] }}</span></a>
                @endif
                <a class="boton boton-secundario" href="{{ url('/admin/torneos/'.$slug.'/reglamento') }}">Reglamento<span class="solo-lectores"> de {{ $t['nombre'] }}</span></a>
                <a class="boton boton-secundario" href="{{ url('/admin/torneos/'.$slug.'/inscriptos') }}">Inscriptos<span class="solo-lectores"> de {{ $t['nombre'] }}</span></a>
            </p>

            @if (! empty($t['puede_publicar']))
                @php $sinReglamento = $t['reglamento_version'] === null; @endphp
                <details class="confirmar" @if ($falloAca && $error['codigo'] === 'confirmacion_requerida' && ($error['accion'] ?? '') === 'publicar') open @endif>
                    <summary>Publicar torneo<span class="solo-lectores"> {{ $t['nombre'] }}</span></summary>
                    <form method="POST" action="{{ url('/admin/torneos/'.$slug.'/publicar') }}">
                        @csrf
                        @if ($sinReglamento)
                            <p class="ayuda" id="pub-{{ $slug }}-ayuda">Cargá y guardá un reglamento válido antes de publicar.</p>
                        @endif
                        <div class="casilla">
                            <input type="checkbox" id="pub-{{ $slug }}-confirmar" name="confirmar" value="1" required @disabled($sinReglamento)>
                            <label for="pub-{{ $slug }}-confirmar">Entiendo que el torneo pasa a ser público y no se puede volver a borrador.</label>
                        </div>
                        <button type="submit" class="boton" @disabled($sinReglamento) @if ($sinReglamento) aria-describedby="pub-{{ $slug }}-ayuda" @endif>Publicar torneo<span class="solo-lectores"> {{ $t['nombre'] }}</span></button>
                    </form>
                </details>
            @endif

            @if (! empty($t['puede_cancelar']))
                <details class="confirmar" @if ($falloAca && in_array($error['codigo'], $erroresMotivo, true) && ($error['accion'] ?? 'cancelar') === 'cancelar') open @endif>
                    <summary>Cancelar el torneo<span class="solo-lectores"> {{ $t['nombre'] }}</span></summary>
                    <form method="POST" action="{{ url('/admin/torneos/'.$slug.'/cancelar') }}" novalidate>
                        @csrf
                        <p class="ayuda">Las inscripciones no se modifican, pero el torneo ya no acepta movimientos nuevos. No se puede deshacer.</p>
                        <p class="aviso" role="note">No escribas datos personales reales.</p>
                        <div class="campo">
                            <label for="can-{{ $slug }}-motivo">Motivo de la cancelación{{ $esBorrador ? ' (opcional en un borrador)' : '' }}</label>
                            <p class="ayuda" id="can-{{ $slug }}-ayuda">{{ $esBorrador ? 'Podés dejarlo vacío. Si lo escribís, tiene' : 'Tiene' }} entre 10 y 300 caracteres, en una sola línea. Lo van a ver las personas inscriptas.</p>
                            <input type="text" id="can-{{ $slug }}-motivo" name="motivo" value="{{ $motivoEscrito }}" maxlength="300" autocomplete="off" @unless ($esBorrador) required @endunless
                                   @if ($errorMotivo) aria-invalid="true" aria-describedby="error-pagina can-{{ $slug }}-ayuda" @else aria-describedby="can-{{ $slug }}-ayuda" @endif>
                        </div>
                        <div class="casilla">
                            <input type="checkbox" id="can-{{ $slug }}-confirmar" name="confirmar" value="1" required>
                            <label for="can-{{ $slug }}-confirmar">Entiendo que esto no se puede deshacer.</label>
                        </div>
                        <button type="submit" class="boton boton-peligro">Cancelar torneo<span class="solo-lectores"> {{ $t['nombre'] }}</span></button>
                    </form>
                </details>
            @endif
        </section>
    @empty
        <p class="mensaje" role="status">Todavía no hay torneos. Creá el primero con el botón "Crear torneo".</p>
    @endforelse
  </div>
@endsection
