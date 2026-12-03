<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

// Fila única (id = 1) con el estado del disyuntor y los interruptores del asistente. Ningún campo
// se asigna en bloque: el estado, los apagados y las horas los cambia solo el código de la
// aplicación, de forma explícita (preferentemente con una sentencia atómica, no con save()).
// La base solo guarda el estado; las reglas del disyuntor no están en el modelo.
class EstadoAsistente extends Model
{
    public const ID = 1;

    public const ESTADO_CERRADO = 'cerrado';

    public const ESTADO_ABIERTO = 'abierto';

    public const ESTADO_PRUEBA = 'prueba';

    public const ESTADOS = ['cerrado', 'abierto', 'prueba'];

    public const CATEGORIAS_ERROR = ['timeout', 'conexion', 'http_4xx', 'http_5xx', 'respuesta_invalida', 'json_mode_no_cumplido', 'clave'];

    public const MOTIVOS_CAMBIO = ['fallas_seguidas', 'prueba_iniciada', 'prueba_vencida', 'prueba_ok', 'prueba_fallida', 'prueba_liberada', 'apagado_manual', 'encendido_manual', 'apagado_clave', 'cupo'];

    // Sin created_at ni updated_at: la hora del último cambio es la columna cambiado_en.
    public $timestamps = false;

    // La clave es 1 y no se genera sola.
    public $incrementing = false;

    protected $table = 'estado_asistente';

    protected $guarded = ['*'];

    protected $dateFormat = 'Y-m-d H:i:sP';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'id' => 'integer',
            'fallas_seguidas' => 'integer',
            'primera_falla_en' => 'datetime',
            'abierto_hasta' => 'datetime',
            'prueba_vence_en' => 'datetime',
            'apagado_manual' => 'boolean',
            'apagado_por_clave' => 'boolean',
            'cambiado_en' => 'datetime',
        ];
    }
}
