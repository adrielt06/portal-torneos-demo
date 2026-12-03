<?php

namespace App\Asistente\Consulta;

/**
 * Resultado tipado de una consulta al modelo. Solo trae datos medidos o validados.
 * Nunca guarda texto del modelo salvo `respuestaTexto` en `respuesta_con_cita`,
 * nunca guarda razonamiento y nunca estima tokens.
 */
final readonly class ResultadoConsulta
{
    public const RESPUESTA_CON_CITA = 'respuesta_con_cita';

    public const NO_SE = 'no_se';

    public const NO_VERIFICADA = 'no_verificada';

    public const ERROR = 'error';

    /** Causas locales (sin llamada, o fallo interno). Nunca contienen texto de excepciones. */
    public const CAUSA_SIN_CONFIGURACION = 'sin_configuracion';

    public const CAUSA_SIN_TIEMPO = 'sin_tiempo';

    public const CAUSA_ERROR_INTERNO = 'error_interno';

    /**
     * @param  string  $tipo  respuesta_con_cita, no_se, no_verificada o error (coincide con `estado` de la fila).
     * @param  string  $modo  A, B o C: el modo con que se armó el pedido.
     * @param  array<string, mixed>  $payloadLog  Pedido con los textos ocultos.
     * @param  string|null  $categoriaError  Solo con tipo error: timeout, conexion, clave, limite_cloudflare, json_mode_no_cumplido, http_4xx, http_5xx o respuesta_invalida.
     * @param  string|null  $motivoValidacion  no_verificada: citas_invalidas, cita_inexistente o cifra_no_respaldada. error/respuesta_invalida: esquema solo si falla el formato del contenido.
     * @param  string|null  $respuestaTexto  Solo en respuesta_con_cita (hasta 400 caracteres).
     * @param  list<int>|null  $articulosCitados  Solo en respuesta_con_cita, de menor a mayor, para leer el texto literal de la base.
     * @param  int|null  $cantidadCitas  Cantidad de artículos citados (log), o null.
     * @param  list<string>  $estructuraRespuesta  Nombres de campos (nunca valores).
     * @param  int  $llamadasEnviadas  1 si se envió el pedido; 0 si no se llegó a enviar.
     * @param  string|null  $causaLocal  Una de las constantes CAUSA_*, si el problema fue local.
     */
    public function __construct(
        public string $tipo,
        public string $modo,
        public array $payloadLog,
        public ?string $categoriaError = null,
        public ?string $motivoValidacion = null,
        public ?string $respuestaTexto = null,
        public ?array $articulosCitados = null,
        public ?int $cantidadCitas = null,
        public ?int $http = null,
        public int $ms = 0,
        public ?string $formaRespuesta = null,
        public ?string $finishReason = null,
        public ?bool $jsonValido = null,
        public ?bool $esquemaOk = null,
        public ?bool $citaValida = null,
        public ?bool $cifrasOk = null,
        public ?int $tokensEntrada = null,
        public ?int $tokensSalida = null,
        public ?int $tokensTotal = null,
        public ?int $tokensRazonamiento = null,
        public ?float $neuronas = null,
        public array $estructuraRespuesta = [],
        public int $llamadasEnviadas = 1,
        public ?string $causaLocal = null,
    ) {}

    public function esError(): bool
    {
        return $this->tipo === self::ERROR;
    }

    /** Terminó en una de las tres respuestas del proveedor (cuenta como respondida en el tope diario). */
    public function esRespondida(): bool
    {
        return in_array($this->tipo, [self::RESPUESTA_CON_CITA, self::NO_SE, self::NO_VERIFICADA], true);
    }

    /**
     * Falla de conexión rápida: sin respuesta HTTP, categoría `conexion`, con llamada enviada y
     * en menos de 2 s. Es lo único que el contrato (9.2) deja reintentar; backend decide
     * además el tope del sitio y el tiempo que queda.
     */
    public function conexionRapida(): bool
    {
        return $this->tipo === self::ERROR
            && $this->categoriaError === 'conexion'
            && $this->causaLocal === null
            && $this->http === null
            && $this->llamadasEnviadas === 1
            && $this->ms < 2000;
    }

    /** Valor de `estado` en la bitácora: `ok` para las tres respuestas, o la categoría de error. */
    public function estadoLog(): string
    {
        return $this->esError() ? (string) $this->categoriaError : 'ok';
    }

    /**
     * Columnas de consultas_asistente que salen de este resultado (snake_case).
     * `estado` y `categoria_error` se asignan de forma explícita en el modelo;
     * `llamadas_enviadas` y las horas las maneja backend.
     *
     * @return array<string, mixed>
     */
    public function paraFila(): array
    {
        return [
            'estado' => $this->tipo,
            'categoria_error' => $this->categoriaError,
            'motivo_validacion' => $this->motivoValidacion,
            'modo' => $this->modo,
            'articulos_citados' => $this->articulosCitados,
            'respuesta_texto' => $this->respuestaTexto,
            'http' => $this->http,
            'ms' => $this->ms,
            'forma_respuesta' => $this->formaRespuesta,
            'finish_reason' => $this->finishReason,
            'tokens_entrada' => $this->tokensEntrada,
            'tokens_salida' => $this->tokensSalida,
            'tokens_total' => $this->tokensTotal,
            'tokens_razonamiento' => $this->tokensRazonamiento,
            'neuronas' => $this->neuronas,
        ];
    }

    /**
     * Campos del evento `asistente.consulta` que salen de este resultado (contrato 11.3).
     * Backend agrega ts, nivel, solicitud, torneo, versión, por_admin, llamadas, reintento,
     * ms totales y contadores. Sin pregunta, respuesta, citas ni razonamiento.
     *
     * @return array<string, mixed>
     */
    public function paraLog(): array
    {
        return [
            'origen' => 'cloudflare',
            'modelo' => ClienteAsistente::MODELO,
            'modo' => $this->modo,
            'payload' => $this->payloadLog,
            'estado' => $this->estadoLog(),
            'resultado' => $this->esRespondida() ? $this->tipo : null,
            'motivo_validacion' => $this->motivoValidacion,
            'http' => $this->http,
            'ms' => $this->ms,
            'forma_respuesta' => $this->formaRespuesta,
            'finish_reason' => $this->finishReason,
            'json_valido' => $this->jsonValido,
            'esquema_ok' => $this->esquemaOk,
            'cita_valida' => $this->citaValida,
            'cifras_ok' => $this->cifrasOk,
            'citas' => $this->cantidadCitas,
            'tokens_entrada' => $this->tokensEntrada,
            'tokens_salida' => $this->tokensSalida,
            'tokens_total' => $this->tokensTotal,
            'tokens_razonamiento' => $this->tokensRazonamiento,
            'neuronas' => $this->neuronas,
            'estructura_respuesta' => $this->estructuraRespuesta,
        ];
    }
}
