<?php

namespace App\Models;

use Database\Factories\ConsultaAsistenteFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// Se asignan en bloque solo la clave, los datos de la pregunta (HMAC y largo), el modo y los datos
// medidos o validados de la respuesta. usuario_id, torneo_id, reglamento_id, estado,
// categoria_error, motivo_validacion, llamadas_enviadas, creada_en y terminada_en se asignan de
// forma explícita. Nunca se guarda el texto de la pregunta.
#[Fillable([
    'clave_idempotencia',
    'pregunta_hmac',
    'pregunta_largo',
    'modo',
    'articulos_citados',
    'respuesta_texto',
    'http',
    'ms',
    'forma_respuesta',
    'finish_reason',
    'tokens_entrada',
    'tokens_salida',
    'tokens_total',
    'tokens_razonamiento',
    'neuronas',
])]
class ConsultaAsistente extends Model
{
    /** @use HasFactory<ConsultaAsistenteFactory> */
    use HasFactory;

    public const ESTADO_RESERVADA = 'reservada';

    public const ESTADO_RESPUESTA_CON_CITA = 'respuesta_con_cita';

    public const ESTADO_NO_SE = 'no_se';

    public const ESTADO_NO_VERIFICADA = 'no_verificada';

    public const ESTADO_ERROR = 'error';

    public const ESTADOS = ['reservada', 'respuesta_con_cita', 'no_se', 'no_verificada', 'error'];

    /** Estados que cuentan como "consulta respondida" en el tope diario de la cuenta. */
    public const ESTADOS_RESPONDIDA = ['respuesta_con_cita', 'no_se', 'no_verificada'];

    public const CATEGORIAS_ERROR = ['timeout', 'conexion', 'clave', 'limite_cloudflare', 'json_mode_no_cumplido', 'http_4xx', 'http_5xx', 'respuesta_invalida'];

    public const MOTIVOS_VALIDACION = ['esquema', 'citas_invalidas', 'cita_inexistente', 'cifra_no_respaldada'];

    public const MODOS = ['A', 'B', 'C'];

    public const FORMAS_RESPUESTA = ['raiz', 'result', 'ninguna'];

    public const FINISH_REASONS = ['stop', 'length', 'tool_calls', 'content_filter', 'function_call', 'otro'];

    // Con timestamps activos, Eloquent completa creada_en con el reloj de la aplicación (el que
    // controlan las pruebas) si no se asignó antes. La tabla no tiene columna de actualización.
    public const CREATED_AT = 'creada_en';

    public const UPDATED_AT = null;

    protected $table = 'consultas_asistente';

    protected $dateFormat = 'Y-m-d H:i:sP';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'pregunta_largo' => 'integer',
            'articulos_citados' => 'array',
            'llamadas_enviadas' => 'integer',
            'http' => 'integer',
            'ms' => 'integer',
            'tokens_entrada' => 'integer',
            'tokens_salida' => 'integer',
            'tokens_total' => 'integer',
            'tokens_razonamiento' => 'integer',
            // numeric(12,4) llega como texto desde PostgreSQL; 'float' lo devuelve como número
            // (null si es nulo). 'decimal:4' devolvería texto, por eso no se usa.
            'neuronas' => 'float',
            'creada_en' => 'datetime',
            'terminada_en' => 'datetime',
        ];
    }

    /**
     * Cuenta que hizo la consulta (nulo si la cuenta se borró).
     *
     * @return BelongsTo<User, $this>
     */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_id');
    }

    /**
     * @return BelongsTo<Torneo, $this>
     */
    public function torneo(): BelongsTo
    {
        return $this->belongsTo(Torneo::class);
    }

    /**
     * Versión del reglamento con la que se respondió.
     *
     * @return BelongsTo<Reglamento, $this>
     */
    public function reglamento(): BelongsTo
    {
        return $this->belongsTo(Reglamento::class);
    }
}
