<?php

namespace App\Models;

use Database\Factories\InscripcionFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

// Nada es asignable en bloque: torneo, capitán, nombre, clave de nombre, estado, reglamento y
// fechas se asignan de forma explícita en la aplicación, nunca desde un pedido. Las reglas
// (cupo, cierre, equipo completo) viven en el backend; la base solo guarda las restricciones duras.
class Inscripcion extends Model
{
    /** @use HasFactory<InscripcionFactory> */
    use HasFactory;

    public const ESTADO_ACTIVA = 'activa';

    public const ESTADO_BAJA = 'baja';

    public const ESTADO_DESCALIFICADA = 'descalificada';

    public const ESTADOS = ['activa', 'baja', 'descalificada'];

    public const CREATED_AT = 'creada_en';

    // La tabla no tiene columna de actualización (usa baja_en).
    public const UPDATED_AT = null;

    protected $table = 'inscripciones';

    protected $dateFormat = 'Y-m-d H:i:sP';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'reglamento_aceptado_en' => 'datetime',
            'creada_en' => 'datetime',
            'baja_en' => 'datetime',
            // Descalificación (contrato panel-administrador, 11.1). No son asignables en bloque.
            'descalificada_en' => 'datetime',
            'descalificada_libera_cupo' => 'boolean',
        ];
    }

    /**
     * Cuenta administradora que descalificó la inscripción.
     *
     * @return BelongsTo<User, $this>
     */
    public function descalificadaPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'descalificada_por');
    }

    /**
     * Lugares ocupados: activas más descalificadas que no liberaron el lugar.
     * Repite el filtro de inscripciones_lugares_ocupados_por_torneo_idx para poder usarlo.
     *
     * @param  Builder<Inscripcion>  $consulta
     */
    public function scopeQueOcupanLugar(Builder $consulta): void
    {
        $consulta->where(function (Builder $grupo) {
            $grupo->where('inscripciones.estado', self::ESTADO_ACTIVA)
                ->orWhere(function (Builder $d) {
                    $d->where('inscripciones.estado', self::ESTADO_DESCALIFICADA)
                        ->where('inscripciones.descalificada_libera_cupo', false);
                });
        });
    }

    /**
     * Inscripciones en las que la cuenta es capitán o integrante (activas y en baja).
     * Usa los índices inscripciones_capitan_idx e integrantes_cuenta_idx.
     *
     * @param  Builder<Inscripcion>  $consulta
     */
    public function scopeDeLaCuenta(Builder $consulta, int $cuentaId): void
    {
        // El grupo evita que el OR se mezcle con otras condiciones de la consulta.
        $consulta->where(function (Builder $grupo) use ($cuentaId) {
            $grupo->where('inscripciones.capitan_id', $cuentaId)
                ->orWhereHas('integrantes', fn (Builder $i) => $i->where('cuenta_id', $cuentaId));
        });
    }

    /**
     * @param  Builder<Inscripcion>  $consulta
     */
    public function scopeActivas(Builder $consulta): void
    {
        $consulta->where('inscripciones.estado', self::ESTADO_ACTIVA);
    }

    /**
     * Orden del historial: fecha de inicio del torneo (la más nueva primero) y, a igual fecha,
     * la inscripción creada más recientemente. El id desempata dos creadas en el mismo segundo.
     *
     * @param  Builder<Inscripcion>  $consulta
     */
    public function scopeEnOrdenDeHistorial(Builder $consulta): void
    {
        $consulta
            ->orderByDesc(
                Torneo::query()->select('fecha_inicio')->whereColumn('torneos.id', 'inscripciones.torneo_id')
            )
            ->orderByDesc('inscripciones.creada_en')
            ->orderByDesc('inscripciones.id');
    }

    /**
     * @return BelongsTo<Torneo, $this>
     */
    public function torneo(): BelongsTo
    {
        return $this->belongsTo(Torneo::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function capitan(): BelongsTo
    {
        return $this->belongsTo(User::class, 'capitan_id');
    }

    /**
     * Versión del reglamento que se aceptó.
     *
     * @return BelongsTo<Reglamento, $this>
     */
    public function reglamento(): BelongsTo
    {
        return $this->belongsTo(Reglamento::class);
    }

    /**
     * @return HasMany<Integrante, $this>
     */
    public function integrantes(): HasMany
    {
        return $this->hasMany(Integrante::class);
    }
}
