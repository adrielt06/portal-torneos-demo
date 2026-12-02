<?php

namespace App\Asistente\PruebaIa;

/**
 * Resultado de una llamada de la prueba temporal a Cloudflare.
 * Solo trae datos medidos o validados; nunca estimados.
 */
final readonly class ResultadoPrueba
{
    /**
     * @param  list<string>  $estructuraRespuesta  Nombres de claves (contrato, sección 7).
     */
    public function __construct(
        public string $estado,
        public ?int $http = null,
        public int $ms = 0,
        public ?string $formaRespuesta = null,
        public ?string $finishReason = null,
        public ?bool $jsonValido = null,
        public ?bool $esquemaOk = null,
        public ?bool $citaEsperada = null,
        public ?int $tokensEntrada = null,
        public ?int $tokensSalida = null,
        public ?int $tokensTotal = null,
        public ?int $tokensRazonamiento = null,
        public array $estructuraRespuesta = [],
        public ?string $textoRespuesta = null,
    ) {}

    /**
     * Columnas de pruebas_ia (sin estado) en snake_case.
     *
     * @return array<string, mixed>
     */
    public function paraFila(): array
    {
        return [
            'http' => $this->http,
            'ms' => $this->ms,
            'forma_respuesta' => $this->formaRespuesta,
            'finish_reason' => $this->finishReason,
            'json_valido' => $this->jsonValido,
            'esquema_ok' => $this->esquemaOk,
            'cita_esperada' => $this->citaEsperada,
            'tokens_entrada' => $this->tokensEntrada,
            'tokens_salida' => $this->tokensSalida,
            'tokens_total' => $this->tokensTotal,
            'tokens_razonamiento' => $this->tokensRazonamiento,
            'estructura_respuesta' => $this->estructuraRespuesta,
            'texto_respuesta' => $this->textoRespuesta,
        ];
    }
}
