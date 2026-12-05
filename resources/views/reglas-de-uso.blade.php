@extends('layouts.base')

@section('titulo', 'Reglas de uso')

@section('contenido')
  <div class="lectura">
    <h1>Reglas de uso de la demo ({{ $version }})</h1>

    <ol class="reglas">
        <li>Esta demo es un proyecto académico. Usá solo datos ficticios.</li>
        <li>Es para personas de 18 años o más.</li>
        <li>No escribas datos personales reales ni información de otras personas.</li>
        <li>Las cuentas y los datos pueden borrarse en cualquier momento, sin aviso.</li>
        <li>El servicio es gratuito y tiene topes de uso; puede no estar disponible.</li>
        <li>No intentes entrar a cuentas ajenas, saturar el sitio ni evitar los límites.</li>
    </ol>

    <p><a href="{{ route('inicio') }}">Volver al inicio</a></p>
  </div>
@endsection
