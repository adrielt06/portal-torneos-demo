{{--
    Respuestas guardadas (contrato asistente-proteccion, 4.3). Se muestran solo con el asistente no disponible.
    Funciona sin JavaScript: cada una es un <details>. Todo se escapa con {{ }}; nunca se interpreta HTML.
    Variable: $respuestasGuardadas (lista con la forma de App\RespuestasGuardadas\Respaldo).
    El mismo formato lo arma public/js/asistente.js cuando el servidor responde 503.
--}}
@if (count($respuestasGuardadas) > 0)
    <section class="guardadas" aria-labelledby="guardadas-titulo">
        <h3 id="guardadas-titulo">Respuestas guardadas</h3>
        <p class="ayuda">No son respuestas del momento: se generaron antes con IA y se revisaron.</p>

        @foreach ($respuestasGuardadas as $r)
            <details class="guardada">
                <summary>{{ $r['pregunta'] }}</summary>
                <div class="guardada-cuerpo">
                    <p><span class="etiqueta etiqueta-aviso">Respuesta guardada</span></p>
                    <div class="respuesta-ia">
                        <p>{{ $r['respuesta'] }}</p>
                    </div>
                    <p class="ayuda">
                        Fecha: {{ $r['generada_en'] }}.
                        Modelo: {{ str_contains((string) $r['modelo'], 'gemma-4') ? 'Gemma 4' : $r['modelo'] }}.
                        Reglamento versión {{ $r['reglamento_version'] }}.
                    </p>

                    @foreach ($r['citas'] as $cita)
                        <article class="cita">
                            <h4>Artículo {{ $cita['articulo'] }}, versión {{ $cita['reglamento_version'] }}: {{ $cita['titulo'] }}</h4>
                            <p class="cita-texto">{{ $cita['texto_literal'] }}</p>
                            <p class="cita-enlace"><a href="#articulo-{{ $cita['articulo'] }}">Ver el artículo {{ $cita['articulo'] }} en el reglamento</a></p>
                        </article>
                    @endforeach

                    <p class="aviso-ia">Respuesta generada por IA. Puede equivocarse: verificá con los artículos.</p>
                </div>
            </details>
        @endforeach
    </section>
@endif
