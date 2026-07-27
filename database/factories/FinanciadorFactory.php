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
            'esquema_pago' => null,
            'plazo_dias' => null,
            'dia_limite_presentacion' => null,
            'observaciones' => null,
            'activo' => true,
        ];
    }

    /**
     * Obra social que paga a un plazo fijo de dias desde la presentacion.
     */
    public function diasFijos(int $plazoDias = 30, ?int $diaLimite = 10): static
    {
        return $this->state(fn () => [
            'esquema_pago' => 'dias_fijos',
            'plazo_dias' => $plazoDias,
            'dia_limite_presentacion' => $diaLimite,
        ]);
    }

    /**
     * Financiador que paga a mes vencido (fin del mes siguiente al periodo).
     */
    public function mesVencido(?int $diaLimite = null): static
    {
        return $this->state(fn () => [
            'esquema_pago' => 'mes_vencido',
            'plazo_dias' => null,
            'dia_limite_presentacion' => $diaLimite,
        ]);
    }
}
