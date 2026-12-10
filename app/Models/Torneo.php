<?php

namespace App\Models;

use Database\Factories\TorneoFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

// Torneo ficticio de videojuegos. Los datos de ejemplo se cargan con una migración de datos;
// la aplicación no crea ni edita torneos.
#[Fillable(['slug', 'nombre', 'disciplina', 'descripcion', 'fecha_inicio'])]
class Torneo extends Model
{
    /** @use HasFactory<TorneoFactory> */
    use HasFactory;

    public const CREATED_AT = 'creado_en';

    // La tabla no tiene columna de actualización.
    public const UPDATED_AT = null;

    protected $table = 'torneos';

    protected $dateFormat = 'Y-m-d H:i:sP';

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
        ];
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
