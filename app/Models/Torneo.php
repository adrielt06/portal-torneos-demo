<?php

namespace App\Models;

use Database\Factories\TorneoFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

// Torneo ficticio de videojuegos. Los datos de ejemplo se cargan con una migración de datos y la
// persona administradora crea y edita torneos desde el panel. Al crear, el código debe indicar
// siempre el estado y publicado_en (ver booted): la base tiene valores por defecto solo para las
// migraciones viejas y no deben usarse desde la aplicación.
#[Fillable(['slug', 'nombre', 'disciplina', 'descripcion', 'fecha_inicio'])]
class Torneo extends Model
{
    /** @use HasFactory<TorneoFactory> */
    use HasFactory;

    // Estados (contrato panel-administrador, 11.1). Nunca se asignan en bloque.
    public const ESTADO_BORRADOR = 'borrador';

    public const ESTADO_ACTIVO = 'activo';

    public const ESTADO_CANCELADO = 'cancelado';

    public const ESTADOS = ['borrador', 'activo', 'cancelado'];

    public const CREATED_AT = 'creado_en';

    // La tabla no tiene columna de actualización.
    public const UPDATED_AT = null;

    protected $table = 'torneos';

    protected $dateFormat = 'Y-m-d H:i:sP';

    /**
     * Evita que el código se olvide de indicar el estado al crear un torneo. Solo controla la
     * creación; las ediciones no pasan por acá. publicado_en puede ser nulo, pero la clave tiene
     * que estar indicada.
     */
    protected static function booted(): void
    {
        static::creating(function (Torneo $torneo) {
            $atributos = $torneo->getAttributes();

            if (! array_key_exists('estado', $atributos) || ! in_array($atributos['estado'], self::ESTADOS, true)) {
                throw new \LogicException('Al crear un torneo hay que indicar un estado válido (borrador, activo o cancelado).');
            }
            if (! array_key_exists('publicado_en', $atributos)) {
                throw new \LogicException('Al crear un torneo hay que indicar publicado_en (nulo si es un borrador).');
            }
        });
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'fecha_inicio' => 'date:Y-m-d',
            'creado_en' => 'datetime',
            // Reglas de inscripción (contrato amistades-e-inscripcion, 5.1). No son asignables en bloque.
            'titulares_por_equipo' => 'integer',
            'permite_suplente' => 'boolean',
            'cupo_equipos' => 'integer',
            'cierre_inscripcion' => 'datetime',
            // Plazo del reglamento para cambiar el apodo (contrato perfil-e-historial, 4.1).
            // Nulo = no limita. No es asignable en bloque.
            'dias_limite_apodo' => 'integer',
            // Panel del administrador (contrato panel-administrador, 11.1). Ninguno es asignable en bloque.
            'publicado_en' => 'datetime',
            'cancelado_en' => 'datetime',
        ];
    }

    /**
     * Cuenta administradora que canceló el torneo (nula si nunca se canceló o la cuenta se borró).
     *
     * @return BelongsTo<User, $this>
     */
    public function canceladoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelado_por');
    }

    /**
     * Inscripciones que ocupan lugar: activas, más las descalificadas que no liberaron el lugar.
     * Usa inscripciones_lugares_ocupados_por_torneo_idx (el filtro repite el del índice).
     *
     * @return HasMany<Inscripcion, $this>
     */
    public function inscripcionesQueOcupanLugar(): HasMany
    {
        return $this->hasMany(Inscripcion::class)->where(function ($consulta) {
            $consulta->where('estado', Inscripcion::ESTADO_ACTIVA)
                ->orWhere(function ($descalificadas) {
                    $descalificadas->where('estado', Inscripcion::ESTADO_DESCALIFICADA)
                        ->where('descalificada_libera_cupo', false);
                });
        });
    }

    /**
     * Todas las inscripciones (activas y en baja).
     *
     * @return HasMany<Inscripcion, $this>
     */
    public function inscripciones(): HasMany
    {
        return $this->hasMany(Inscripcion::class);
    }

    /**
     * Solo las inscripciones activas (las que cuentan para el cupo).
     *
     * @return HasMany<Inscripcion, $this>
     */
    public function inscripcionesActivas(): HasMany
    {
        return $this->hasMany(Inscripcion::class)->where('estado', Inscripcion::ESTADO_ACTIVA);
    }

    /**
     * Todas las versiones del reglamento, de la más nueva a la más vieja.
     *
     * @return HasMany<Reglamento, $this>
     */
    public function reglamentos(): HasMany
    {
        return $this->hasMany(Reglamento::class)->orderByDesc('version');
    }

    /**
     * Reglamento vigente (la base garantiza que hay a lo sumo uno).
     *
     * @return HasOne<Reglamento, $this>
     */
    public function reglamentoVigente(): HasOne
    {
        return $this->hasOne(Reglamento::class)->where('vigente', true);
    }
}
