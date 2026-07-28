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
            'tipo' => null,
            'observaciones' => null,
        ];
    }
}
