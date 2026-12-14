@extends('layouts.base')

@section('titulo', 'Noticias')

{{--
    GET /noticias (R-PU-01). Sin JavaScript.
    Variables: $noticias lista (máximo 20) de ['titulo', 'texto', 'fecha' => 'dd/mm/aaaa'].
    Todo texto sale escapado con {{ }}; los saltos de línea se conservan por CSS (.texto-plano).
--}}
@section('contenido')
  <div class="lectura">
    <h1>Noticias</h1>

    @include('partials.aviso-datos')

    @forelse ($noticias as $n)
        <article class="bloque" aria-labelledby="noticia-{{ $loop->iteration }}-titulo">
            <h2 id="noticia-{{ $loop->iteration }}-titulo">{{ $n['titulo'] }}</h2>
            <p class="ayuda">{{ $n['fecha'] }} (hora de Argentina)</p>
            <p class="texto-plano">{{ $n['texto'] }}</p>
        </article>
    @empty
        <p class="mensaje" role="status">Todavía no hay noticias.</p>
    @endforelse
  </div>
@endsection
