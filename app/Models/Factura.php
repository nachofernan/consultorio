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
 * NO es una maquina de plata: no toca {@see CuentaCorriente::saldo()} ni el congelamiento, no
 * pega a AFIP (el numero se carga a mano). Se le pega a los {@see cobros()} que factura (para
 * saber que sesiones cubre y no facturarlas dos veces) o cuelga de una {@see presentacion()}
 * (el lote de OS, link directo). La invariante saldo == deudaPaciente + pendienteInstitucion
 * queda intacta: adjuntar un comprobante a un bloque no cambia su monto ni su estado.
 *
 * Su `monto` es un campo LIBRE que escribe el usuario (D-028 revisado): la UI lo precarga con
 * la Σ de lo que factura —los cobros del paciente, o el total de la presentacion— pero es
 * pisable. Un comprobante puede decir un monto que no coincide con sus sesiones (la OS cubre
 * hasta un tope y el resto lo paga el paciente aparte): es satelite, puede "mentir" sin romper
 * el saldo, que no lo mira. Guardado, no derivado: la verdad fiscal la fija el usuario.
 *
 * Se crea por dos vias: {@see EmitirFactura} para el particular (por sesiones sueltas) y
 * {@see FacturarPresentacion} para el lote de obra social, ambas desde la ficha.
 *
 * Tiene un circuito de seguimiento (`estado`, {@see ESTADOS}): creada -> presentada -> cobrada,
 * sin 'rechazada' (para eso esta {@see \App\Actions\Facturas\EditarFactura::borrar()}). Es una
 * ETIQUETA (axioma 2, igual que {@see Presentacion}): recien
 * {@see \App\Actions\Facturas\GestionarFactura::saldar()} —opcional— cobra de verdad los bloques
 * pendientes. Ese circuito es SOLO para facturas particulares: en las institucionales el estado
 * se sincroniza solo, copiando el de su {@see presentacion()} ({@see \App\Actions\Presentaciones\EditarPresentacion}),
 * asi que no se editan dos veces la misma plata.
 */
class Factura extends Model
{
    // Aislamiento por tenant: global scope + autocompletado de profesional_id +
    // relacion profesional(). Ver el trait.
    use BelongsToProfesional;

    /** @use HasFactory<FacturaFactory> */
    use HasFactory;

    /**
     * El circuito de una factura PARTICULAR: creada -> presentada -> cobrada. Fuente unica de
     * verdad: la usan la validacion del borde y el select de edicion. En las institucionales el
     * valor es el mismo enum pero se sincroniza solo desde la presentacion, no se elige aca.
     *
     * @var list<string>
     */
    public const ESTADOS = ['creada', 'presentada', 'cobrada'];

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'profesional_id',
        'paciente_id',
        'financiador_id',
        'presentacion_id',
        'numero',
        'fecha_emision',
        'monto',
        'tipo',
        'observaciones',
        'estado',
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
            'monto' => 'integer',
        ];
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
     * La presentacion (lote de OS) que este comprobante factura, si nace de una (link directo,
     * opcion A). Null en las facturas al paciente por sesiones sueltas. De aca la UI precarga el
     * `monto` con {@see Presentacion::monto()} al facturar el lote, pero el usuario lo pisa.
     *
     * @return BelongsTo<Presentacion, $this>
     */
    public function presentacion(): BelongsTo
    {
        return $this->belongsTo(Presentacion::class);
    }

    /**
     * Los COBROS del paciente que este comprobante factura, para TRAZABILIDAD: que sesiones
     * cubre y no volver a facturarlas (D-029 invierte D-028: el bloque existe primero, la
     * factura se le adjunta via cobros.factura_id). Ya NO es la fuente del monto —ese lo escribe
     * el usuario (`monto`, campo libre)—: la Σ de estos cobros es solo el valor con que la UI lo
     * precarga. La factura de OS no usa esta via: cuelga de {@see presentacion()}.
     *
     * @return HasMany<Cobro, $this>
     */
    public function cobros(): HasMany
    {
        return $this->hasMany(Cobro::class);
    }
}
