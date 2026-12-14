<?php

namespace Database\Factories;

use App\Models\Publicacion;
use App\Models\Torneo;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Publicacion>
 */
class PublicacionFactory extends Factory
{
    /**
     * Noticia ficticia visible. Los estados evento() y aviso() cumplen las restricciones de la base.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tipo' => Publicacion::TIPO_NOTICIA,
            'titulo' => 'Noticia de prueba (ficticia)',
            'texto' => 'Texto ficticio creado solo para las pruebas automáticas.',
            'fecha_evento' => null,
            'torneo_id' => null,
            'oculta_en' => null,
            'version' => 1,
            'clave_envio' => (string) Str::uuid(),
            'creado_por' => null,
        ];
    }

    public function evento(string $fecha = '2027-03-15 18:00:00-03:00'): static
    {
        return $this->state(fn () => [
            'tipo' => Publicacion::TIPO_EVENTO,
            'titulo' => 'Evento de prueba (ficticio)',
            'fecha_evento' => $fecha,
        ]);
    }

    public function aviso(?Torneo $torneo = null): static
    {
        return $this->state(fn () => [
            'tipo' => Publicacion::TIPO_AVISO,
            'titulo' => 'Aviso de prueba (ficticio)',
            'torneo_id' => $torneo?->id ?? Torneo::factory(),
        ]);
    }

    public function oculta(): static
    {
        return $this->state(fn () => ['oculta_en' => now()]);
    }
}
