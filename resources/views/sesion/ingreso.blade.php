@extends('layouts.base')

@section('titulo', 'Ingresar')

@section('contenido')
    <h1>Ingresar</h1>

    @include('partials.aviso-datos')

    @if ($errors->first('ingreso'))
        <p class="mensaje mensaje-error" id="ingreso-error" role="alert"><span class="etiqueta">Error:</span> {{ $errors->first('ingreso') }}</p>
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
@endsection
