<!DOCTYPE html>
{{-- Plantilla común. Sirve también para estado, reglas y errores: ahí no lee la sesión. Solo el bloque de sesión usa Auth y @csrf, y no se dibuja en esas páginas. --}}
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
                    <li><a href="{{ route('noticias') }}" @if (request()->routeIs('noticias')) aria-current="page" @endif>Noticias</a></li>
                    <li><a href="{{ route('calendario') }}" @if (request()->routeIs('calendario')) aria-current="page" @endif>Calendario</a></li>
                    <li><a href="{{ route('reglas') }}" @if (request()->routeIs('reglas')) aria-current="page" @endif>Reglas de uso</a></li>
                    <li><a href="{{ route('estado') }}" @if (request()->routeIs('estado')) aria-current="page" @endif>Estado</a></li>
                    @php
                        // Solo navegación: la ruta está protegida en el servidor. Sin sesión (p. ej. páginas de error) no se muestra.
                        try { $verAdmin = \Illuminate\Support\Facades\Auth::user()?->rol === 'administrador'; } catch (\Throwable $e) { $verAdmin = false; }
                    @endphp
                    @php
                        // Solo navegación: con sesión se ven los enlaces de amistades, inscripciones y perfil (el servidor protege las rutas).
                        try { $verSesion = \Illuminate\Support\Facades\Auth::check(); } catch (\Throwable $e) { $verSesion = false; }
                    @endphp
                    @if ($verSesion)
                        <li><a href="{{ url('/amigos') }}" @if (request()->is('amigos', 'amigos/*')) aria-current="page" @endif>Amigos</a></li>
                        <li><a href="{{ url('/mis-inscripciones') }}" @if (request()->is('mis-inscripciones')) aria-current="page" @endif>Mis inscripciones</a></li>
                        <li><a href="{{ url('/perfil') }}" @if (request()->is('perfil', 'perfil/*')) aria-current="page" @endif>Mi perfil</a></li>
                    @endif
                    @if ($verAdmin)
                        <li><a href="{{ route('admin.asistente') }}" @if (request()->routeIs('admin.asistente*')) aria-current="page" @endif><svg class="icono" width="18" height="18" aria-hidden="true"><use href="#i-panel"/></svg>Administración</a></li>
                        <li><a href="{{ url('/admin/torneos') }}" @if (request()->is('admin/torneos', 'admin/torneos/*')) aria-current="page" @endif>Administrar torneos</a></li>
                        <li><a href="{{ route('admin.publicaciones.index') }}" @if (request()->is('admin/publicaciones', 'admin/publicaciones/*')) aria-current="page" @endif>Publicaciones</a></li>
                    @endif
                </ul>
            </nav>
            @php
                // Bloque de sesión (RI-25): no aparece en /estado, /reglas-de-uso ni en las páginas de error
                // (las de error reciben $codigo y $exception). Solo se consulta la sesión en las demás páginas.
                $mostrarBloqueSesion = ! request()->routeIs('estado', 'reglas') && ! isset($exception) && ! isset($codigo);
                $apodoSesion = null;
                if ($mostrarBloqueSesion && $verSesion) {
                    try { $apodoSesion = (string) \Illuminate\Support\Facades\Auth::user()?->apodo; } catch (\Throwable $e) { $apodoSesion = null; }
                }
            @endphp
            @if ($mostrarBloqueSesion)
                <div class="sesion-cab">
                    @if ($apodoSesion !== null && $apodoSesion !== '')
                        <p class="sesion-cab-apodo"><span class="solo-lectores">Sesión iniciada como </span><span class="sesion-cab-nombre">{{ $apodoSesion }}</span></p>
                        <form method="POST" action="{{ route('salida') }}">
                            @csrf
                            <button type="submit" class="boton boton-secundario">Cerrar sesión</button>
                        </form>
                    @else
                        <a class="boton boton-secundario" href="{{ route('ingreso') }}">Ingresar</a>
                    @endif
                </div>
            @endif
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
    <script src="{{ asset('js/interfaz.js') }}?v={{ @filemtime(public_path('js/interfaz.js')) }}" defer></script>
</body>
</html>
