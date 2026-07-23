<?php

namespace Database\Factories;

use App\Models\Paciente;
use App\Models\Profesional;
use App\Models\Sesion;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Sesion>
 */
class SesionFactory extends Factory
{
    protected $model = Sesion::class;

    /**
     * Por defecto crea una sesion 'realizada' con su valor ya congelado, que es el caso
     * que genera plata y el que mas se testea. Estados que no cobran o el sin-congelar
     * se arman con los helpers de abajo.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'profesional_id' => Profesional::factory(),
            'paciente_id' => Paciente::factory(),
            'fecha_hora' => fake()->dateTimeBetween('-1 month', 'now'),
            'duracion_minutos' => 50,
            'estado' => 'realizada',
            'valor_snapshot' => fake()->numberBetween(10, 50) * 1000,
            'observaciones' => null,
        ];
    }

    /**
     * Sesion todavia sin realizar: sin valor congelado, no genera saldo.
     */
    public function programada(): static
    {
        return $this->state(fn () => [
            'estado' => 'programada',
            'valor_snapshot' => null,
        ]);
    }

    /**
     * Fija un estado y el valor congelado explicitos para armar escenarios de saldo.
     */
    public function conEstado(string $estado, ?int $valorSnapshot = null): static
    {
        return $this->state(fn () => [
            'estado' => $estado,
            'valor_snapshot' => $valorSnapshot,
        ]);
    }
}
