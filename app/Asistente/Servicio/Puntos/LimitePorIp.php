<?php

namespace App\Asistente\Servicio\Puntos;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Punto de conexión del paso 7 (contrato, sección 13; jueves 3): límite por IP.
 *
 * Hoy deja pasar siempre y NO usa ni guarda la IP. Cuando se implemente, solo podrá usar la IP
 * comprobada con los intermediarios de confianza (nunca una IP enviada por la persona).
 */
class LimitePorIp
{
    /**
     * @return JsonResponse|null null si pasa; si no, un 429 con código propio.
     */
    public function evaluar(Request $request): ?JsonResponse
    {
        return null;
    }
}
