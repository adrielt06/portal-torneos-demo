<?php

namespace App\Asistente\Servicio\Puntos;

use App\Models\Torneo;
use Illuminate\Http\JsonResponse;

/**
 * Punto de conexión del paso 7 (contrato, sección 13; jueves 3): filtros de entrada.
 * Recibe la pregunta ya normalizada y el torneo.
 *
 * Hoy deja pasar siempre. Un rechazo en este paso no reserva ni cuenta.
 */
class FiltroEntrada
{
    /**
     * @return JsonResponse|null null si pasa; si no, la respuesta propia que desvía la consulta
     *                           (sin llamar ni contar).
     */
    public function evaluar(string $preguntaNormalizada, Torneo $torneo): ?JsonResponse
    {
        return null;
    }
}
