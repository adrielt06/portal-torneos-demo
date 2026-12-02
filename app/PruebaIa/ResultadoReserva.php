<?php

namespace App\PruebaIa;

use App\Models\PruebaIa;

/**
 * Resultado de la transacción de reserva. Solo en RESERVADA hay que llamar a Cloudflare.
 */
final readonly class ResultadoReserva
{
    public const RESERVADA = 'reservada';

    public const REPETIDA = 'repetida';

    public const EN_CURSO = 'en_curso';

    public const TOPE = 'tope';

    public function __construct(
        public string $tipo,
        public ?PruebaIa $fila = null,
        public int $usadas = 0,
    ) {}
}
