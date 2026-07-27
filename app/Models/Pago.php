<?php

namespace App\Models;

use App\Models\Concerns\BelongsToProfesional;
use App\Services\CuentaCorriente;
use Database\Factories\PagoFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Dinero efectivamente recibido de un paciente (README §7): el "haber" de la cuenta
 * corriente. Resta de la deuda del paciente sin importar si esta imputado a una sesion
 * o no.
 *
 * sesion_id es nullable a proposito: un pago sin sesion es un anticipo / saldo a favor
 * (el paciente pago antes de que la sesion estuviera cargada). No hay tabla de
 * aplicacion de pagos: un pago que cubre varias sesiones son varios registros de Pago,
 * y un pago parcial de una sesion son dos registros con la misma sesion_id (D-014).
 */
class Pago extends Model
{
    // Aislamiento por tenant: global scope + autocompletado de profesional_id +
    // relacion profesional(). Ver el trait.
    use BelongsToProfesional;

    /** @use HasFactory<PagoFactory> */
    use HasFactory;

    /**
     * De donde vino la plata (D-023): la paga el propio paciente o una institucion
     * (obra social / prepaga). Sirve para partir lo cobrado entre pacientes e
     * instituciones ({@see CuentaCorriente::pendienteInstitucion()}).
     * Fuente unica: la usan la validacion del borde y el default de la factory.
     *
     * @var list<string>
     */
    public const ORIGENES = ['paciente', 'financiador'];

    /**
     * @var string
     */
    protected $table = 'pagos';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'profesional_id',
        'paciente_id',
        'sesion_id',
        'presentacion_id',
        'origen',
        'monto',
        'fecha',
        'medio_pago',
        'observaciones',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'monto' => 'integer',
            'fecha' => 'date',
        ];
    }

    /**
     * El paciente que realizo el pago.
     *
     * @return BelongsTo<Paciente, $this>
     */
    public function paciente(): BelongsTo
    {
        return $this->belongsTo(Paciente::class);
    }

    /**
     * La sesion que este pago cancela. Puede ser null (anticipo / saldo a favor).
     *
     * @return BelongsTo<Sesion, $this>
     */
    public function sesion(): BelongsTo
    {
        return $this->belongsTo(Sesion::class);
    }

    /**
     * La presentacion (lote de obra social) que este pago salda, si es un cobro
     * institucional linkeado (D-025, paso 2c). Null para los pagos del circuito chico o
     * un cobro de financiador sin lote. Es trazabilidad: no entra en el calculo del saldo.
     *
     * @return BelongsTo<Presentacion, $this>
     */
    public function presentacion(): BelongsTo
    {
        return $this->belongsTo(Presentacion::class);
    }
}
