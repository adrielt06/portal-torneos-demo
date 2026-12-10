@extends('layouts.base')

@section('titulo', 'Crear cuenta')

@section('contenido')
  <div class="lectura">
    <h1>Crear cuenta</h1>

    @include('partials.aviso-datos')

    @isset($limite_ip)
        <p class="mensaje mensaje-error" role="alert">{{ $limite_ip }}</p>
    @endisset

    @if ($errors->any())
        <div class="resumen-errores" role="alert" aria-labelledby="resumen-titulo">
            <h2 id="resumen-titulo">Revisá los datos</h2>
            <ul>
                @foreach (['apodo', 'correo', 'fecha_nacimiento', 'contrasena', 'contrasena_confirmation', 'acepta_reglas'] as $campo)
                    @if ($errors->has($campo))
                        <li><a href="#{{ $campo }}">{{ $errors->first($campo) }}</a></li>
                    @endif
                @endforeach
            </ul>
        </div>
    @endif

    <form method="POST" action="{{ route('registro.guardar') }}" novalidate>
        @csrf

        <div class="campo">
            <label for="apodo">Apodo (inventado)</label>
            <p class="ayuda" id="apodo-ayuda">De 3 a 30 caracteres: letras, números, espacios o los símbolos . _ - ! ? * + $ &amp; ~ ^</p>
            @error('apodo')
                <p class="error-campo" id="apodo-error"><span class="etiqueta">Error:</span> {{ $message }}</p>
            @enderror
            <input type="text" id="apodo" name="apodo" value="{{ old('apodo') }}" required autocomplete="off"
                   @if ($errors->has('apodo')) aria-invalid="true" aria-describedby="apodo-ayuda apodo-error" @else aria-describedby="apodo-ayuda" @endif>
        </div>

        <div class="campo">
            <label for="correo">Correo ficticio</label>
            <p class="ayuda" id="correo-ayuda">Tiene que terminar en @@ejemplo.test. No se envía ningún mensaje.</p>
            @error('correo')
                <p class="error-campo" id="correo-error"><span class="etiqueta">Error:</span> {{ $message }}</p>
            @enderror
            <input type="email" id="correo" name="correo" value="{{ old('correo') }}" required autocomplete="off" autocapitalize="none" spellcheck="false"
                   @if ($errors->has('correo')) aria-invalid="true" aria-describedby="correo-ayuda correo-error" @else aria-describedby="correo-ayuda" @endif>
        </div>

        <div class="campo">
            <label for="fecha_nacimiento">Fecha de nacimiento (inventada)</label>
            <p class="ayuda" id="fecha_nacimiento-ayuda">Hay que tener 18 años o más. La fecha no se guarda.</p>
            @error('fecha_nacimiento')
                <p class="error-campo" id="fecha_nacimiento-error"><span class="etiqueta">Error:</span> {{ $message }}</p>
            @enderror
            <input type="date" id="fecha_nacimiento" name="fecha_nacimiento" required autocomplete="off"
                   @if ($errors->has('fecha_nacimiento')) aria-invalid="true" aria-describedby="fecha_nacimiento-ayuda fecha_nacimiento-error" @else aria-describedby="fecha_nacimiento-ayuda" @endif>
        </div>

        <div class="campo">
            <label for="contrasena">Contraseña</label>
            <p class="ayuda" id="contrasena-ayuda">Al menos 8 caracteres y como máximo 72 bytes. Usá una contraseña de prueba, no una de otro sitio.</p>
            @error('contrasena')
                <p class="error-campo" id="contrasena-error"><span class="etiqueta">Error:</span> {{ $message }}</p>
            @enderror
            <input type="password" id="contrasena" name="contrasena" required autocomplete="new-password"
                   @if ($errors->has('contrasena')) aria-invalid="true" aria-describedby="contrasena-ayuda contrasena-error" @else aria-describedby="contrasena-ayuda" @endif>
        </div>

        <div class="campo">
            <label for="contrasena_confirmation">Repetir la contraseña</label>
            @error('contrasena_confirmation')
                <p class="error-campo" id="contrasena_confirmation-error"><span class="etiqueta">Error:</span> {{ $message }}</p>
            @enderror
            <input type="password" id="contrasena_confirmation" name="contrasena_confirmation" required autocomplete="new-password"
                   @if ($errors->has('contrasena_confirmation')) aria-invalid="true" aria-describedby="contrasena_confirmation-error" @endif>
        </div>

        <div class="campo campo-casilla">
            @error('acepta_reglas')
                <p class="error-campo" id="acepta_reglas-error"><span class="etiqueta">Error:</span> {{ $message }}</p>
            @enderror
            <div class="casilla">
                <input type="checkbox" id="acepta_reglas" name="acepta_reglas" value="1" required @checked(old('acepta_reglas') === '1')
                       @if ($errors->has('acepta_reglas')) aria-invalid="true" aria-describedby="acepta_reglas-error" @endif>
                <label for="acepta_reglas">Leí y acepto las <a href="{{ route('reglas') }}" target="_blank" rel="noopener">reglas de uso (versión {{ $version }}; se abre en otra pestaña)</a></label>
            </div>
        </div>

        <button type="submit" class="boton">Crear cuenta</button>
    </form>

    <p>¿Ya tenés una cuenta? <a href="{{ route('ingreso') }}">Ingresar</a></p>
  </div>
  <script src="{{ asset('js/mostrar-contrasena.js') }}?v={{ @filemtime(public_path('js/mostrar-contrasena.js')) }}" defer></script>
@endsection
