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
            'fecha_nacimiento' => fake()->optional()->dateTimeBetween('-70 years', '-8 years')?->format('Y-m-d'),
            'dni' => fake()->optional()->numerify('########'),
            'telefono' => fake()->optional()->phoneNumber(),
            'email' => fake()->optional()->safeEmail(),
            // Sin financiador por defecto => particular (tipo_cobertura derivado).
            'cobertura_financiador_id' => null,
            'estado' => 'activo',
            'frecuencia_atencion' => fake()->optional()->randomElement(['semanal', 'dos_semanales', 'quincenal', 'mensual']),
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
