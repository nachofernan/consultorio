<?php

namespace App\Models;

use App\Models\Concerns\BelongsToProfesional;
use App\Services\CuentaCorriente;
use Database\Factories\PresentacionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Presentacion / lote de facturacion de obra social (README §7, D-025). Agrupa las
 * sesiones de un (financiador, paciente, periodo) para seguirle el circuito temporal al
 * cobro de la obra social: que se facturo, cuando se presento, cuando deberia ingresar
 * el pago y cuando ingreso.
 *
 * NO es una maquina contable: agrupa sesiones que YA tienen su parte institucional
 * congelada (D-023) y les cuelga fechas y estado de gestion. El {@see monto()} del lote
 * se DERIVA de esas sesiones, no se guarda; la entidad no toca {@see
 * \App\Services\CuentaCorriente::saldo()} ni el congelamiento (guardrail de diseno de
 * D-025: la invariante saldo == deudaPaciente + pendienteInstitucion queda intacta).
 *
 * Capa 2 / paso 2b: entidad + link + armado. El circuito de fechas y el cobro
 * (pago origen=financiador con presentacion_id) son 2c.
 */
class Presentacion extends Model
{
    // Aislamiento por tenant: global scope + autocompletado de profesional_id +
    // relacion profesional(). Ver el trait.
    use BelongsToProfesional;

    /** @use HasFactory<PresentacionFactory> */
    use HasFactory;

    /**
     * Los estados del circuito de gestion del lote (D-025). Fuente unica de verdad:
     * la usan la validacion del borde y las transiciones (2c). El flujo normal es
     * pendiente_facturacion -> facturado -> presentado -> cobrado; 'rechazado' es la
     * salida cuando la obra social devuelve la presentacion.
     *
     * @var list<string>
     */
    public const ESTADOS_GESTION = ['pendiente_facturacion', 'facturado', 'presentado', 'cobrado', 'rechazado'];

    /**
     * Laravel pluralizaria "Presentacion" con reglas del ingles ("Presentacions");
     * fijamos la tabla del glosario en castellano de forma explicita.
     *
     * @var string
     */
    protected $table = 'presentaciones';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'profesional_id',
        'financiador_id',
        'paciente_id',
        'periodo',
        'nro_factura',
        'fecha_facturacion',
        'fecha_presentacion',
        'fecha_cobro_real',
        'estado_gestion',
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
            'periodo' => 'date',
            'fecha_facturacion' => 'date',
            'fecha_presentacion' => 'date',
            'fecha_cobro_real' => 'date',
        ];
    }

    /**
     * El monto que la institucion debe por este lote: Σ de la parte institucional de sus
     * sesiones que generan saldo ({@see Sesion::parteInstitucion()}, D-023). Derivado, no
     * guardado: la plata ya esta congelada en la sesion, la presentacion solo la agrupa.
     *
     * Filtra por generanSaldo con el MISMO criterio que
     * {@see CuentaCorriente::pendienteInstitucion()} para que el monto del
     * lote no pueda divergir de lo que la cuenta corriente considera pendiente (axioma 2):
     * una sesion agrupada que no genera saldo (una programada con override, D-019) no suma
     * al pendiente, y tampoco tiene que sumar al monto del lote. Pesos enteros (D-007).
     *
     * Cubierto por: PresentacionTest ('el monto deriva de la parte institucional de las
     * sesiones que generan saldo', 'una obra social factura el valor entero de sus sesiones').
     */
    public function monto(): int
    {
        return (int) $this->sesiones()->generanSaldo()
            ->selectRaw('COALESCE(SUM(valor_snapshot - COALESCE(copago_snapshot, valor_snapshot)), 0) as total')
            ->value('total');
    }

    /**
     * La institucion a la que se le factura el lote (la obra social).
     *
     * @return BelongsTo<Financiador, $this>
     */
    public function financiador(): BelongsTo
    {
        return $this->belongsTo(Financiador::class);
    }

    /**
     * El paciente cuyas sesiones agrupa el lote.
     *
     * @return BelongsTo<Paciente, $this>
     */
    public function paciente(): BelongsTo
    {
        return $this->belongsTo(Paciente::class);
    }

    /**
     * Las sesiones incluidas en este lote de facturacion.
     *
     * @return HasMany<Sesion, $this>
     */
    public function sesiones(): HasMany
    {
        return $this->hasMany(Sesion::class);
    }
}
