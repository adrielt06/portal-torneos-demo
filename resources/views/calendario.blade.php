@extends('layouts.base')

@section('titulo', 'Calendario')

{{--
    GET /calendario (R-PU-02). Sin JavaScript.
    Variables:
      $proximos lista de ['mes' => 'Febrero 2027', 'items' => [...]]
      $pasados  lista de items
      Item: ['tipo' => 'evento'|'torneo', 'fecha' => texto listo, 'titulo', 'texto' => string|null, 'url' => string|null]
    Todo texto sale escapado con {{ }}.
--}}
@section('contenido')
  @php
      $tipos = ['evento' => 'Evento', 'torneo' => 'Inicio de torneo'];
  @endphp
  <div class="lectura">
    <h1>Calendario</h1>

    @include('partials.aviso-datos')

    <p class="ayuda">Las horas son de Argentina. Los inicios de torneo duran todo el día.</p>

    <section aria-labelledby="proximos-titulo">
        <h2 id="proximos-titulo">Próximos</h2>
        @forelse ($proximos as $grupo)
            <h3>{{ $grupo['mes'] }}</h3>
            <ul class="lista-calendario">
                @foreach ($grupo['items'] as $item)
                    @include('partials.calendario-item', ['item' => $item, 'tipos' => $tipos, 'nivel' => 4])
                @endforeach
            </ul>
        @empty
            <p class="mensaje" role="status">No hay eventos próximos.</p>
        @endforelse
    </section>

    <section aria-labelledby="pasados-titulo">
        <h2 id="pasados-titulo">Ya pasaron</h2>
        @if (count($pasados) > 0)
            <ul class="lista-calendario">
                @foreach ($pasados as $item)
                    @include('partials.calendario-item', ['item' => $item, 'tipos' => $tipos, 'nivel' => 3])
                @endforeach
            </ul>
        @else
            <p class="mensaje" role="status">Todavía no pasó ningún evento.</p>
        @endif
    </section>
  </div>
@endsection
