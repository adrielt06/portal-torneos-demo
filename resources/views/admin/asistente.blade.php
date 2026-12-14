@extends('layouts.base')

@section('titulo', 'Interruptor del asistente')

{{--
    GET /admin/asistente (solo administrador). Variables: $lectura (LecturaEstado), $disponible, $habilitadoDespliegue,
    $alertaClave, $mensaje. No llama a la IA ni ejecuta nada al abrirse.
--}}
@section('contenido')
    @php
        $causa = $lectura->causa();
        $segundos = $lectura->segundosParaPrueba();
        $categorias = [
            'timeout' => 'tiempo agotado',
            'conexion' => 'sin conexión',
            'http_4xx' => 'error 4xx del proveedor',
            'http_5xx' => 'error 5xx del proveedor',
            'respuesta_invalida' => 'respuesta inválida',
            'json_mode_no_cumplido' => 'esquema JSON no cumplido',
            'clave' => 'clave rechazada',
        ];
        $motivos = [
            'fallas_seguidas' => 'se acumularon fallas seguidas',
            'prueba_iniciada' => 'empezó una prueba de reapertura',
            'prueba_vencida' => 'venció una prueba de reapertura',
            'prueba_ok' => 'la prueba de reapertura salió bien',
            'prueba_fallida' => 'la prueba de reapertura falló',
            'prueba_liberada' => 'se liberó una prueba de reapertura',
            'apagado_manual' => 'apagado a mano',
            'encendido_manual' => 'encendido a mano',
            'apagado_clave' => 'la clave no funcionó',
            'cupo' => 'cupo agotado del proveedor',
        ];
    @endphp

    <h1>Interruptor del asistente</h1>

    <p class="aviso"><strong>Demo académica con datos ficticios.</strong> Esta pantalla es solo para administración. No llama a la IA: solo muestra el estado y permite apagar o encender el asistente.</p>

    @if ($mensaje)
        <p class="mensaje" role="status">{{ $mensaje }}</p>
    @endif

    @php
        $nivelTexto = ['normal' => 'normal', 'aviso' => 'aviso', 'critica' => 'crítica'];
        $criticas = array_values(array_filter($panel['alertas'], fn ($a) => $a['nivel'] === 'critica'));
        $avisos = array_values(array_filter($panel['alertas'], fn ($a) => $a['nivel'] === 'aviso'));
        $topeSitioDia = $panel['topes'][0];
        $topeSitioMes = $panel['topes'][1];
        $topeHora = $panel['topes'][2];
        $topeResp = $panel['topes'][3];
    @endphp

    <section class="panel-uso" aria-labelledby="titulo-alertas">
        <h2 id="titulo-alertas">Alertas</h2>
        <p class="panel-nota">Calculado el {{ $panel['ahoraAr'] }}. Recargá la página para actualizar.</p>
        @if (count($panel['alertas']) === 0)
            <p role="status">Sin alertas.</p>
        @endif
        @if (count($criticas) > 0)
            <div class="mensaje mensaje-error" role="alert">
                <ul class="panel-alertas">
                    @foreach ($criticas as $a)
                        <li><span class="etiqueta">Crítica.</span> {{ $a['texto'] }}</li>
                    @endforeach
                </ul>
            </div>
        @endif
        @if (count($avisos) > 0)
            <div class="mensaje mensaje-aviso" role="status">
                <ul class="panel-alertas">
                    @foreach ($avisos as $a)
                        <li><span class="etiqueta etiqueta-aviso">Aviso.</span> {{ $a['texto'] }}</li>
                    @endforeach
                </ul>
            </div>
        @endif
    </section>

    <section class="panel-uso" aria-labelledby="titulo-uso-hoy">
        <h2 id="titulo-uso-hoy">Uso de hoy</h2>
        <p class="panel-nota">Desde las últimas 21:00 (hora de Argentina). Se reinicia a las 21:00 (hora de Argentina).</p>
        <div class="panel-caja">
            <table>
                <caption class="panel-nota">Cifras de hoy (desde las últimas 21:00, hora de Argentina)</caption>
                <thead><tr><th scope="col">Cifra</th><th scope="col">Valor</th></tr></thead>
                <tbody>
                    <tr class="nivel-{{ $topeSitioDia['nivel'] }}"><th scope="row">Llamadas del sitio hoy</th><td>{{ $topeSitioDia['valor'] }} de {{ $topeSitioDia['tope'] }}, {{ $topeSitioDia['porcentaje'] }} %, {{ $nivelTexto[$topeSitioDia['nivel']] }}</td></tr>
                    <tr><th scope="row">Consultas hoy</th><td>{{ $panel['consultasHoy'] }} (una consulta con reintento son 2 llamadas)</td></tr>
                    <tr class="nivel-{{ $topeHora['nivel'] }}"><th scope="row">Mi cuenta: intentos esta hora</th><td>{{ $topeHora['valor'] }} de {{ $topeHora['tope'] }}, {{ $topeHora['porcentaje'] }} %, {{ $nivelTexto[$topeHora['nivel']] }}</td></tr>
                    <tr class="nivel-{{ $topeResp['nivel'] }}"><th scope="row">Mi cuenta: respondidas hoy</th><td>{{ $topeResp['valor'] }} de {{ $topeResp['tope'] }}, {{ $topeResp['porcentaje'] }} %, {{ $nivelTexto[$topeResp['nivel']] }}</td></tr>
                    <tr><th scope="row">Neuronas hoy</th><td>{{ $panel['neuronas'] }} de 10.000 por día ({{ $panel['neuronasPorcentaje'] }} %). Límite de Cloudflare: 10.000 por día. El consumo es un cálculo del sitio; el dato oficial está en el panel de Cloudflare.</td></tr>
                    <tr><th scope="row">Tokens hoy</th><td>{{ $panel['tokensEntrada'] }} de entrada y {{ $panel['tokensSalida'] }} de salida</td></tr>
                    <tr><th scope="row">Filas sin dato</th><td>{{ $panel['sinDato'] }} consultas sin dato</td></tr>
                    <tr><th scope="row">Latencia mediana hoy</th><td>{{ $panel['latenciaMs'] === null ? 'Sin datos' : $panel['latenciaMs'].' ms' }}</td></tr>
                </tbody>
            </table>
        </div>
    </section>

    <section class="panel-uso" aria-labelledby="titulo-uso-mes">
        <h2 id="titulo-uso-mes">Uso del mes</h2>
        <p class="panel-nota">El mes del asistente empieza a las 21:00 (hora de Argentina) del último día del mes anterior.</p>
        <div class="panel-caja">
            <table>
                <caption class="panel-nota">Cifras del mes</caption>
                <thead><tr><th scope="col">Cifra</th><th scope="col">Valor</th></tr></thead>
                <tbody>
                    <tr class="nivel-{{ $topeSitioMes['nivel'] }}"><th scope="row">Llamadas del sitio este mes</th><td>{{ $topeSitioMes['valor'] }} de {{ $topeSitioMes['tope'] }}, {{ $topeSitioMes['porcentaje'] }} %, {{ $nivelTexto[$topeSitioMes['nivel']] }}</td></tr>
                </tbody>
            </table>
        </div>
    </section>

    <section class="panel-uso" aria-labelledby="titulo-fallas-hoy">
        <h2 id="titulo-fallas-hoy">Fallas de hoy</h2>
        <div class="panel-caja">
            <table>
                <caption class="panel-nota">Fallas de hoy por categoría</caption>
                <thead><tr><th scope="col">Categoría</th><th scope="col">Cantidad</th></tr></thead>
                <tbody>
                    @foreach ($panel['fallas'] as $categoria => $cantidad)
                        <tr @if ((int) $cantidad > 0) class="con-fallas" @endif><th scope="row">{{ $categoria }}</th><td>{{ $cantidad }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>

    @if ($alertaClave)
        <div class="mensaje mensaje-error" role="alert">
            <span class="etiqueta">Alerta: la clave del servicio de IA no funcionó.</span>
            El asistente se apagó solo y no se vuelve a encender solo. Reemplazá la clave en el servicio de alojamiento y después apretá "Encender el asistente". Encender no prueba la clave: la próxima consulta real lo hace.
        </div>
    @endif

    <section class="admin-estado {{ $disponible && ! in_array($causa, ['apagado_manual', 'apagado_por_clave', 'disyuntor_abierto'], true) ? 'estado-ok' : 'estado-pausa' }}" aria-labelledby="titulo-estado">
        <h2 id="titulo-estado">Estado actual</h2>

        @if ($causa === 'apagado_manual')
            <p><strong>Apagado a mano.</strong> Nadie puede usar el asistente, tampoco esta cuenta. El sitio y los reglamentos siguen funcionando.</p>
        @elseif ($causa === 'apagado_por_clave')
            <p><strong>Apagado por clave.</strong> Se apagó solo porque la clave del servicio de IA fue rechazada.</p>
        @elseif ($causa === 'disyuntor_abierto')
            <p><strong>En pausa por fallas.</strong> Hubo varias fallas seguidas y el asistente espera antes de volver a probar.</p>
            @if ($lectura->pruebaVigente())
                <p>Hay una prueba de reapertura en curso.</p>
            @elseif ($segundos !== null)
                <p>Segundos hasta la próxima prueba: <strong>{{ $segundos }}</strong>.</p>
            @endif
        @elseif ($disponible)
            <p><strong>Encendido.</strong> El asistente responde con normalidad.</p>
            @if ($lectura->estado !== 'cerrado')
                <p>La espera por fallas ya terminó: la próxima consulta real será la prueba de reapertura.</p>
            @endif
        @endif

        @if (! $habilitadoDespliegue)
            <p class="mensaje mensaje-aviso"><span class="etiqueta etiqueta-aviso">Interruptor del despliegue apagado.</span> El asistente responde "apagado" aunque lo enciendas acá. Eso se cambia en el servicio de alojamiento, no en esta pantalla.</p>
        @endif

        <dl class="admin-datos">
            <div><dt>Fallas seguidas:</dt><dd>{{ $lectura->fallasSeguidas }}</dd></div>
            <div><dt>Última falla:</dt><dd>{{ $lectura->ultimaCategoriaError === null ? 'ninguna' : ($categorias[$lectura->ultimaCategoriaError] ?? $lectura->ultimaCategoriaError) }}</dd></div>
            <div><dt>Último cambio:</dt><dd>{{ $cambiadoEnTexto ?? 'sin cambios' }}@if ($lectura->motivoCambio !== null), motivo: {{ $motivos[$lectura->motivoCambio] ?? $lectura->motivoCambio }}@endif</dd></div>
        </dl>
    </section>

    <section aria-labelledby="titulo-interruptor">
        <h2 id="titulo-interruptor">Cambiar el estado</h2>
        <p>Apagar y encender se pueden repetir sin problema: si ya estaba así, solo se avisa. Al encender, se borran las fallas seguidas y el apagado por clave.</p>

        <div class="admin-botones">
            <form method="POST" action="{{ route('admin.asistente.apagar') }}">
                @csrf
                <button type="submit" class="boton boton-peligro">Apagar el asistente</button>
            </form>
            <form method="POST" action="{{ route('admin.asistente.encender') }}">
                @csrf
                <button type="submit" class="boton">Encender el asistente</button>
            </form>
        </div>
    </section>
@endsection
