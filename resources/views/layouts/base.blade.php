<!DOCTYPE html>
{{-- Plantilla común. No usa sesión, auth, @csrf, old(), session(), $errors ni la base: sirve también para estado, reglas y errores. --}}
<html lang="es-AR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light dark">
    <meta name="robots" content="noindex">
    <title>@yield('titulo') · Portal de Torneos — demo académica</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
</head>
<body>
    <a class="saltar" href="#contenido">Saltar al contenido</a>

    <div class="franja-demo">Demo académica con datos ficticios</div>

    <header class="cabecera">
        <a class="marca" href="{{ route('inicio') }}">Portal de Torneos — demo académica</a>
        <nav aria-label="Principal">
            <ul class="menu">
                <li><a href="{{ route('inicio') }}">Inicio</a></li>
                <li><a href="{{ url('/torneos') }}">Torneos</a></li>
                <li><a href="{{ route('reglas') }}">Reglas de uso</a></li>
                <li><a href="{{ route('estado') }}">Estado</a></li>
            </ul>
        </nav>
    </header>

    <main id="contenido" tabindex="-1">
        @yield('contenido')
    </main>

    <footer class="pie">
        <p>Proyecto académico. Todos los datos son ficticios. No escribas datos reales.</p>
    </footer>
</body>
</html>
