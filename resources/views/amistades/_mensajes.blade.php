{{-- Aviso de éxito y error de negocio. Variables: $aviso (texto o null), $error (null o ['codigo','mensaje']). Todo se escapa. --}}
@if (! empty($aviso))
    <p class="mensaje mensaje-ok" role="status" data-aviso><span class="etiqueta etiqueta-ok">Listo:</span> {{ $aviso }}</p>
@endif
@if (! empty($error))
    <p class="mensaje mensaje-error" role="alert" id="error-pagina" data-error="{{ $error['codigo'] }}"><span class="etiqueta">Error:</span> {{ $error['mensaje'] }}</p>
@endif
