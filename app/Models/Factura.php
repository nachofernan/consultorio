<?php

namespace App\Models;

use App\Models\Concerns\BelongsToProfesional;
use Database\Factories\FacturaFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Factura: el comprobante fiscal emitido, como SATELITE de seguimiento (D-028). Unica
 * entidad para todos los receptores —el paciente (particular / copago de prepaga / IPROSS)
 * o el financiador (parte institucional de obra social o prepaga)—, para que el profesional
 * tenga un solo registro de las facturas que hizo. Simetrica con el registro de cobros.
 *
 * NO es una maquina de plata: no toca {@see \App\Services\CuentaCorriente::saldo()} ni el
 * congelamiento, no pega a AFIP (el numero se carga a mano). Agrupa {@see sesiones()} que YA
 * tienen su valor congelado (D-023) y deriva su {@see monto()} de la parte del receptor de
 * esas sesiones —no lo guarda—, igual que la presentacion deriva el suyo (D-025). La
 * invariante saldo == deudaPaciente + pendienteInstitucion queda intacta: linkear una sesion
 * a una factura no cambia su valor_snapshot.
 *
 * Se crea por dos vias: {@see \App\Actions\Facturas\EmitirFactura} para el particular desde
 * la ficha, y {@see \App\Actions\Presentaciones\GestionarPresentacion::facturar()} para el
 * lote de obra social (que ademas le cuelga su circuito temporal).
 */
class Factura extends Model
{
    // Aislamiento por tenant: global scope + autocompletado de profesional_id +
    // relacion profesional(). Ver el trait.
    use BelongsToProfesional;

    /** @use HasFactory<FacturaFactory> */
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'profesional_id',
        'paciente_id',
        'financiador_id',
        'numero',
        'fecha_emision',
        'tipo',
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
            'fecha_emision' => 'date',
        ];
    }

    /**
     * El monto facturado: Σ de la PARTE DEL RECEPTOR de sus sesiones que generan saldo.
     * Si el receptor es el financiador, la parte institucional
     * ({@see Sesion::parteInstitucion()}); si es el paciente, su parte
     * ({@see Sesion::partePaciente()}). Derivado, no guardado (axioma 2): la plata ya esta
     * congelada en la sesion (D-023), la factura solo la agrupa. Pesos enteros (D-007).
     *
     * Filtra por generanSaldo con el mismo criterio que la cuenta corriente para que el
     * monto facturado no pueda divergir de lo que se le debe (una sesion sin saldo no suma).
     * El SQL replica exacto partePaciente / parteInstitucion sobre los snapshots.
     *
     * Cubierto por: FacturaTest ('el monto de una factura a particular suma la parte del
     * paciente', 'el monto de una factura a financiador suma la parte institucional', 'una
     * sesion sin saldo no suma al monto de la factura').
     */
    public function monto(): int
    {
        $sesiones = $this->sesiones()->generanSaldo();

        if ($this->financiador_id !== null) {
            return (int) $sesiones
                ->selectRaw('COALESCE(SUM(valor_snapshot - COALESCE(copago_snapshot, valor_snapshot)), 0) as total')
                ->value('total');
        }

        return (int) $sesiones
            ->selectRaw('COALESCE(SUM(COALESCE(copago_snapshot, valor_snapshot)), 0) as total')
            ->value('total');
    }

    /**
     * A quien se le emitio la factura, en texto, para la UI: el nombre del paciente
     * (particular) o del financiador (institucion). No decide plata; solo etiqueta.
     */
    public function receptorNombre(): string
    {
        if ($this->financiador_id !== null) {
            return $this->financiador?->nombre ?? '—';
        }

        if ($this->paciente === null) {
            return '—';
        }

        return "{$this->paciente->apellido}, {$this->paciente->nombre}";
    }

    /**
     * El paciente receptor (particular / copago / IPROSS). Null si la factura es a una
     * institucion.
     *
     * @return BelongsTo<Paciente, $this>
     */
    public function paciente(): BelongsTo
    {
        return $this->belongsTo(Paciente::class);
    }

    /**
     * El financiador receptor (parte institucional). Null si la factura es al paciente.
     *
     * @return BelongsTo<Financiador, $this>
     */
    public function financiador(): BelongsTo
    {
        return $this->belongsTo(Financiador::class);
    }

    /**
     * Las sesiones que agrupa este comprobante (eje fiscal, sesiones.factura_id). Para una
     * factura de obra social son las mismas que agrupa su presentacion (eje logistico); son
     * ejes distintos sobre las mismas sesiones, no redundantes.
     *
     * @return HasMany<Sesion, $this>
     */
    public function sesiones(): HasMany
    {
        return $this->hasMany(Sesion::class);
    }
}
