<?php

use App\Asistente\Servicio\ErroresJsonAsistente;
use App\Excepciones\RespuestaDeError;
use App\Http\Middleware\PruebaIaHabilitada;
use App\Http\Middleware\RegistrarSolicitud;
use App\Http\Middleware\VerificarCsrf;
use App\Logging\Registro;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        commands: __DIR__.'/../routes/console.php',
        then: function () {
            // Con sesión: grupo "web". Sin sesión (/salud, /estado, /reglas-de-uso): fuera del grupo.
            Route::middleware('web')->group(base_path('routes/web.php'));
            Route::group([], base_path('routes/sin_sesion.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prepend(RegistrarSolicitud::class);

        // Con el interruptor apagado, /admin/prueba-ia da 404 antes de sesión y CSRF.
        $middleware->append(PruebaIaHabilitada::class);

        // Sin intermediarios de confianza: ningún encabezado X-Forwarded-* se usa (queda para el jueves 3).
        $middleware->remove(TrustProxies::class);

        // Las contraseñas no se recortan ni se transforman. Estos dos formularios tampoco convierten vacíos a nulos.
        $middleware->trimStrings(except: ['contrasena', 'contrasena_confirmation']);
        $middleware->convertEmptyStringsToNull(except: [
            fn (Request $request) => $request->is('registro', 'ingreso'),
        ]);

        $middleware->web(replace: [PreventRequestForgery::class => VerificarCsrf::class]);

        $middleware->redirectGuestsTo(fn () => route('ingreso'));
        $middleware->redirectUsersTo(fn () => route('inicio'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontFlash(['contrasena', 'contrasena_confirmation', 'fecha_nacimiento']);

        // Solo clase, archivo y línea: nunca el mensaje de la excepción.
        $exceptions->report(fn (Throwable $e) => Registro::excepcion($e))->stop();

        // POST /asistente/consultas es JSON: su 419 (CSRF) y su 503 (base) salen como JSON, no como página.
        $exceptions->render(fn (Throwable $e, Request $request) => ErroresJsonAsistente::crear($e, $request));

        $exceptions->render(fn (Throwable $e, Request $request) => RespuestaDeError::crear($e, $request));
    })->create();
