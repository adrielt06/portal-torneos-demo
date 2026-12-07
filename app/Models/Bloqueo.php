<?php

namespace App\Models;

use Database\Factories\BloqueoFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// Nada es asignable en bloque: quién bloquea y a quién se asignan de forma explícita.
// Nunca se registra en logs quién bloqueó a quién.
class Bloqueo extends Model
{
    /** @use HasFactory<BloqueoFactory> */
    use HasFactory;

    public const CREATED_AT = 'creado_en';

    // La tabla no tiene columna de actualización.
    public const UPDATED_AT = null;

    protected $table = 'bloqueos';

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
     * @return BelongsTo<User, $this>
     */
    public function bloqueador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'bloqueador_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function bloqueado(): BelongsTo
    {
        return $this->belongsTo(User::class, 'bloqueado_id');
    }
}
