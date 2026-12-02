<?php

namespace Database\Factories;

use App\Models\Articulo;
use App\Models\Reglamento;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Articulo>
 */
class ArticuloFactory extends Factory
{
    /**
     * Artículo ficticio. Pasar "numero" y "reglamento_id" si hace falta un orden concreto.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'reglamento_id' => Reglamento::factory(),
            'numero' => 1,
            'titulo' => 'Artículo de prueba',
            'texto' => 'Cada equipo puede anotar hasta 8 personas en su lista. Texto ficticio para pruebas.',
        ];
    }
}
