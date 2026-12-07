<?php

namespace Database\Factories;

use App\Models\Inscripcion;
use App\Models\Integrante;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Integrante>
 */
class IntegranteFactory extends Factory
{
    /**
     * Titular de una inscripción nueva. "torneo_id" se toma de la inscripción, para que la clave
     * foránea compuesta (inscripcion_id, torneo_id) siempre coincida.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'inscripcion_id' => Inscripcion::factory(),
            'torneo_id' => fn (array $attributes) => Inscripcion::query()->whereKey($attributes['inscripcion_id'])->value('torneo_id'),
            'cuenta_id' => User::factory(),
            'rol' => Integrante::ROL_TITULAR,
        ];
    }

    public function capitan(): static
    {
        return $this->state(fn (array $attributes) => ['rol' => Integrante::ROL_CAPITAN]);
    }

    public function suplente(): static
    {
        return $this->state(fn (array $attributes) => ['rol' => Integrante::ROL_SUPLENTE]);
    }
}
