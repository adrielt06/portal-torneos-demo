@extends('layouts.base')

@section('titulo', 'Uso del asistente')

{{--
    Variables:
      $torneoSlug   string|null  slug de un torneo existente (validado por el controlador) para volver; null si no hay
    Mensajes de error: $errors->first('acepta_asistente') ("Tenés que aceptar para usar el asistente.").
    El texto es el de la versión v1 del contrato (D-069), copiado literal. Si cambia la versión, hay que cambiar esta vista.
--}}
@section('contenido')
  <div class="lectura">
    <h1>Uso del asistente de reglamentos (v1)</h1>

    @include('partials.aviso-datos')

    @if ($errors->first('acepta_asistente'))
        <p class="mensaje mensaje-error" id="acepta-error" role="alert"><span class="etiqueta">Error:</span> {{ $errors->first('acepta_asistente') }}</p>
    @endif

    <ol class="consentimiento">
        <li>El asistente responde preguntas sobre el reglamento de un torneo usando un modelo de IA.</li>
        <li>Tu pregunta y el reglamento del torneo salen de este sitio, que funciona en Render (servidores en Estados Unidos), y pasan por Cloudflare, donde corre el modelo (Gemma 4). Cloudflare procesa los pedidos en su red global y no informa en qué país: puede ser fuera de Argentina. Los datos de tu cuenta y las respuestas que se te muestran se guardan en una base de datos de Neon, también en Estados Unidos.</li>
        <li>No enviamos tu apodo, tu correo ni ningún dato de tu cuenta al modelo.</li>
        <li>Según la documentación de Cloudflare, en las consultas comunes no conserva el texto de tu pregunta ni de la respuesta una vez procesada, y no lo usa para entrenar modelos. Sí puede conservar datos técnicos (modelo, horario, tamaño, consumo y demora), sin el contenido, y no informa por cuánto tiempo. Puede guardar contenido si una obligación legal o de seguridad lo exige.</li>
        <li>Escribí solo preguntas sobre el reglamento y <strong>no incluyas datos personales reales</strong>, tuyos ni de otras personas.</li>
        <li>Nosotros no guardamos el texto de tu pregunta. Guardamos la respuesta que se te mostró, el torneo y la versión del reglamento.</li>
        <li>El asistente puede equivocarse. Verificá siempre con los artículos que se muestran.</li>
    </ol>

    <form method="POST" action="{{ url('/asistente/consentimiento') }}" novalidate>
        @csrf

        @if (! empty($torneoSlug))
            <input type="hidden" name="torneo" value="{{ $torneoSlug }}">
        @endif

        <div class="campo casilla">
            <input type="checkbox" id="acepta_asistente" name="acepta_asistente" value="1" required
                   @if ($errors->first('acepta_asistente')) aria-invalid="true" aria-describedby="acepta-error" @endif>
            <label for="acepta_asistente">Entendí cómo se envía mi pregunta y acepto usar el asistente.</label>
        </div>

        <p class="acciones">
            <button type="submit" class="boton">Aceptar y continuar</button>
            @if (! empty($torneoSlug))
                <a class="boton boton-secundario" href="{{ url('/torneos/'.$torneoSlug) }}">Volver sin aceptar</a>
            @else
                <a class="boton boton-secundario" href="{{ url('/torneos') }}">Volver sin aceptar</a>
            @endif
        </p>
    </form>
  </div>
@endsection
