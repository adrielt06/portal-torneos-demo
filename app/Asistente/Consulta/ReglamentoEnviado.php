<?php

namespace App\Asistente\Consulta;

use App\Models\Reglamento;

/**
 * Reglamento vigente tal como se envía al modelo y tal como se usa para validar las citas.
 * Son datos planos: no toca la base (salvo desdeModelo, que lee relaciones ya existentes).
 */
final readonly class ReglamentoEnviado
{
    /**
     * @param  list<array{numero: int, titulo: string, texto: string}>  $articulos  En orden por número.
     */
    public function __construct(
        public string $torneoNombre,
        public int $version,
        public array $articulos,
    ) {}

    /** Arma el reglamento desde el modelo (usa las relaciones torneo y articulos). */
    public static function desdeModelo(Reglamento $reglamento): self
    {
        $articulos = [];
        foreach ($reglamento->articulos as $articulo) {
            $articulos[] = [
                'numero' => (int) $articulo->numero,
                'titulo' => (string) $articulo->titulo,
                'texto' => (string) $articulo->texto,
            ];
        }

        return new self((string) $reglamento->torneo->nombre, (int) $reglamento->version, $articulos);
    }

    /** @return list<int> */
    public function numeros(): array
    {
        return array_values(array_map(static fn (array $a): int => $a['numero'], $this->articulos));
    }

    /** @return array{numero: int, titulo: string, texto: string}|null */
    public function articulo(int $numero): ?array
    {
        foreach ($this->articulos as $articulo) {
            if ($articulo['numero'] === $numero) {
                return $articulo;
            }
        }

        return null;
    }
}
