<?php

namespace Database\Factories;

use App\Models\Financiador;
use App\Models\Paciente;
use App\Models\Presentacion;
use App\Models\Profesional;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Presentacion>
 */
class PresentacionFactory extends Factory
{
    protected $model = Presentacion::class;

    /**
     * Estado por defecto: un lote recien armado (pendiente_facturacion, sin fechas ni
     * nro de factura todavia). Como el resto de las factories del dominio, cada FK cae
     * bajo un profesional nuevo por defecto; los tests pasan profesional/financiador/
     * paciente explicitos y compartidos para armar escenarios de tenant y atribucion.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'profesional_id' => Profesional::factory(),
            'financiador_id' => Financiador::factory(),
            'paciente_id' => Paciente::factory(),
            'periodo' => now()->startOfMonth(),
            'nro_factura' => null,
            'fecha_facturacion' => null,
            'fecha_presentacion' => null,
            'fecha_cobro_real' => null,
            'estado_gestion' => 'pendiente_facturacion',
            'observaciones' => null,
        ];
    }
}
