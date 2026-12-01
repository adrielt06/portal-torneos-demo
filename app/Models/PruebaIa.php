<?php

namespace App\Models;

use Database\Factories\PruebaIaFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// Se asignan en bloque solo la clave, la variante y los datos medidos de la respuesta.
// estado, user_id, terminada_en y created_at se asignan de forma explícita.
#[Fillable([
    'clave_idempotencia',
    'variante',
    'http',
    'ms',
    'forma_respuesta',
    'finish_reason',
    'json_valido',
    'esquema_ok',
    'cita_esperada',
    'tokens_entrada',
    'tokens_salida',
    'tokens_total',
    'tokens_razonamiento',
    'estructura_respuesta',
    'texto_respuesta',
])]
class PruebaIa extends Model
{
    /** @use HasFactory<PruebaIaFactory> */
    use HasFactory;

    public const VARIANTES = ['A', 'B', 'C'];

    public const ESTADO_RESERVADA = 'reservada';

    public const ESTADO_OK = 'ok';

    public const ESTADOS = [
        'reservada',
        'ok',
        'timeout',
        'conexion',
        'clave',
        'limite_cloudflare',
        'json_mode_no_cumplido',
        'http_4xx',
        'http_5xx',
        'respuesta_invalida',
    ];

    public const FORMAS_RESPUESTA = ['raiz', 'result', 'ninguna'];

    public const FINISH_REASONS = ['stop', 'length', 'tool_calls', 'content_filter', 'function_call', 'otro'];

    protected $table = 'pruebas_ia';

    protected $dateFormat = 'Y-m-d H:i:sP';

    // created_at lo completa la base con su reloj; la tabla no tiene updated_at.
    public $timestamps = false;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'http' => 'integer',
            'ms' => 'integer',
            'json_valido' => 'boolean',
            'esquema_ok' => 'boolean',
            'cita_esperada' => 'boolean',
            'tokens_entrada' => 'integer',
            'tokens_salida' => 'integer',
            'tokens_total' => 'integer',
            'tokens_razonamiento' => 'integer',
            'estructura_respuesta' => 'array',
            'created_at' => 'datetime',
            'terminada_en' => 'datetime',
        ];
    }

    /**
     * Usuario que ejecutó la prueba (nulo si la cuenta se borró).
     *
     * @return BelongsTo<User, $this>
     */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
