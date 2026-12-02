<?php

namespace Database\Factories;

use App\Models\Torneo;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Torneo>
 */
class TorneoFactory extends Factory
{
    /**
     * Torneo ficticio con un slug único (no choca con los de los datos de ejemplo).
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'slug' => 'torneo-prueba-'.fake()->unique()->numberBetween(1, 999999),
            'nombre' => 'Torneo de prueba (ficticio)',
            'disciplina' => 'Videojuego genérico',
            'descripcion' => 'Torneo ficticio creado solo para las pruebas automáticas.',
            'fecha_inicio' => '2027-06-01',
        ];
    }
}
