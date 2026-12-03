<?php

namespace App\Asistente\Servicio;

use App\Models\ConsultaAsistente;

/**
 * Resultado de la transacción corta de reserva (contrato, 4.2, paso 8).
 */
final readonly class Reserva
{
    /** Se insertó la fila `reservada`: hay que llamar a Cloudflare. */
    public const RESERVADA = 'reservada';

    /** La clave de idempotencia ya existía: no se llama. */
    public const EXISTENTE = 'existente';

    /** Hay otra consulta en curso en el sitio. */
    public const OCUPADO = 'ocupado';

    /** Un tope está alcanzado (ver `limite`). */
    public const TOPE = 'tope';

    /**
     * @param  string|null  $limite  limite_cuenta_hora, limite_cuenta_dia, limite_sitio_dia o limite_sitio_mes.
     * @param  int  $segundos  Segundos que faltan para cerrar la ventana del tope (Retry-After).
     * @param  int|null  $usadasCuentaDia  Respondidas del día de la cuenta (presente en una reserva, también para administrador; null en las demás respuestas).
     * @param  int|null  $usadasSitioDia  Llamadas del sitio en el día, con la de esta consulta.
     * @param  int|null  $usadasSitioMes  Llamadas del sitio en el mes, con la de esta consulta.
     */
    public function __construct(
        public string $tipo,
        public ?ConsultaAsistente $fila = null,
        public ?string $limite = null,
        public int $segundos = 0,
        public ?int $usadasCuentaDia = null,
        public ?int $usadasSitioDia = null,
        public ?int $usadasSitioMes = null,
    ) {}
}
