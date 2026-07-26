<?php

namespace Database\Factories;

use App\Models\Paciente;
use App\Models\Pago;
use App\Models\Profesional;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Pago>
 */
class PagoFactory extends Factory
{
    protected $model = Pago::class;

    /**
     * Por defecto un pago sin sesion imputada (anticipo). Los tests que necesitan
     * imputarlo pasan sesion_id explicito.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'profesional_id' => Profesional::factory(),
            'paciente_id' => Paciente::factory(),
            'sesion_id' => null,
            'origen' => 'paciente',
            'monto' => fake()->numberBetween(10, 50) * 1000,
            'fecha' => fake()->dateTimeBetween('-1 month', 'now')->format('Y-m-d'),
            'medio_pago' => fake()->randomElement(['transferencia', 'efectivo']),
            'observaciones' => null,
        ];
    }

    /**
     * Un pago que vino de una institucion (obra social / prepaga), no del paciente (D-023).
     */
    public function deInstitucion(): static
    {
        return $this->state(fn () => ['origen' => 'financiador']);
    }
}
