<?php

namespace App\Models;

use Database\Factories\AmistadFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// Nada es asignable en bloque: solicitante, destinatario, estado y fechas se asignan de forma
// explícita en la aplicación, nunca desde un pedido. Las reglas de amistad viven en el backend.
class Amistad extends Model
{
    /** @use HasFactory<AmistadFactory> */
    use HasFactory;

    public const ESTADO_PENDIENTE = 'pendiente';

    public const ESTADO_ACEPTADA = 'aceptada';

    public const ESTADO_RECHAZADA = 'rechazada';

    public const ESTADOS = ['pendiente', 'aceptada', 'rechazada'];

    public const CREATED_AT = 'creada_en';

    // La tabla no tiene columna de actualización (usa respondida_en).
    public const UPDATED_AT = null;

    protected $table = 'amistades';

    protected $dateFormat = 'Y-m-d H:i:sP';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'creada_en' => 'datetime',
            'respondida_en' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function solicitante(): BelongsTo
    {
        return $this->belongsTo(User::class, 'solicitante_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function destinatario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'destinatario_id');
    }
}
