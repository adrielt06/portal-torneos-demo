<?php

namespace App\Support\Panel;

use App\Asistente\Servicio\Puntos\FiltroEntrada;

/**
 * Reutiliza las categorías `datos_personales` e `instrucciones` del filtro del asistente
 * (App\Asistente\Servicio\Puntos\FiltroEntrada) sin copiar su lógica. Ese filtro expone
 * `motivo()`, que además aplica `fuera_de_alcance` y se apaga con ASISTENTE_FILTRO_INYECCION;
 * el panel necesita cada categoría por separado y siempre activa (D-115), así que llama
 * directamente a los métodos públicos de cada categoría.
 * Todo es local: sin red, sin base y de tiempo lineal.
 */
final class FiltrosDeTexto
{
    /**
     * @return array{datos_personales: bool, instrucciones: bool}
     */
    public static function evaluar(string $texto): array
    {
        $copia = FiltroEntrada::copia($texto);

        return [
            'datos_personales' => FiltroEntrada::tieneDatosPersonales($copia),
            'instrucciones' => FiltroEntrada::pareceInyeccion($copia),
        ];
    }

    /** Solo la categoría `datos_personales` (motivos de cancelación y descalificación). */
    public static function tieneDatosPersonales(string $texto): bool
    {
        return FiltroEntrada::tieneDatosPersonales(FiltroEntrada::copia($texto));
    }
}
