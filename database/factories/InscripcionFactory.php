<?php

namespace Database\Factories;

use App\Models\Inscripcion;
use App\Models\Integrante;
use App\Models\Reglamento;
use App\Models\Torneo;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Inscripcion>
 */
class InscripcionFactory extends Factory
{
    /**
     * Inscripción activa de un equipo en un torneo nuevo. El reglamento es siempre del mismo torneo:
     * se usa el vigente si ya existe y, si no, se crea uno. "nombre_clave" se calcula igual que
     * lo hace la aplicación (minúsculas y espacios reducidos). No crea integrantes: ver conCapitan().
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'torneo_id' => Torneo::factory(),
            'capitan_id' => User::factory(),
            'nombre_equipo' => 'Equipo '.fake()->unique()->numerify('######'),
            'nombre_clave' => fn (array $attributes) => $attributes['nombre_equipo'] === null
                ? null
                : mb_strtolower(trim(preg_replace('/\s+/u', ' ', $attributes['nombre_equipo']))),
            'estado' => Inscripcion::ESTADO_ACTIVA,
            'reglamento_id' => fn (array $attributes) => Reglamento::query()
                ->where('torneo_id', $attributes['torneo_id'])
                ->where('vigente', true)
                ->value('id')
                ?? Reglamento::factory()->create(['torneo_id' => $attributes['torneo_id']])->id,
            'reglamento_aceptado_en' => now(),
            'clave_envio' => (string) Str::uuid(),
            'baja_en' => null,
        ];
    }

    /**
     * Torneo individual: sin nombre de equipo.
     */
    public function individual(): static
    {
        return $this->state(fn (array $attributes) => [
            'nombre_equipo' => null,
            'nombre_clave' => null,
        ]);
    }

    /**
     * Inscripción dada de baja (libera el cupo y el nombre).
     */
    public function baja(): static
    {
        return $this->state(fn (array $attributes) => [
            'estado' => Inscripcion::ESTADO_BAJA,
            'baja_en' => now(),
        ]);
    }

    /**
     * Descalificada por un administrador. $liberaCupo: true deja libre el lugar; false lo mantiene ocupado.
     */
    public function descalificada(bool $liberaCupo = true, string $motivo = 'Descalificada en las pruebas (ficticio).'): static
    {
        return $this->state(fn (array $attributes) => [
            'estado' => Inscripcion::ESTADO_DESCALIFICADA,
            'descalificada_en' => now(),
            'descalificada_motivo' => $motivo,
            'descalificada_libera_cupo' => $liberaCupo,
        ]);
    }

    /**
     * Crea además la fila de integrante del capitán. Solo para inscripciones activas
     * (las dadas de baja no tienen integrantes).
     */
    public function conCapitan(): static
    {
        return $this->afterCreating(function (Inscripcion $inscripcion) {
            Integrante::factory()->create([
                'inscripcion_id' => $inscripcion->id,
                'cuenta_id' => $inscripcion->capitan_id,
                'rol' => Integrante::ROL_CAPITAN,
            ]);
        });
    }
}
