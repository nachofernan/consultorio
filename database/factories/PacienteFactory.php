<?php

namespace Database\Factories;

use App\Models\Paciente;
use App\Models\Profesional;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Paciente>
 */
class PacienteFactory extends Factory
{
    protected $model = Paciente::class;

    /**
     * Define the model's default state. Por defecto crea el paciente bajo un
     * profesional nuevo; en los tests se pasa el profesional_id explicito para
     * armar escenarios de aislamiento entre tenants.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'profesional_id' => Profesional::factory(),
            'nombre' => fake()->firstName(),
            'apellido' => fake()->lastName(),
            'telefono' => fake()->optional()->phoneNumber(),
            'email' => fake()->optional()->safeEmail(),
            // Sin financiador por defecto => particular (tipo_cobertura derivado).
            'cobertura_financiador_id' => null,
            'pagador_financiador_id' => null,
            'estado' => 'activo',
            'forma_pago' => fake()->randomElement(['transferencia', 'efectivo']),
            'duracion_sesion_min' => 50,
            // Arancel redondo en pesos enteros (D-007): multiplos de 1000 para que
            // tests y seeder tengan pacientes con un "valor vigente" plausible.
            'arancel' => fake()->numberBetween(10, 40) * 1000,
            'solicita_factura' => false,
            'observaciones' => null,
            'fecha_alta' => fake()->dateTimeBetween('-2 years')->format('Y-m-d'),
        ];
    }
}
