<?php

namespace App\Models;

use Database\Factories\InscripcionFactory;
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

    public const ESTADOS = ['activa', 'baja'];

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
        ];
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
