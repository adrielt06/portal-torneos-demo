@extends('layouts.base')

@section('titulo', $torneo->nombre)

{{--
    Sirve para GET /torneos/{slug} (reglamento vigente, con asistente) y para
    GET /torneos/{slug}/reglamento/{version} (sin asistente si no es la vigente).
    Variables:
      $torneo                  App\Models\Torneo
      $reglamento              App\Models\Reglamento con 'articulos' cargados (puede ser null si el torneo no tiene vigente)
      $esVigente               bool
      $haySesion               bool
      $consentimientoVigente   bool
      $esAdministrador         bool
      $claveIdempotencia       string (UUID v4 nuevo)
      $restantesHoy            int (para el administrador también es un número desde D-079)
      $inscripcionPublica['estado'] puede ser también 'cancelado' (con prioridad); entonces
        $inscripcionPublica['motivo_cancelacion'] (texto o null: solo viene para quien puede verlo, RN-PA-06)
      $avisoReglamento         null o ['version' => int, 'url' => reglamento vigente] (RN-PA-12)
--}}
@section('contenido')
    @php
        // Portada genérica propia (SVG en línea), elegida según la disciplina.
        $d = \Illuminate\Support\Str::lower(\Illuminate\Support\Str::ascii((string) $torneo->disciplina));
        $portada = $reglamento === null ? 'portada-vacia'
            : (str_contains($d, 'shooter') ? 'portada-shooter'
            : (str_contains($d, 'futbol') ? 'portada-futbol'
            : (str_contains($d, 'carta') ? 'portada-cartas' : 'portada-general')));
    @endphp

    <div class="banner"><svg viewBox="0 0 400 225" preserveAspectRatio="xMidYMid meet" aria-hidden="true" focusable="false"><use href="#{{ $portada }}" width="400" height="225"/></svg></div>

    <p class="volver-caja"><a class="volver" href="{{ url('/torneos') }}"><svg class="icono" width="18" height="18" aria-hidden="true"><use href="#i-flecha-izq"/></svg>Volver a la lista de torneos</a></p>

    <h1>{{ $torneo->nombre }}</h1>

    @if (session('mensaje'))
        <p class="mensaje" role="status">{{ session('mensaje') }}</p>
    @endif

    @include('partials.aviso-datos')
    @include('partials.aviso-reglamento')

    <dl class="ficha">
        <div>
            <dt>Disciplina</dt>
            <dd>{{ $torneo->disciplina }}</dd>
        </div>
        <div>
            <dt>Fecha de inicio (ficticia)</dt>
            <dd>{{ $torneo->fecha_inicio?->format('Y-m-d') }}</dd>
        </div>
        <div>
            <dt>Descripción</dt>
            <dd>{{ $torneo->descripcion }}</dd>
        </div>
    </dl>

    @isset($inscripcionPublica)
        @php
            $ip = $inscripcionPublica;
            $unidad = ! empty($ip['individual']) ? 'participantes' : 'equipos';
            $roles = ['capitan' => 'Capitán', 'titular' => 'Titular', 'suplente' => 'Suplente'];
        @endphp
        <section class="bloque" aria-labelledby="inscripcion-titulo" data-inscripcion-estado="{{ $ip['estado'] }}">
            <h2 id="inscripcion-titulo">Inscripción</h2>
            <p>
                @if ($ip['estado'] === 'cancelado')
                    <strong>Torneo cancelado</strong>
                @elseif ($ip['estado'] === 'abiertas')
                    Inscripciones abiertas hasta {{ $ip['cierre_texto'] }}
                @elseif ($ip['estado'] === 'cupo_completo')
                    Cupo completo
                @elseif ($ip['estado'] === 'cerradas')
                    Inscripciones cerradas
                @else
                    Inscripciones no habilitadas
                @endif
            </p>
            @if ($ip['estado'] === 'cancelado' && ! empty($ip['motivo_cancelacion']))
                <p>Motivo: {{ $ip['motivo_cancelacion'] }}</p>
            @endif
            <p>
                @if ($ip['cupo'] !== null)
                    {{ $ip['inscriptos'] }} de {{ $ip['cupo'] }} {{ $unidad }} inscriptos
                @else
                    {{ $ip['inscriptos'] }} {{ $unidad }} inscriptos (sin cupo máximo)
                @endif
            </p>

            @if (! empty($ip['lista']))
                <h3>Quiénes están inscriptos</h3>
                <ul class="lista-inscriptos">
                    @foreach ($ip['lista'] as $item)
                        <li>
                            @if (is_array($item))
                                @if (! empty($item['nombre']))<strong class="apodo">{{ $item['nombre'] }}</strong>@endif
                                @if (! empty($item['integrantes']))
                                    <ul>
                                        @foreach ($item['integrantes'] as $integrante)
                                            <li><span class="apodo">{{ $integrante['apodo'] ?? '' }}</span>@if (! empty($integrante['rol'])) <span class="chip">{{ $roles[$integrante['rol']] ?? $integrante['rol'] }}</span>@endif</li>
                                        @endforeach
                                    </ul>
                                @endif
                            @else
                                <span class="apodo">{{ $item }}</span>
                            @endif
                        </li>
                    @endforeach
                </ul>
                @if (! empty($ip['lista_truncada']))
                    <p class="ayuda">Se muestra solo una parte de la lista.</p>
                @endif
            @endif

            @if (! empty($ip['mostrar_inscribirme']) || ! empty($ip['mostrar_ver_inscripcion']) || ! empty($ip['mostrar_ingreso']))
                <p class="acciones">
                    @if (! empty($ip['mostrar_inscribirme']))
                        <a class="boton" href="{{ $ip['url_inscripcion'] }}">Inscribirme</a>
                    @endif
                    @if (! empty($ip['mostrar_ver_inscripcion']))
                        <a class="boton boton-secundario" href="{{ $ip['url_inscripcion'] }}">Ver mi inscripción</a>
                    @endif
                    @if (! empty($ip['mostrar_ingreso']))
                        <a class="boton" href="{{ url('/ingreso') }}">Ingresar para inscribirme</a>
                    @endif
                </p>
            @endif
        </section>
    @endisset

    @if ($reglamento === null)
        <p class="mensaje">Este torneo todavía no tiene un reglamento publicado.</p>
    @else
        @unless ($esVigente)
            <p class="aviso" role="note">
                <strong>Esta es una versión anterior del reglamento (versión {{ $reglamento->version }}).</strong>
                El asistente usa solo la versión vigente.
                <a href="{{ url('/torneos/'.$torneo->slug) }}">Ver el reglamento vigente</a>.
            </p>
        @endunless

        @if ($esVigente && ! (isset($inscripcionPublica) && ($inscripcionPublica['estado'] ?? null) === 'cancelado'))
            <p class="acciones"><a class="boton boton-secundario" href="#asistente-titulo">Preguntale al asistente</a></p>
        @endif

        <div class="dos-columnas @unless ($esVigente) una-columna @endunless">
            <section aria-labelledby="reglamento-titulo">
                <h2 id="reglamento-titulo">Reglamento, versión {{ $reglamento->version }}, publicado el {{ $reglamento->publicado_en?->format('Y-m-d') }}</h2>

                @foreach ($reglamento->articulos as $articulo)
                    <article class="articulo" id="articulo-{{ $articulo->numero }}" aria-labelledby="articulo-{{ $articulo->numero }}-titulo">
                        <div class="num" aria-hidden="true">{{ $articulo->numero }}</div>
                        <div>
                            <h3 id="articulo-{{ $articulo->numero }}-titulo">Artículo {{ $articulo->numero }}. {{ $articulo->titulo }}</h3>
                            <p>{{ $articulo->texto }}</p>
                        </div>
                    </article>
                @endforeach
            </section>

            @if ($esVigente)
                @php
                    $asistenteNoDisponible = isset($inscripcionPublica) && ($inscripcionPublica['estado'] ?? null) === 'cancelado';
                @endphp
                @if ($asistenteNoDisponible)
                    <p class="mensaje" role="note">El asistente no está disponible porque el torneo está cancelado.</p>
                @else
                    @include('asistente.caja')
                @endif
            @endif
        </div>
    @endif

    @isset($avisos)
    <section class="bloque lectura" aria-labelledby="avisos-titulo">
        <h2 id="avisos-titulo">Avisos del torneo</h2>
        @forelse ($avisos as $aviso)
            <article class="aviso-torneo" aria-labelledby="aviso-{{ $loop->iteration }}-titulo">
                <h3 id="aviso-{{ $loop->iteration }}-titulo">{{ $aviso['titulo'] }}</h3>
                <p class="ayuda">{{ $aviso['fecha'] }} (hora de Argentina)</p>
                <p class="texto-plano">{{ $aviso['texto'] }}</p>
            </article>
        @empty
            <p role="status">Este torneo todavía no tiene avisos.</p>
        @endforelse
    </section>
    @endisset
@endsection
