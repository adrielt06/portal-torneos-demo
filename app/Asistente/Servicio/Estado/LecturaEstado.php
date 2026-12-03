<?php

namespace App\Asistente\Servicio\Estado;

use Carbon\CarbonImmutable;

/**
 * Foto de la fila de `estado_asistente` en un instante (contrato asistente-proteccion, 3.1).
 * Solo datos y cuentas sobre ellos: no guarda nada y no usa la base.
 */
final readonly class LecturaEstado
{
    public const CAUSA_MANUAL = 'apagado_manual';

    public const CAUSA_CLAVE = 'apagado_por_clave';

    public const CAUSA_DISYUNTOR = 'disyuntor_abierto';

    /** Retry-After cuando hay una prueba de reapertura en curso (contrato 3.7). */
    public const SEGUNDOS_PRUEBA_EN_CURSO = 5;

    public function __construct(
        public string $estado,
        public int $fallasSeguidas,
        public ?CarbonImmutable $primeraFallaEn,
        public ?CarbonImmutable $abiertoHasta,
        public ?CarbonImmutable $pruebaVenceEn,
        public bool $apagadoManual,
        public bool $apagadoPorClave,
        public ?string $ultimaCategoriaError,
        public ?CarbonImmutable $cambiadoEn,
        public ?string $motivoCambio,
        public CarbonImmutable $ahora,
    ) {}

    public static function desdeFila(object $fila, CarbonImmutable $ahora): self
    {
        return new self(
            (string) $fila->estado,
            (int) $fila->fallas_seguidas,
            self::hora($fila->primera_falla_en),
            self::hora($fila->abierto_hasta),
            self::hora($fila->prueba_vence_en),
            self::booleano($fila->apagado_manual),
            self::booleano($fila->apagado_por_clave),
            $fila->ultima_categoria_error === null ? null : (string) $fila->ultima_categoria_error,
            self::hora($fila->cambiado_en),
            $fila->motivo_cambio === null ? null : (string) $fila->motivo_cambio,
            $ahora,
        );
    }

    /** Disyuntor abierto y la espera todavía no terminó. */
    public function esperaVigente(): bool
    {
        return $this->estado === 'abierto'
            && $this->abiertoHasta !== null
            && $this->abiertoHasta->greaterThan($this->ahora);
    }

    /** Hay una prueba de reapertura reservada y su reserva no venció. */
    public function pruebaVigente(): bool
    {
        return $this->estado === 'prueba'
            && $this->pruebaVenceEn !== null
            && $this->pruebaVenceEn->greaterThan($this->ahora);
    }

    /** La próxima consulta que llegue puede ser la prueba de reapertura (3.6). */
    public function puedeIntentarPrueba(): bool
    {
        return ! $this->apagadoManual
            && ! $this->apagadoPorClave
            && in_array($this->estado, ['abierto', 'prueba'], true)
            && ! $this->esperaVigente()
            && ! $this->pruebaVigente();
    }

    /**
     * Causa real por la que el asistente no está disponible, con la prioridad
     * apagado_manual, apagado_por_clave, disyuntor_abierto (3.7). Null si está disponible
     * (también con la espera cumplida: ahí la próxima consulta puede ser la prueba).
     */
    public function causa(): ?string
    {
        if ($this->apagadoManual) {
            return self::CAUSA_MANUAL;
        }
        if ($this->apagadoPorClave) {
            return self::CAUSA_CLAVE;
        }
        if ($this->esperaVigente() || $this->pruebaVigente()) {
            return self::CAUSA_DISYUNTOR;
        }

        return null;
    }

    /** Motivo del cuerpo público: el apagado por clave se disfraza de apagado_manual (3.7). */
    public function motivoPublico(): ?string
    {
        $causa = $this->causa();

        return $causa === self::CAUSA_CLAVE ? self::CAUSA_MANUAL : $causa;
    }

    /** Valor de Retry-After: solo con disyuntor_abierto (mínimo 1; 5 si hay una prueba en curso). */
    public function segundosReintento(): ?int
    {
        if ($this->causa() !== self::CAUSA_DISYUNTOR) {
            return null;
        }
        if ($this->pruebaVigente()) {
            return self::SEGUNDOS_PRUEBA_EN_CURSO;
        }

        return max(1, $this->abiertoHasta->getTimestamp() - $this->ahora->getTimestamp());
    }

    /** Para el panel: segundos que faltan para poder probar (0 si ya se puede); null si no corresponde. */
    public function segundosParaPrueba(): ?int
    {
        if ($this->abiertoHasta === null || ! in_array($this->estado, ['abierto', 'prueba'], true)) {
            return null;
        }

        return max(0, $this->abiertoHasta->getTimestamp() - $this->ahora->getTimestamp());
    }

    private static function hora(mixed $valor): ?CarbonImmutable
    {
        if ($valor === null || $valor === '') {
            return null;
        }

        return CarbonImmutable::parse((string) $valor, 'UTC')->utc();
    }

    private static function booleano(mixed $valor): bool
    {
        return $valor === true || $valor === 1 || $valor === '1' || $valor === 't' || $valor === 'true';
    }
}
