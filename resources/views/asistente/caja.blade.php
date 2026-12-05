{{--
    Caja del asistente. Se incluye desde torneos/mostrar solo para el reglamento vigente.
    Variables (heredadas): $torneo, $reglamento, $haySesion, $consentimientoVigente, $esAdministrador,
    $claveIdempotencia, $restantesHoy, $asistenteDisponible, $asistenteAviso, $respuestasGuardadas.
    Nada de lo que muestra el navegador sale de aquí: las respuestas se pintan con textContent en public/js/asistente.js.
--}}
<section class="asistente" aria-labelledby="asistente-titulo">
    <h2 id="asistente-titulo" class="asistente-titulo"><span class="orbe" aria-hidden="true"><svg class="icono" width="20" height="20"><use href="#i-chispa"/></svg></span>Asistente de consultas</h2>

    @if (! ($asistenteDisponible ?? true))
        <p class="mensaje mensaje-aviso" role="status"><span class="etiqueta etiqueta-aviso">Asistente no disponible.</span> {{ $asistenteAviso }}</p>
        @include('asistente.guardadas', ['respuestasGuardadas' => $respuestasGuardadas ?? []])
    @elseif (! $haySesion)
        <p>Ingresá para preguntarle al asistente.</p>
        <p class="acciones">
            <a class="boton" href="{{ route('ingreso') }}">Ingresar</a>
        </p>
    @elseif (! $consentimientoVigente)
        <p>Para preguntarle al asistente primero tenés que leer y aceptar cómo se envía tu pregunta.</p>
        <p class="acciones">
            <a class="boton" href="{{ url('/asistente/consentimiento').'?'.http_build_query(['torneo' => $torneo->slug]) }}">Leer y aceptar cómo se envía mi pregunta</a>
        </p>
    @else
        <p class="ayuda">Preguntale solo sobre el reglamento de este torneo. <strong>No escribas datos personales reales</strong>, tuyos ni de otras personas. Tu pregunta y el reglamento pasan por Render y Cloudflare (<a href="{{ url('/asistente/consentimiento').'?'.http_build_query(['torneo' => $torneo->slug]) }}">leer cómo se envía</a>).</p>

        <noscript>
            <p class="mensaje mensaje-error"><span class="etiqueta">Hace falta JavaScript.</span> El asistente solo funciona con JavaScript activado. Podés leer el reglamento completo sin él.</p>
        </noscript>

        <div id="asistente-app"
             data-url="{{ url('/asistente/consultas') }}"
             data-torneo="{{ $torneo->slug }}"
             data-version="{{ $reglamento->version }}"
             data-csrf="{{ csrf_token() }}"
             data-clave="{{ $claveIdempotencia }}"
             data-restantes="{{ $restantesHoy === null ? '' : $restantesHoy }}"
             data-url-ingreso="{{ route('ingreso') }}"
             data-url-consentimiento="{{ url('/asistente/consentimiento').'?'.http_build_query(['torneo' => $torneo->slug]) }}">

            <form id="asistente-form" hidden novalidate>
                <div class="campo">
                    <label for="asistente-pregunta">Tu pregunta sobre este reglamento</label>
                    <p class="ayuda" id="asistente-ayuda">Entre 3 y 500 caracteres.</p>
                    <p class="error-campo" id="asistente-error-pregunta" hidden></p>
                    <textarea id="asistente-pregunta" name="pregunta" rows="3" maxlength="500" required
                              aria-describedby="asistente-ayuda asistente-contador"></textarea>
                    <p class="ayuda" id="asistente-contador">0 de 500 caracteres</p>
                </div>

                @if ($esAdministrador)
                    <div class="campo">
                        <label for="asistente-modo">Modo (solo administrador)</label>
                        <p class="ayuda" id="asistente-modo-ayuda">Es para la evaluación del sistema: cambia cómo se le pide la respuesta al modelo. Cada consulta cuenta en el límite diario y mensual del sitio.</p>
                        <select id="asistente-modo" name="modo" aria-describedby="asistente-modo-ayuda">
                            <option value="">Predeterminado</option>
                            <option value="A">A</option>
                            <option value="B">B</option>
                            <option value="C">C</option>
                        </select>
                    </div>
                @endif

                <p class="acciones">
                    <button type="submit" id="asistente-enviar" class="boton">Preguntar</button>
                    <button type="button" id="asistente-detener" class="boton boton-secundario" hidden>Dejar de esperar</button>
                </p>

                <p class="ayuda" id="asistente-restantes" @if ($restantesHoy === null) hidden @endif>@if ($restantesHoy !== null)Te quedan {{ $restantesHoy }} {{ $restantesHoy === 1 ? 'respuesta' : 'respuestas' }} hoy @endif</p>
            </form>

            <div id="asistente-estado" class="estado-asistente" role="status" aria-live="polite"></div>
            <p id="asistente-nota-espera" class="ayuda" hidden>Si dejás de esperar, el modelo puede seguir trabajando y esa consulta puede contar en el límite, según el contrato del servicio.</p>

            <div id="asistente-error" role="alert"></div>

            <div id="asistente-resultado" aria-live="polite"></div>
        </div>

        <script src="{{ asset('js/asistente.js') }}?v={{ @filemtime(public_path('js/asistente.js')) }}" defer></script>
    @endif
</section>
