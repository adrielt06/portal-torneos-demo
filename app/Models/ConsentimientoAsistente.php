<?php

namespace App\Models;

use Database\Factories\ConsentimientoAsistenteFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// Nada se asigna en bloque: usuario_id, version y aceptado_en se asignan de forma explícita.
// Único por (usuario_id, version): la aceptación repetida no duplica.
class ConsentimientoAsistente extends Model
{
    /** @use HasFactory<ConsentimientoAsistenteFactory> */
    use HasFactory;

    // La hora de aceptación es la columna aceptado_en; no hay columna de actualización.
    public const CREATED_AT = 'aceptado_en';

    public const UPDATED_AT = null;

    protected $table = 'consentimientos_asistente';

    protected $dateFormat = 'Y-m-d H:i:sP';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'aceptado_en' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_id');
    }
}
