@extends('layouts.base')

@section('titulo', 'Ingresar')

@section('contenido')
    <div class="ingreso">
        <div class="ingreso-arte">
            <svg width="224" height="200" viewBox="0 0 360 320" role="img" aria-label="Ilustración: control de juego con el escudo del portal"><use href="#arte-ingreso"/></svg>
        </div>

        <div class="ingreso-form">
            <h1>Ingresar</h1>

            @include('partials.aviso-datos')

            @if ($errors->first('ingreso'))
                <p class="mensaje mensaje-error" id="ingreso-error" role="alert"><svg class="icono" width="20" height="20" aria-hidden="true"><use href="#i-error"/></svg><span><span class="etiqueta">Error:</span> {{ $errors->first('ingreso') }}</span></p>
            @endif

            <form method="POST" action="{{ route('ingreso.guardar') }}" novalidate>
                @csrf

                <div class="campo">
                    <label for="correo">Correo ficticio</label>
                    <input type="email" id="correo" name="correo" value="{{ old('correo') }}" required autocomplete="username" autocapitalize="none" spellcheck="false"
                           @if ($errors->first('ingreso')) aria-invalid="true" aria-describedby="ingreso-error" @endif>
                </div>

                <div class="campo">
                    <label for="contrasena">Contraseña</label>
                    <input type="password" id="contrasena" name="contrasena" required autocomplete="current-password"
                           @if ($errors->first('ingreso')) aria-invalid="true" aria-describedby="ingreso-error" @endif>
                </div>

                <button type="submit" class="boton">Ingresar</button>
            </form>

            <p>¿Todavía no tenés cuenta? <a href="{{ route('registro') }}">Crear cuenta</a></p>
        </div>
    </div>
    <script src="{{ asset('js/mostrar-contrasena.js') }}?v={{ @filemtime(public_path('js/mostrar-contrasena.js')) }}" defer></script>
@endsection
