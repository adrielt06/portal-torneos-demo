<?php

namespace App\Sesion;

use Illuminate\Session\DatabaseSessionHandler;

/**
 * Manejador de sesiones en la base que no guarda la IP ni el navegador de la persona:
 * la tabla de sesiones no tiene esas columnas. El resto del comportamiento no cambia.
 */
class ManejadorSinHuella extends DatabaseSessionHandler
{
    protected function addRequestInformation(&$payload)
    {
        return $this;
    }
}
