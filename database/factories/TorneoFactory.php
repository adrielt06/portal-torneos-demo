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
            // El modelo exige indicar ambos al crear (no depende del valor por defecto de la base).
            // Por defecto, torneo ya publicado.
            'estado' => Torneo::ESTADO_ACTIVO,
            'publicado_en' => now(),
        ];
    }

    /**
     * Borrador: nunca publicado.
     */
    public function borrador(): static
    {
        return $this->state(fn () => [
            'estado' => Torneo::ESTADO_BORRADOR,
            'publicado_en' => null,
        ]);
    }

    /**
     * Cancelado (por defecto, un torneo que estuvo publicado, con motivo).
     */
    public function cancelado(string $motivo = 'Cancelado en las pruebas (ficticio).'): static
    {
        return $this->state(fn () => [
            'estado' => Torneo::ESTADO_CANCELADO,
            'cancelado_en' => now(),
            'cancelado_motivo' => $motivo,
        ]);
    }
}
