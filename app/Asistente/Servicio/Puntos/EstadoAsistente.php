<?php

namespace App\Asistente\Servicio\Puntos;

/**
 * Punto de conexión del paso 4 (contrato, sección 13; jueves 3): estado del asistente
 * (interruptor del panel, disyuntor, apagado por clave o modelo).
 *
 * Hoy deja pasar siempre. El jueves se reemplaza (se enlaza otra clase en el contenedor) sin
 * cambiar el recorrido de la consulta.
 */
class EstadoAsistente
{
    /**
     * @return string|null null si el asistente está disponible; si no, el motivo
     *                     (`apagado_manual`, `disyuntor_abierto` o `apagado_por_clave`).
     */
    public function motivoNoDisponible(): ?string
    {
        return null;
    }
}
