<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * Contraseña ficticia que usan las pruebas para ingresar con cuentas de la factory.
     */
    public const CLAVE_DE_PRUEBA = 'clave-ficticia-de-prueba';

    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'apodo' => 'Jugador '.fake()->unique()->numerify('######'),
            'correo' => fake()->unique()->bothify('usuario????####').'@ejemplo.test',
            'password' => static::$password ??= Hash::make(self::CLAVE_DE_PRUEBA),
            'rol' => 'jugador',
            'mayor_de_18_confirmado_en' => now(),
            'reglas_uso_version' => 'v1',
            'reglas_uso_aceptadas_en' => now(),
        ];
    }

    public function jugador(): static
    {
        return $this->state(fn (array $attributes) => [
            'rol' => 'jugador',
        ]);
    }

    public function administrador(): static
    {
        return $this->state(fn (array $attributes) => [
            'rol' => 'administrador',
        ]);
    }
}
