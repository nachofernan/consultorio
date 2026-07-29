<?php

namespace Database\Factories;

use App\Models\Cobro;
use App\Models\Profesional;
use App\Models\Sesion;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Cobro>
 */
class CobroFactory extends Factory
{
    protected $model = Cobro::class;

    /**
     * Por defecto un cobro pendiente a cargo del paciente (financiador_id null), colgado de
     * una sesion. Los tests que necesitan un cobro institucional pasan financiador_id
     * explicito o usan el Action que arma el split real.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'profesional_id' => Profesional::factory(),
            'sesion_id' => Sesion::factory(),
            'financiador_id' => null,
            'monto' => fake()->numberBetween(10, 50) * 1000,
            'estado' => 'pendiente',
            'factura_id' => null,
            'presentacion_id' => null,
            'medio_pago' => null,
            'fecha_cobro' => null,
        ];
    }

    /**
     * Un cobro ya cobrado: con medio y fecha, como queda tras entrar la plata.
     */
    public function cobrado(): static
    {
        return $this->state(fn () => [
            'estado' => 'cobrado',
            'medio_pago' => fake()->randomElement(['transferencia', 'efectivo']),
            'fecha_cobro' => fake()->dateTimeBetween('-1 month', 'now')->format('Y-m-d'),
        ]);
    }
}
