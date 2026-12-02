<?php

namespace Database\Factories;

use App\Models\ConsultaAsistente;
use App\Models\Reglamento;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ConsultaAsistente>
 */
class ConsultaAsistenteFactory extends Factory
{
    /**
     * Estado predeterminado: consulta respondida con cita. La pregunta no existe en la base:
     * solo un HMAC de ejemplo y su largo.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'clave_idempotencia' => fake()->uuid(),
            'usuario_id' => User::factory(),
            'reglamento_id' => Reglamento::factory(),
            // El reglamento tiene que ser del torneo indicado: se toma del reglamento.
            'torneo_id' => fn (array $atributos) => Reglamento::query()->findOrFail($atributos['reglamento_id'])->torneo_id,
            'pregunta_hmac' => hash('sha256', fake()->unique()->uuid()),
            'pregunta_largo' => fake()->numberBetween(10, 120),
            'estado' => ConsultaAsistente::ESTADO_RESPUESTA_CON_CITA,
            'categoria_error' => null,
            'motivo_validacion' => null,
            'articulos_citados' => [1],
            'modo' => 'C',
            'respuesta_texto' => 'Cada equipo puede anotar hasta 8 personas en su lista.',
            'llamadas_enviadas' => 1,
            'http' => 200,
            'ms' => fake()->numberBetween(500, 5000),
            'forma_respuesta' => 'result',
            'finish_reason' => 'stop',
            'tokens_entrada' => 820,
            'tokens_salida' => 70,
            'tokens_total' => 890,
            'tokens_razonamiento' => null,
            'neuronas' => null,
            'creada_en' => now(),
            'terminada_en' => now(),
        ];
    }

    /**
     * Pasó de la reserva a un estado final distinto; sin texto del modelo ni citas.
     */
    private function sinContenido(): array
    {
        return [
            'categoria_error' => null,
            'motivo_validacion' => null,
            'articulos_citados' => null,
            'respuesta_texto' => null,
        ];
    }

    /**
     * Reserva sin terminar: sin resultado ni hora de fin.
     */
    public function reservada(): static
    {
        return $this->state(fn (array $attributes) => [
            'estado' => ConsultaAsistente::ESTADO_RESERVADA,
            'http' => null,
            'ms' => null,
            'forma_respuesta' => null,
            'finish_reason' => null,
            'tokens_entrada' => null,
            'tokens_salida' => null,
            'tokens_total' => null,
            'tokens_razonamiento' => null,
            'neuronas' => null,
            'terminada_en' => null,
        ] + $this->sinContenido());
    }

    /**
     * El modelo informó "no_se": sin texto del modelo ni citas.
     */
    public function noSe(): static
    {
        return $this->state(fn (array $attributes) => [
            'estado' => ConsultaAsistente::ESTADO_NO_SE,
        ] + $this->sinContenido());
    }

    /**
     * Respuesta bien formada pero no verificable (citas o cifras).
     */
    public function noVerificada(string $motivo = 'cifra_no_respaldada'): static
    {
        return $this->state(fn (array $attributes) => [
            'estado' => ConsultaAsistente::ESTADO_NO_VERIFICADA,
            'motivo_validacion' => $motivo,
        ] + $this->sinContenido());
    }

    /**
     * Intento fallido con una categoría de error (cuenta en la hora y en el sitio, no como respondida).
     */
    public function conError(string $categoria = 'timeout', ?int $http = null): static
    {
        return $this->state(fn (array $attributes) => [
            'estado' => ConsultaAsistente::ESTADO_ERROR,
            'categoria_error' => $categoria,
            'http' => $http,
            'forma_respuesta' => null,
            'finish_reason' => null,
            'tokens_entrada' => null,
            'tokens_salida' => null,
            'tokens_total' => null,
            'tokens_razonamiento' => null,
            'neuronas' => null,
        ] + $this->sinContenido());
    }

    /**
     * Consulta que hizo un reintento de conexión (2 llamadas al proveedor).
     */
    public function conReintento(): static
    {
        return $this->state(fn (array $attributes) => ['llamadas_enviadas' => 2]);
    }

    /**
     * Fija la hora de reserva (y la de fin, si ya terminó) para probar ventanas y reservas viejas.
     */
    public function creadaEn(\DateTimeInterface|string $hora): static
    {
        return $this->state(fn (array $attributes) => [
            'creada_en' => $hora,
            'terminada_en' => $attributes['estado'] === ConsultaAsistente::ESTADO_RESERVADA ? null : $hora,
        ]);
    }
}
