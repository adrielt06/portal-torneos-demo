<?php

namespace Database\Factories;

use App\Models\Bloqueo;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Bloqueo>
 */
class BloqueoFactory extends Factory
{
    /**
     * Bloqueo entre dos cuentas nuevas.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'bloqueador_id' => User::factory(),
            'bloqueado_id' => User::factory(),
        ];
    }
}
