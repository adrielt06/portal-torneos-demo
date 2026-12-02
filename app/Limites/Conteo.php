<?php

namespace App\Limites;

/**
 * Resultado de contar un intento: cuántos van en la ventana y cuántos segundos faltan para que cierre.
 */
final readonly class Conteo
{
    public function __construct(
        public int $intentos,
        public int $segundos,
    ) {}

    public function supera(int $tope): bool
    {
        return $this->intentos > $tope;
    }
}
