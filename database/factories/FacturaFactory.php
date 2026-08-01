<?php

namespace Database\Factories;

use App\Models\Factura;
use App\Models\Paciente;
use App\Models\Profesional;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Factura>
 */
class FacturaFactory extends Factory
{
    protected $model = Factura::class;

    /**
     * Por defecto una factura a PARTICULAR (receptor = paciente, financiador null): el caso
     * mas simple. Los tests que necesitan una factura institucional pasan financiador_id y
     * paciente_id null explicitos. Como el resto de las factories del dominio, cada FK cae
     * bajo un profesional nuevo salvo que el test comparta uno.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'profesional_id' => Profesional::factory(),
            'paciente_id' => Paciente::factory(),
            'financiador_id' => null,
            'numero' => 'B-0001-'.fake()->numerify('########'),
            'fecha_emision' => now(),
            // Monto libre (D-028 revisado): en produccion lo precarga la UI con la Σ de lo
            // facturado y lo pisa el usuario. La factory no conoce sus cobros, asi que pone un
            // valor plausible; los tests que verifican un monto puntual lo pasan explicito.
            'monto' => fake()->numberBetween(5000, 50000),
            'tipo' => null,
            'observaciones' => null,
        ];
    }
}
