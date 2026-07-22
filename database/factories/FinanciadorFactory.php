<?php

namespace Database\Factories;

use App\Models\Financiador;
use App\Models\Profesional;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Financiador>
 */
class FinanciadorFactory extends Factory
{
    protected $model = Financiador::class;

    /**
     * Estado por defecto. Como PacienteFactory, crea el financiador bajo un
     * profesional nuevo; en los tests se pasa el profesional_id explicito para
     * armar escenarios de aislamiento entre tenants.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'profesional_id' => Profesional::factory(),
            'nombre' => fake()->company(),
            'tipo' => fake()->randomElement(Financiador::TIPOS),
            'observaciones' => null,
            'activo' => true,
        ];
    }
}
