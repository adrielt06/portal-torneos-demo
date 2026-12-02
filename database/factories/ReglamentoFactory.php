<?php

namespace Database\Factories;

use App\Models\Articulo;
use App\Models\Reglamento;
use App\Models\Torneo;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Reglamento>
 */
class ReglamentoFactory extends Factory
{
    /**
     * Reglamento vigente, versión 1, de un torneo nuevo. "palabras" es un valor fijo: la base no
     * deja cambiarlo después de crear el reglamento.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'torneo_id' => Torneo::factory(),
            'version' => 1,
            'vigente' => true,
            'publicado_en' => now(),
            'palabras' => 60,
        ];
    }

    /**
     * Versión anterior (no vigente).
     */
    public function anterior(int $version = 1): static
    {
        return $this->state(fn (array $attributes) => [
            'version' => $version,
            'vigente' => false,
        ]);
    }

    /**
     * Crea N artículos numerados de 1 a N (consecutivos, como exige la base al confirmar).
     */
    public function conArticulos(int $cantidad = 3): static
    {
        return $this->afterCreating(function (Reglamento $reglamento) use ($cantidad) {
            for ($numero = 1; $numero <= $cantidad; $numero++) {
                Articulo::factory()->create([
                    'reglamento_id' => $reglamento->id,
                    'numero' => $numero,
                ]);
            }
        });
    }
}
