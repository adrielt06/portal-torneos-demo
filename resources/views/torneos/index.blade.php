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
                <li class="tarjeta">
                    <h2><a href="{{ url('/torneos/'.$torneo->slug) }}">{{ $torneo->nombre }}</a></h2>
                    <p class="detalle">
                        <span>{{ $torneo->disciplina }}</span>
                        <span>
                            @if ($torneo->reglamentoVigente)
                                Reglamento versión {{ $torneo->reglamentoVigente->version }}
                            @else
                                Sin reglamento publicado
                            @endif
                        </span>
                    </p>
                </li>
            @endforeach
        </ul>
    @endif
@endsection
