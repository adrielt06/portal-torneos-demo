<!DOCTYPE html>
{{-- Plantilla común. No usa sesión, auth, @csrf, old(), session(), $errors ni la base: sirve también para estado, reglas y errores. --}}
<html lang="es-AR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="dark light">
    <meta name="robots" content="noindex">
    <title>@yield('titulo') · Portal de Torneos — demo académica</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}?v={{ @filemtime(public_path('css/app.css')) }}">
</head>
<body>
    @include('partials.iconos')

    <a class="saltar" href="#contenido">Saltar al contenido</a>

    <div class="franja-demo"><svg class="icono" width="18" height="18" aria-hidden="true"><use href="#i-info"/></svg>Demo académica con datos ficticios</div>

    <header class="cabecera">
        <div class="cabecera-int">
            <a class="marca" href="{{ route('inicio') }}"><svg class="marca-logo" width="34" height="34" aria-hidden="true"><use href="#logo"/></svg><span>Portal de Torneos — demo académica</span></a>
            <nav aria-label="Principal">
                <ul class="menu">
                    <li><a href="{{ route('inicio') }}" @if (request()->routeIs('inicio')) aria-current="page" @endif>Inicio</a></li>
                    <li><a href="{{ url('/torneos') }}" @if (request()->is('torneos', 'torneos/*')) aria-current="page" @endif>Torneos</a></li>
                    <li><a href="{{ route('reglas') }}" @if (request()->routeIs('reglas')) aria-current="page" @endif>Reglas de uso</a></li>
                    <li><a href="{{ route('estado') }}" @if (request()->routeIs('estado')) aria-current="page" @endif>Estado</a></li>
                    @php
                        // Solo navegación: la ruta está protegida en el servidor. Sin sesión (p. ej. páginas de error) no se muestra.
                        try { $verAdmin = \Illuminate\Support\Facades\Auth::user()?->rol === 'administrador'; } catch (\Throwable $e) { $verAdmin = false; }
                    @endphp
                    @php
                        // Solo navegación: con sesión se ven los enlaces de amistades e inscripciones (el servidor protege las rutas).
                        try { $verSesion = \Illuminate\Support\Facades\Auth::check(); } catch (\Throwable $e) { $verSesion = false; }
                    @endphp
                    @if ($verSesion)
                        <li><a href="{{ url('/amigos') }}" @if (request()->is('amigos', 'amigos/*')) aria-current="page" @endif>Amigos</a></li>
                        <li><a href="{{ url('/mis-inscripciones') }}" @if (request()->is('mis-inscripciones')) aria-current="page" @endif>Mis inscripciones</a></li>
                    @endif
                    @if ($verAdmin)
                        <li><a href="{{ route('admin.asistente') }}" @if (request()->routeIs('admin.asistente*')) aria-current="page" @endif><svg class="icono" width="18" height="18" aria-hidden="true"><use href="#i-panel"/></svg>Administración</a></li>
                    @endif
                </ul>
            </nav>
        </div>
    </header>

    <main id="contenido" class="contenido" tabindex="-1">
        @yield('contenido')
    </main>

    <footer class="pie">
        <div class="pie-int">
            <p>Proyecto académico. Todos los datos son ficticios. No escribas datos reales.</p>
        </div>
    </footer>
</body>
</html>
