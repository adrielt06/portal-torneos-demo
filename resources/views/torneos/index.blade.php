@extends('layouts.base')

@section('titulo', 'Torneos')

{{-- Variables: $torneos (colección de App\Models\Torneo, ordenada por nombre, con reglamentoVigente cargado; puede ser nula en alguno). --}}
@section('contenido')
    <h1>Torneos</h1>

    @if (session('mensaje'))
        <p class="mensaje" role="status">{{ session('mensaje') }}</p>
    @endif

    @include('partials.aviso-datos')

    @if ($torneos->isEmpty())
        <p>Todavía no hay torneos cargados.</p>
    @else
        <ul class="lista-torneos">
            @foreach ($torneos as $torneo)
                @php
                    // La portada es un dibujo genérico elegido según la disciplina; no es una imagen de terceros.
                    $d = \Illuminate\Support\Str::lower(\Illuminate\Support\Str::ascii((string) $torneo->disciplina));
                    $portada = $torneo->reglamentoVigente === null ? 'portada-vacia'
                        : (str_contains($d, 'shooter') ? 'portada-shooter'
                        : (str_contains($d, 'futbol') ? 'portada-futbol'
                        : (str_contains($d, 'carta') ? 'portada-cartas' : 'portada-general')));
                @endphp
                <li class="tarjeta">
                    <svg class="portada" width="320" height="180" viewBox="0 0 400 225" preserveAspectRatio="xMidYMid slice" aria-hidden="true" focusable="false"><use href="#{{ $portada }}"/></svg>
                    <div class="cuerpo">
                        <h2><a href="{{ url('/torneos/'.$torneo->slug) }}">{{ $torneo->nombre }}</a></h2>
                        <p class="detalle">
                            <span class="chip"><svg class="icono" width="16" height="16" aria-hidden="true"><use href="#i-mando"/></svg>{{ $torneo->disciplina }}</span>
                            @if (($torneo->estado ?? null) === 'cancelado')
                                <span class="chip">Cancelado</span>
                            @endif
                            <span class="chip @if ($torneo->reglamentoVigente) chip-vivo @endif"><svg class="icono" width="16" height="16" aria-hidden="true"><use href="#i-libro"/></svg>
                                @if ($torneo->reglamentoVigente)
                                    Reglamento versión {{ $torneo->reglamentoVigente->version }}
                                @else
                                    Sin reglamento publicado
                                @endif
                            </span>
                        </p>
                    </div>
                </li>
            @endforeach
        </ul>
    @endif
@endsection
