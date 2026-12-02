<?php

namespace App\Asistente\Servicio\Puntos;

use App\Asistente\Consulta\ResultadoConsulta;

/**
 * Punto de conexión del paso 14 (contrato, sección 13; jueves 3): registro del resultado para el
 * disyuntor. La tabla de clases es una PROPUESTA del contrato, todavía no aprobada.
 *
 *  - exito: cualquier respuesta del proveedor (respuesta_con_cita, no_se, no_verificada).
 *  - falla: timeout, conexion, http_5xx, respuesta_invalida, json_mode_no_cumplido, http_4xx.
 *  - apagar: clave.
 *  - cupo: limite_cloudflare (no suma fallas).
 *
 * Hoy no hace nada.
 */
class ResultadoParaDisyuntor
{
    public const EXITO = 'exito';

    public const FALLA = 'falla';

    public const APAGAR = 'apagar';

    public const CUPO = 'cupo';

    /** Clase del resultado, según la tabla propuesta. */
    public static function clase(ResultadoConsulta $resultado): string
    {
        if (! $resultado->esError()) {
            return self::EXITO;
        }

        return match ($resultado->categoriaError) {
            'clave' => self::APAGAR,
            'limite_cloudflare' => self::CUPO,
            default => self::FALLA,
        };
    }

    /**
     * @param  string  $clase  exito, falla, apagar o cupo.
     */
    public function registrar(string $clase): void
    {
        // Hoy no hace nada.
    }
}
