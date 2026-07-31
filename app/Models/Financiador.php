<?php

namespace App\Models;

use App\Models\Concerns\BelongsToProfesional;
use Database\Factories\FinanciadorFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Institucion que paga o cubre a un paciente (README §7): obra social de
 * discapacidad, prepaga o IPROSS. Los pacientes particulares no tienen financiador.
 *
 * Un financiador es la {@see pacientesCubiertos() cobertura} de un paciente (lo que
 * tiene, aunque no le pague). Quien termina poniendo la plata de una sesion puntual lo
 * decide cada cobro (D-034), no un pagador fijo del paciente.
 *
 * Capa 0 (D-014): solo el catalogo y su tipo, para clasificar pacientes. La plata
 * institucional (Cargo, doble cargo de prepaga, circuito de obra social) es Capa 1/2
 * y todavia no toca este modelo.
 */
class Financiador extends Model
{
    // Aislamiento por tenant: global scope + autocompletado de profesional_id +
    // relacion profesional(). Ver el trait.
    use BelongsToProfesional;

    /** @use HasFactory<FinanciadorFactory> */
    use HasFactory;

    /**
     * Los tipos posibles de financiador (README §7). Fuente unica de verdad de la
     * regla: la usan la validacion del formulario y el seeder.
     *
     * @var list<string>
     */
    public const TIPOS = ['obra_social', 'prepaga', 'ipross', 'otro'];

    /**
     * Los esquemas de cobro posibles (D-025). Fuente unica de verdad: la usan la
     * validacion del formulario y CalculadorVencimiento.
     *
     * - 'dias_fijos': paga a `plazo_dias` de la fecha de presentacion.
     * - 'mes_vencido': paga a fin del mes siguiente al periodo, sin importar cuando
     *   se presento.
     *
     * @var list<string>
     */
    public const ESQUEMAS = ['dias_fijos', 'mes_vencido'];

    /**
     * @var string
     */
    protected $table = 'financiadores';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'profesional_id',
        'nombre',
        'tipo',
        'esquema_pago',
        'plazo_dias',
        'dia_limite_presentacion',
        'observaciones',
        'activo',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'activo' => 'boolean',
            'plazo_dias' => 'integer',
            'dia_limite_presentacion' => 'integer',
        ];
    }

    /**
     * Los pacientes que tienen a este financiador como su cobertura (lo que tienen,
     * aunque no les pague).
     *
     * @return HasMany<Paciente, $this>
     */
    public function pacientesCubiertos(): HasMany
    {
        return $this->hasMany(Paciente::class, 'cobertura_financiador_id');
    }
}
