<?php

namespace App\Asistente\Servicio;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Ventanas fijas en UTC (contrato, sección 7): la hora empieza en el minuto 00, el día a las
 * 00:00 UTC (21:00 de Argentina del día anterior) y el mes calendario el día 1 a las 00:00 UTC.
 */
final readonly class Ventanas
{
    public CarbonImmutable $ahora;

    public CarbonImmutable $inicioHora;

    public CarbonImmutable $finHora;

    public CarbonImmutable $inicioDia;

    public CarbonImmutable $finDia;

    public CarbonImmutable $inicioMes;

    public CarbonImmutable $finMes;

    public function __construct(CarbonInterface $instante)
    {
        $ahora = CarbonImmutable::instance($instante)->utc();

        $this->ahora = $ahora;
        $this->inicioHora = $ahora->startOfHour();
        $this->finHora = $this->inicioHora->addHour();
        $this->inicioDia = $ahora->startOfDay();
        $this->finDia = $this->inicioDia->addDay();
        $this->inicioMes = $ahora->startOfMonth();
        $this->finMes = $this->inicioMes->addMonthNoOverflow();
    }

    /** Con el reloj de la aplicación (el que controlan las pruebas). */
    public static function ahora(): self
    {
        return new self(now());
    }

    /**
     * Valor para comparar columnas timestamptz: lleva el desfase, así no depende de la zona
     * de la sesión de la base.
     */
    public static function sql(CarbonInterface $instante): string
    {
        return CarbonImmutable::instance($instante)->utc()->format('Y-m-d H:i:sP');
    }

    /** Segundos que faltan para cerrar la ventana (al menos 1). */
    public function segundosHasta(CarbonImmutable $fin): int
    {
        return max(1, $fin->getTimestamp() - $this->ahora->getTimestamp());
    }
}
