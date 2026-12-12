{{-- Aviso de reglamento actualizado (RN-PA-12). Variable: $avisoReglamento (null o ['version' => int, 'url' => ruta pública del reglamento vigente]). Todo se escapa. --}}
@if (! empty($avisoReglamento))
    <p class="mensaje mensaje-aviso" role="status" data-aviso-reglamento="{{ $avisoReglamento['version'] }}"><span class="etiqueta etiqueta-aviso">Aviso:</span> El reglamento se actualizó a la versión {{ $avisoReglamento['version'] }}. <a href="{{ $avisoReglamento['url'] }}">Revisalo.</a></p>
@endif
