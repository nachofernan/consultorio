<?php

namespace App\Models;

use App\Models\Concerns\BelongsToProfesional;
use App\Services\CuentaCorriente;
use Database\Factories\PacienteFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

/**
 * Persona atendida por el profesional (README §7). Es el ancla del circuito de
 * cobros: de cada paciente cuelgan sus sesiones, pagos y (mas adelante) cargos, y
 * sobre el se calcula la cuenta corriente.
 *
 * El paciente tiene un financiador de {@see coberturaFinanciador()} (que cobertura
 * tiene, aunque no le pague). El {@see tipoCobertura()} se deriva de el, no se guarda:
 * asi no hay dos fuentes que se contradigan. (Hubo un segundo eje, el pagador habitual,
 * que partia la plata por sesion (D-023); se retiro cuando el split real paso a los
 * cobros (D-034): el pagador final es siempre el paciente hasta que un cobro derive una
 * tajada a una institucion.)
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
        'fecha_nacimiento',
        'dni',
        'telefono',
        'email',
        'cobertura_financiador_id',
        'estado',
        'frecuencia_atencion',
        'forma_pago',
        'duracion_sesion_min',
        'arancel',
        'copago',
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
            'duracion_sesion_min' => 'integer',
            'arancel' => 'integer',
            'copago' => 'integer',
            'fecha_nacimiento' => 'date',
            'fecha_alta' => 'date',
        ];
    }

    /**
     * El financiador que el paciente tiene como cobertura (lo que tiene, aunque no
     * le pague). Null = sin cobertura. Es el unico eje financiador de la ficha.
     *
     * @return BelongsTo<Financiador, $this>
     */
    public function coberturaFinanciador(): BelongsTo
    {
        return $this->belongsTo(Financiador::class, 'cobertura_financiador_id');
    }

    /**
     * Tipo de cobertura del paciente (particular | obra_social | prepaga | ipross),
     * derivado del tipo del financiador de cobertura. Sin cobertura = 'particular'.
     * No se guarda en una columna: la cobertura es la unica fuente de verdad, asi el
     * "tipo" nunca puede contradecirla.
     *
     * @return Attribute<string, never>
     */
    protected function tipoCobertura(): Attribute
    {
        return Attribute::make(
            get: fn (): string => $this->coberturaFinanciador?->tipo ?? 'particular',
        );
    }

    /**
     * El "valor vigente" del paciente (axioma 5): lo que se congelara en
     * valor_snapshot cuando una sesion pase a realizada, y lo que la
     * agenda proyecta en un turno programada. Es el punto UNICO desde el que el
     * congelamiento lee el valor (D-018); hoy es solo el arancel —se descarto el
     * fallback a la ultima sesion para no tener dos fuentes de verdad del mismo
     * numero—. Null = sin arancel cargado: el alta de sesion cae al ingreso manual.
     */
    public function valorVigente(): ?int
    {
        return $this->arancel;
    }

    /**
     * Las sesiones del paciente (atendidas o previstas). Solo las que generan saldo
     * suman a su deuda; ver {@see Sesion::generaSaldo()}.
     *
     * @return HasMany<Sesion, $this>
     */
    public function sesiones(): HasMany
    {
        return $this->hasMany(Sesion::class);
    }

    /**
     * Los cobros (bloques de imputacion, D-029) del paciente, a traves de sus sesiones:
     * un cobro cuelga de una sesion ({@see Cobro::sesion()}) y la sesion del paciente. Es la
     * FUENTE del saldo desde la Etapa 2 (axioma 2): {@see CuentaCorriente} suma
     * sobre esta relacion los cobros 'pendiente'.
     *
     * No alcanza los cobros con sesion_id null (adelanto / plata sin adjudicar): estan
     * DIFERIDOS (sin la cabeza del adelanto, D-029) y todavia no existen. Cuando se modelen,
     * el saldo tendra que sumarlos por otra via —esta relacion, por su naturaleza through,
     * nunca los va a ver—.
     *
     * @return HasManyThrough<Cobro, Sesion, $this>
     */
    public function cobros(): HasManyThrough
    {
        return $this->hasManyThrough(Cobro::class, Sesion::class);
    }

    /**
     * Los lotes de facturacion de obra social armados para este paciente (D-025). Simple
     * plumbing de Eloquent -no deriva plata-: el monto de cada lote sale de
     * {@see Presentacion::monto()}.
     *
     * @return HasMany<Presentacion, $this>
     */
    public function presentaciones(): HasMany
    {
        return $this->hasMany(Presentacion::class);
    }

    /**
     * Las facturas emitidas a este paciente como receptor (particular / copago / IPROSS),
     * D-028. No incluye las facturas de la parte institucional (esas tienen financiador_id).
     * Simple plumbing: el monto de cada factura es su campo guardado `monto` (D-028 revisado).
     *
     * @return HasMany<Factura, $this>
     */
    public function facturas(): HasMany
    {
        return $this->hasMany(Factura::class);
    }
}
