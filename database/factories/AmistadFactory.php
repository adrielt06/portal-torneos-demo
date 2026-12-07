<?php

namespace Database\Factories;

use App\Models\Amistad;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Amistad>
 */
class AmistadFactory extends Factory
{
    /**
     * Solicitud pendiente entre dos cuentas nuevas.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'solicitante_id' => User::factory(),
            'destinatario_id' => User::factory(),
            'estado' => Amistad::ESTADO_PENDIENTE,
            'respondida_en' => null,
        ];
    }

    public function aceptada(): static
    {
        return $this->state(fn (array $attributes) => [
            'estado' => Amistad::ESTADO_ACEPTADA,
            'respondida_en' => now(),
        ]);
    }

    /**
     * Rechazada. Se puede indicar cuándo, para probar la espera de 1 hora del reintento.
     */
    public function rechazada(mixed $respondidaEn = null): static
    {
        return $this->state(fn (array $attributes) => [
            'estado' => Amistad::ESTADO_RECHAZADA,
            'respondida_en' => $respondidaEn ?? now(),
        ]);
    }
}
