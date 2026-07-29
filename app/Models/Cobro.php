<?php

namespace App\Models;

use App\Actions\Cobros\GenerarCobrosDeSesion;
use App\Models\Concerns\BelongsToProfesional;
use Database\Factories\CobroFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Cobro: un bloque de imputacion de la deuda de una sesion (D-029). El nombre tecnico del
 * primitivo es "imputacion"; la entidad se llama Cobro por legibilidad (decision del usuario).
 *
 * Una sesion realizada es una deuda por su valor, y esa deuda se divide en uno o varios
 * cobros. Cada cobro dice: cuanto ({@see $monto}), a quien se le imputa ({@see financiador()}
 * null = el paciente) y en que estado esta ({@see ESTADOS}). Ej. una prepaga con copago:
 * un cobro de 6.000 al paciente + un cobro de 14.000 a la institucion.
 *
 * La {@see factura()} y la {@see presentacion()} son ETIQUETAS que se le pegan al cobro
 * (D-029 invierte la dependencia de D-025/D-028: el bloque existe primero, el comprobante o
 * el lote se le adjunta), no contenedores.
 *
 * ETAPA 1: los cobros se crean al realizarse la sesion (via
 * {@see GenerarCobrosDeSesion}) pero NO alimentan todavia la cuenta
 * corriente —eso es Etapa 2, donde el saldo se derivara de los cobros en vez de
 * copago_snapshot—. Por eso este modelo no tiene todavia logica de plata: es estructura.
 */
class Cobro extends Model
{
    // Aislamiento por tenant: global scope + autocompletado de profesional_id +
    // relacion profesional(). Ver el trait.
    use BelongsToProfesional;

    /** @use HasFactory<CobroFactory> */
    use HasFactory;

    /**
     * Los estados posibles de un cobro (D-029). 'pendiente' = todavia no entro la plata;
     * 'cobrado' = se cobro (ahi se llenan medio_pago y fecha_cobro); 'condonado' = se
     * decidio no cobrarlo (baja de la deuda sin plata que entre). Fuente unica de verdad:
     * la usan la validacion del borde y el default de la factory.
     *
     * @var list<string>
     */
    public const ESTADOS = ['pendiente', 'cobrado', 'condonado'];

    /**
     * @var string
     */
    protected $table = 'cobros';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'profesional_id',
        'sesion_id',
        'financiador_id',
        'monto',
        'estado',
        'factura_id',
        'presentacion_id',
        'medio_pago',
        'fecha_cobro',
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
            'fecha_cobro' => 'date',
        ];
    }

    /**
     * La sesion cuya deuda divide este cobro. Null = plata sin adjudicar / adelanto
     * (caso previsto en el esquema, sin modelar en Etapa 1).
     *
     * @return BelongsTo<Sesion, $this>
     */
    public function sesion(): BelongsTo
    {
        return $this->belongsTo(Sesion::class);
    }

    /**
     * La institucion a la que se le imputa esta parte. Null = lo paga el propio paciente.
     *
     * @return BelongsTo<Financiador, $this>
     */
    public function financiador(): BelongsTo
    {
        return $this->belongsTo(Financiador::class);
    }

    /**
     * La factura (comprobante fiscal) adjuntada a este cobro, si se facturo. Etiqueta, no
     * contenedor (D-029). Null = todavia sin facturar.
     *
     * @return BelongsTo<Factura, $this>
     */
    public function factura(): BelongsTo
    {
        return $this->belongsTo(Factura::class);
    }

    /**
     * El lote de obra social (presentacion) que agrupa este cobro, si se agrupo. Etiqueta
     * opcional (D-029). Null = todavia sin presentar / no aplica.
     *
     * @return BelongsTo<Presentacion, $this>
     */
    public function presentacion(): BelongsTo
    {
        return $this->belongsTo(Presentacion::class);
    }
}
