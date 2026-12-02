<?php

namespace Database\Factories;

use App\Models\ConsentimientoAsistente;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ConsentimientoAsistente>
 */
class ConsentimientoAsistenteFactory extends Factory
{
    /**
     * Consentimiento aceptado en la versión v1.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'usuario_id' => User::factory(),
            'version' => 'v1',
            'aceptado_en' => now(),
        ];
    }
}
