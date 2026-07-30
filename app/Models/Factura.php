<?php

namespace App\Models;

use App\Actions\Facturas\EmitirFactura;
use App\Models\Concerns\BelongsToProfesional;
use App\Services\CuentaCorriente;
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
 * NO es una maquina de plata: no toca {@see CuentaCorriente::saldo()} ni el
 * congelamiento, no pega a AFIP (el numero se carga a mano). Es una ETIQUETA que se le pega a
 * los {@see cobros()} (bloques de imputacion, D-029 invierte D-028: el bloque existe primero,
 * el comprobante se le adjunta) y deriva su {@see monto()} de la Σ de esos bloques ya
 * congelados —no lo guarda—. La invariante saldo == deudaPaciente + pendienteInstitucion queda
 * intacta: adjuntar un comprobante a un bloque no cambia su monto ni su estado.
 *
 * Hoy se crea por una sola via: {@see EmitirFactura} para el particular
 * desde la ficha. La factura del lote de obra social (su asociacion con una
 * {@see Presentacion}) se cablea mas adelante.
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
     * El monto facturado: Σ del monto de los COBROS (bloques) que este comprobante etiqueta
     * (D-029, Etapa 4). Cada bloque ya es plata de un solo receptor —el del propio comprobante—
     * y ya viene congelado (axioma 5), asi que sumar sus montos ES el monto de la factura, sin
     * volver a partir la sesion por receptor. Derivado, no guardado (axioma 2). Pesos enteros
     * (D-007).
     *
     * Suma TODOS sus bloques, cualquiera sea su estado: la factura es el registro de lo que se
     * emitio, y condonar un bloque despues no reescribe el comprobante ya emitido (el pasado no
     * se reescribe). EmitirFactura / facturar() ya no le pegan bloques condonados, asi que en la
     * practica lo linkeado es pendiente + cobrado.
     *
     * Cubierto por: FacturaTest ('el monto de una factura a particular suma sus bloques del
     * paciente', 'el monto de una factura a financiador suma sus bloques institucionales', 'un
     * bloque de otra factura no suma').
     */
    public function monto(): int
    {
        return (int) $this->cobros()->sum('monto');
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
     * Los COBROS (bloques de imputacion) que este comprobante etiqueta (D-029 invierte D-028:
     * el bloque existe primero, la factura se le adjunta via cobros.factura_id). Son bloques de
     * un solo receptor —el del comprobante—: los del paciente (financiador_id null) para una
     * factura a particular, los institucionales (financiador_id no-null) para una de obra
     * social. De aca sale {@see monto()}.
     *
     * @return HasMany<Cobro, $this>
     */
    public function cobros(): HasMany
    {
        return $this->hasMany(Cobro::class);
    }
}
