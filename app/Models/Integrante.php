<?php

namespace App\Models;

use Database\Factories\IntegranteFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// Nada es asignable en bloque: inscripción, torneo, cuenta y rol se asignan de forma explícita.
// Solo hay filas para inscripciones activas.
class Integrante extends Model
{
    /** @use HasFactory<IntegranteFactory> */
    use HasFactory;

    public const ROL_CAPITAN = 'capitan';

    public const ROL_TITULAR = 'titular';

    public const ROL_SUPLENTE = 'suplente';

    public const ROLES = ['capitan', 'titular', 'suplente'];

    public const CREATED_AT = 'creado_en';

    // La tabla no tiene columna de actualización.
    public const UPDATED_AT = null;

    protected $table = 'integrantes';

    protected $dateFormat = 'Y-m-d H:i:sP';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'creado_en' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Inscripcion, $this>
     */
    public function inscripcion(): BelongsTo
    {
        return $this->belongsTo(Inscripcion::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function cuenta(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cuenta_id');
    }

    /**
     * @return BelongsTo<Torneo, $this>
     */
    public function torneo(): BelongsTo
    {
        return $this->belongsTo(Torneo::class);
    }
}
