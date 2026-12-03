<?php

namespace App\Asistente\Servicio\Estado;

/**
 * Resultado del paso 4 con reserva (contrato asistente-proteccion, 3.6 y 3.7).
 *
 *  - permitida() y no esPrueba(): la consulta sigue con normalidad.
 *  - permitida() y esPrueba(): la consulta ganó la prueba de reapertura; hay que llevar `marcaPrueba`
 *    hasta el final y, si termina sin llamar a Cloudflare, devolverla a EstadoAsistente::liberarPrueba().
 *  - no permitida: 503 `asistente_no_disponible` con `motivoPublico`, `retryAfter` (solo con
 *    disyuntor_abierto) y `causa` (real; solo para el log).
 */
final readonly class EntradaAlAsistente
{
    private function __construct(
        public bool $permitida,
        public ?string $marcaPrueba,
        public ?string $causa,
        public ?string $motivoPublico,
        public ?int $retryAfter,
        public bool $pruebaPosible = false,
    ) {}

    public static function normal(): self
    {
        return new self(true, null, null, null, null);
    }

    /** Paso 4: la espera terminó; la consulta sigue sin marca y el paso 7 bis intenta reservar. */
    public static function pruebaPosible(): self
    {
        return new self(true, null, null, null, null, true);
    }

    public static function prueba(string $marca): self
    {
        return new self(true, $marca, null, null, null);
    }

    public static function noDisponible(LecturaEstado $lectura): self
    {
        return new self(false, null, $lectura->causa(), $lectura->motivoPublico(), $lectura->segundosReintento());
    }

    /** Perdió la carrera por la prueba: hay otra en curso. */
    public static function pruebaEnCurso(): self
    {
        return new self(
            false,
            null,
            LecturaEstado::CAUSA_DISYUNTOR,
            LecturaEstado::CAUSA_DISYUNTOR,
            LecturaEstado::SEGUNDOS_PRUEBA_EN_CURSO,
        );
    }

    public function esPrueba(): bool
    {
        return $this->marcaPrueba !== null;
    }
}
