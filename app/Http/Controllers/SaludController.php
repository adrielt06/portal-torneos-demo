<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;

/**
 * Comprobación de Render. No usa la base, la sesión ni la caché, y no escribe logs.
 */
class SaludController extends Controller
{
    public function __invoke(): JsonResponse
    {
        // Sin response(): esa función crea el Redirector, que resuelve la sesión.
        // Symfony agrega ", private" al valor; "no-store" queda igual.
        return new JsonResponse(['estado' => 'ok'], 200, ['Cache-Control' => 'no-store']);
    }
}
