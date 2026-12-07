<?php

namespace App\Amistades;

use RuntimeException;

/**
 * Error de negocio con su código de página (data-error) y su respuesta HTTP.
 * Con http = 302 el controlador redirige de vuelta con el mensaje; con otro valor muestra la
 * misma página con ese estado. El mensaje es un texto fijo del contrato: nunca de una excepción de la base.
 */
final class ErrorDeRegla extends RuntimeException
{
    /**
     * @param  array<string, string>  $cabeceras
     */
    public function __construct(
        public readonly string $codigo,
        string $mensaje,
        public readonly int $http = 409,
        public readonly array $cabeceras = [],
    ) {
        parent::__construct($mensaje);
    }

    public static function limite(int $segundos): self
    {
        $segundos = max(1, $segundos);

        return new self('limite_usuario', Mensajes::limite($segundos), 429, ['Retry-After' => (string) $segundos]);
    }

    public static function ocupado(): self
    {
        return new self('ocupado', Mensajes::OCUPADO, 503, ['Retry-After' => '5']);
    }

    public static function campo(string $codigo, string $mensaje): self
    {
        return new self($codigo, $mensaje, 302);
    }

    public function redirige(): bool
    {
        return $this->http === 302;
    }

    /**
     * Datos para la página: el código va en data-error y el mensaje es el texto visible.
     *
     * @return array{codigo: string, mensaje: string}
     */
    public function paraPagina(): array
    {
        return ['codigo' => $this->codigo, 'mensaje' => $this->getMessage()];
    }
}
