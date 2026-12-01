<?php

namespace Database\Factories;

use App\Models\PruebaIa;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PruebaIa>
 */
class PruebaIaFactory extends Factory
{
    /**
     * Estado predeterminado: una llamada terminada correctamente, con datos ficticios.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'clave_idempotencia' => fake()->uuid(),
            'variante' => fake()->randomElement(PruebaIa::VARIANTES),
            'estado' => 'ok',
            'user_id' => User::factory()->administrador(),
            'http' => 200,
            'ms' => fake()->numberBetween(300, 5000),
            'forma_respuesta' => 'raiz',
            'finish_reason' => 'stop',
            'json_valido' => true,
            'esquema_ok' => true,
            'cita_esperada' => true,
            'tokens_entrada' => 410,
            'tokens_salida' => 60,
            'tokens_total' => 470,
            'tokens_razonamiento' => null,
            'estructura_respuesta' => ['choices', 'usage'],
            'texto_respuesta' => '{"respuesta":"Cada equipo puede anotar 8 personas como máximo.","articulo":2,"no_se":false}',
            'created_at' => now(),
            'terminada_en' => now(),
        ];
    }

    /**
     * Reserva sin terminar: sin resultado ni hora de fin.
     */
    public function reservada(): static
    {
        return $this->state(fn (array $attributes) => [
            'estado' => 'reservada',
            'http' => null,
            'ms' => null,
            'forma_respuesta' => null,
            'finish_reason' => null,
            'json_valido' => null,
            'esquema_ok' => null,
            'cita_esperada' => null,
            'tokens_entrada' => null,
            'tokens_salida' => null,
            'tokens_total' => null,
            'tokens_razonamiento' => null,
            'estructura_respuesta' => null,
            'texto_respuesta' => null,
            'terminada_en' => null,
        ]);
    }

    /**
     * Llamada terminada con una categoría de error y sin datos de respuesta.
     */
    public function conError(string $estado = 'timeout', ?int $http = null): static
    {
        return $this->state(fn (array $attributes) => [
            'estado' => $estado,
            'http' => $http,
            'forma_respuesta' => null,
            'finish_reason' => null,
            'json_valido' => null,
            'esquema_ok' => null,
            'cita_esperada' => null,
            'tokens_entrada' => null,
            'tokens_salida' => null,
            'tokens_total' => null,
            'tokens_razonamiento' => null,
            'estructura_respuesta' => null,
            'texto_respuesta' => null,
        ]);
    }

    /**
     * Respuesta sin datos de consumo ("no informado", no cero).
     */
    public function sinTokens(): static
    {
        return $this->state(fn (array $attributes) => [
            'tokens_entrada' => null,
            'tokens_salida' => null,
            'tokens_total' => null,
            'tokens_razonamiento' => null,
        ]);
    }
}
