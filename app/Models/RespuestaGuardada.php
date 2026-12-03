<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// Se asignan en bloque solo el texto cargado y su metadato de origen. reglamento_id se asigna de
// forma explícita. Una fila guardada no se edita ni se borra (la base lo impide). No guarda
// preguntas ni respuestas de usuarios.
#[Fillable([
    'orden',
    'pregunta',
    'respuesta',
    'articulos',
    'modelo',
    'generada_en',
])]
class RespuestaGuardada extends Model
{
    // Sin columna de actualización: la fila no cambia.
    public const CREATED_AT = 'creada_en';

    public const UPDATED_AT = null;

    protected $table = 'respuestas_guardadas';

    protected $dateFormat = 'Y-m-d H:i:sP';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'orden' => 'integer',
            'articulos' => 'array',
            'generada_en' => 'datetime',
            'creada_en' => 'datetime',
        ];
    }

    /**
     * Versión del reglamento a la que corresponde (de ahí salen el torneo y la versión).
     *
     * @return BelongsTo<Reglamento, $this>
     */
    public function reglamento(): BelongsTo
    {
        return $this->belongsTo(Reglamento::class);
    }
}
