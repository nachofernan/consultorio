<?php

namespace App\Models;

use App\Models\Concerns\BelongsToProfesional;
use Database\Factories\PacienteFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Persona atendida por el profesional (README §7). Es el ancla del circuito de
 * cobros: de cada paciente cuelgan sus valores de sesion, sesiones, cargos y pagos,
 * y sobre el se calcula la cuenta corriente.
 *
 * En el circuito chico solo se maneja tipo_cobertura = 'particular'. Los campos que
 * dependen de un financiador (financiador_id) todavia no existen: llegan cuando se
 * construya la tabla financiadores.
 */
class Paciente extends Model
{
    // Aislamiento por tenant: global scope + autocompletado de profesional_id +
    // relacion profesional(). Ver el trait.
    use BelongsToProfesional;

    /** @use HasFactory<PacienteFactory> */
    use HasFactory;

    /**
     * Laravel pluralizaria "Paciente" con reglas del ingles; fijamos la tabla del
     * glosario en castellano de forma explicita para no depender del inflector.
     *
     * @var string
     */
    protected $table = 'pacientes';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'profesional_id',
        'nombre',
        'apellido',
        'telefono',
        'email',
        'tipo_cobertura',
        'estado',
        'forma_pago',
        'solicita_factura',
        'observaciones',
        'fecha_alta',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'solicita_factura' => 'boolean',
            'fecha_alta' => 'date',
        ];
    }
}
