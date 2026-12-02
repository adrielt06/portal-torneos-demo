<?php

namespace App\Asistente\Servicio;

use App\Asistente\Consulta\Modo;
use App\Models\Reglamento;

/**
 * Pedido de consulta ya validado (contrato, 4.1). Con `errores` no vacío no se usa nada más.
 */
final readonly class PedidoValidado
{
    /**
     * @param  array<string, string>  $errores  Mensaje por campo (pregunta, torneo, clave_idempotencia, modo).
     * @param  string|null  $pregunta  Pregunta normalizada (de 3 a 500 caracteres).
     * @param  Reglamento|null  $reglamento  Reglamento vigente del torneo, con `torneo` y `articulos` cargados.
     * @param  string|null  $clave  UUID v4 en minúsculas.
     * @param  Modo|null  $modoPedido  Modo elegido en el pedido; solo si la cuenta es administrador y lo envió.
     */
    public function __construct(
        public array $errores,
        public ?string $pregunta,
        public ?Reglamento $reglamento,
        public ?string $clave,
        public ?Modo $modoPedido,
    ) {}
}
