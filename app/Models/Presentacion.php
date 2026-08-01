<?php

namespace App\Models;

use App\Models\Concerns\BelongsToProfesional;
use Database\Factories\PresentacionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Presentacion: el lote de sesiones que el profesional le presenta a una obra social /
 * prestador de un paciente. Es una ETIQUETA de seguimiento sobre un grupo de {@see Cobro}
 * institucionales: los agrupa via `cobros.presentacion_id` y les sigue el circuito con un
 * estado simple.
 *
 * NO es una maquina contable. El {@see monto()} se DERIVA de los cobros que agrupa —no se
 * guarda—, y los {@see ESTADOS} son por ahora ETIQUETAS: cambiar el estado mueve la etiqueta,
 * no la plata (la invariante saldo == deudaPaciente + pendienteInstitucion queda intacta). Las
 * acciones detras de cada etiqueta —cobrar de verdad, cargar fechas, asociar la factura— se
 * cablean mas adelante.
 */
class Presentacion extends Model
{
    // Aislamiento por tenant: global scope + autocompletado de profesional_id +
    // relacion profesional(). Ver el trait.
    use BelongsToProfesional;

    /** @use HasFactory<PresentacionFactory> */
    use HasFactory;

    /**
     * El circuito de una presentacion: creada -> presentada -> cobrada, con 'rechazada' como
     * salida. Fuente unica de verdad: la usan la validacion del borde y las transiciones. Por
     * ahora son etiquetas (no mueven plata).
     *
     * @var list<string>
     */
    public const ESTADOS = ['creada', 'presentada', 'cobrada', 'rechazada'];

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
        'estado',
        'fecha_presentacion',
        'fecha_cobro_real',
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
            'fecha_presentacion' => 'date',
            'fecha_cobro_real' => 'date',
        ];
    }

    /**
     * El total de la presentacion: Σ del monto de los COBROS institucionales que agrupa. Es
     * solo para mostrar ("cuanto se va a cobrar de este lote"): derivado, no guardado. Pesos
     * enteros (D-007).
     */
    public function monto(): int
    {
        return (int) $this->cobros()->sum('monto');
    }

    /**
     * La obra social / prestador al que se le presenta el lote.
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
     * Los COBROS (bloques institucionales) que agrupa esta presentacion. El bloque existe
     * primero y la presentacion se le adjunta via `presentacion_id`. De aca deriva
     * {@see monto()}.
     *
     * @return HasMany<Cobro, $this>
     */
    public function cobros(): HasMany
    {
        return $this->hasMany(Cobro::class);
    }

    /**
     * La factura (comprobante al financiador) emitida por este lote, si ya se facturo. Link
     * directo (facturas.presentacion_id, opcion A): un lote tiene 0 o 1 factura —la guarda de
     * "no facturar dos veces" la pone {@see FacturarPresentacion}—. Sirve para saber si el lote
     * ya se facturo y no ofrecer el boton de nuevo.
     *
     * @return HasOne<Factura, $this>
     */
    public function factura(): HasOne
    {
        return $this->hasOne(Factura::class);
    }
}
