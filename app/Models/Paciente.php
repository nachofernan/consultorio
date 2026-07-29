<?php

namespace App\Models;

use App\Models\Concerns\BelongsToProfesional;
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
 * El paciente se relaciona con sus financiadores en dos ejes independientes que
 * pueden no coincidir (sprint de financiadores, Capa 0): la {@see coberturaFinanciador()}
 * (que cobertura tiene, aunque no le pague) y el {@see pagadorFinanciador()} (quien
 * le paga habitualmente; null = particular). El {@see tipoCobertura()} se deriva del
 * financiador de cobertura, no se guarda: asi no hay dos fuentes que se contradigan.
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
        'cobertura_financiador_id',
        'pagador_financiador_id',
        'estado',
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
            'fecha_alta' => 'date',
        ];
    }

    /**
     * El financiador que el paciente tiene como cobertura (lo que tiene, aunque no
     * le pague). Null = sin cobertura. Eje independiente del pagador.
     *
     * @return BelongsTo<Financiador, $this>
     */
    public function coberturaFinanciador(): BelongsTo
    {
        return $this->belongsTo(Financiador::class, 'cobertura_financiador_id');
    }

    /**
     * El financiador que le paga habitualmente al paciente. Null = particular (paga
     * el propio paciente). Es el pagador por defecto; la verdad de quien paga una
     * sesion puntual sera del cargo (Capa 1).
     *
     * @return BelongsTo<Financiador, $this>
     */
    public function pagadorFinanciador(): BelongsTo
    {
        return $this->belongsTo(Financiador::class, 'pagador_financiador_id');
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
     * De un valor de sesión, cuánto le toca pagar AL PACIENTE (D-023). Es la regla que
     * parte la plata entre el paciente y su institución, y sigue al **pagador** —quién le
     * paga habitualmente (D-016)—, no a la cobertura: un paciente con obra social pero que
     * paga particular debe todo él. Se congela por sesión al realizarla ({@see
     * Sesion::congelarValor()}); la parte de la institución se deriva: `valor − esto`.
     *
     * - Sin pagador (particular) → paga todo el paciente. Camino rápido: no toca la relación.
     * - Pagador prepaga → el copago (acotado a no superar el valor); el resto lo paga la prepaga.
     * - Pagador IPROSS → paga la familia (README §3), o sea todo el paciente (con vencimiento).
     * - Pagador obra social / otro → 0: paga la institución.
     *
     * Cubierto por: tests de PacienteTest ('montoACargoDelPaciente parte el valor según el
     * pagador').
     */
    public function montoACargoDelPaciente(int $valorSesion): int
    {
        if ($this->pagador_financiador_id === null) {
            return $valorSesion;
        }

        return match ($this->pagadorFinanciador->tipo) {
            'prepaga' => min($this->copago ?? $valorSesion, $valorSesion),
            'ipross' => $valorSesion,
            default => 0,
        };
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
     * Los pagos recibidos del paciente, con o sin sesion imputada.
     *
     * ETAPA 2 (D-029): la cuenta corriente ya NO se deriva de aca —el saldo sale de los
     * {@see cobros()}—. Los pagos quedan como historia hasta que la Etapa 3 los jubile del
     * todo; esta relacion sigue existiendo para la UI de pagos, huerfana por ahora.
     *
     * @return HasMany<Pago, $this>
     */
    public function pagos(): HasMany
    {
        return $this->hasMany(Pago::class);
    }

    /**
     * Los cobros (bloques de imputacion, D-029) del paciente, a traves de sus sesiones:
     * un cobro cuelga de una sesion ({@see Cobro::sesion()}) y la sesion del paciente. Es la
     * FUENTE del saldo desde la Etapa 2 (axioma 2): {@see \App\Services\CuentaCorriente} suma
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
     * Simple plumbing: el monto de cada factura sale de {@see Factura::monto()}.
     *
     * @return HasMany<Factura, $this>
     */
    public function facturas(): HasMany
    {
        return $this->hasMany(Factura::class);
    }
}
