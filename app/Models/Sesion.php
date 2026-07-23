<?php

namespace App\Models;

use App\Actions\Sesiones\AgendarSesionesEnSerie;
use App\Models\Concerns\BelongsToProfesional;
use App\Services\CuentaCorriente;
use Carbon\CarbonInterface;
use Database\Factories\SesionFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Un turno atendido o previsto (README §7). Es el hecho que genera plata: al pasar a
 * 'realizada'/'recuperada' congela el valor vigente del paciente en valor_snapshot
 * (axioma 5) y a partir de ahi suma a la deuda del paciente.
 *
 * La cuenta corriente del paciente se deriva de estas sesiones y de sus pagos, sin una
 * tabla Cargo separada: en el circuito chico el unico deudor posible es el propio
 * paciente (no hay financiadores todavia). Ver D-014.
 */
class Sesion extends Model
{
    // Aislamiento por tenant: global scope + autocompletado de profesional_id +
    // relacion profesional(). Ver el trait.
    use BelongsToProfesional;

    /** @use HasFactory<SesionFactory> */
    use HasFactory;

    /**
     * Los estados en los que una sesion genera saldo/deuda (axioma 6). Fuente unica de
     * verdad de la regla: la usan {@see generaSaldo()} y {@see scopeGeneranSaldo()}.
     * 'programada', 'cancelada', 'reprogramada' y 'ausente' NO generan nada (la
     * cancelacion con anticipacion no se cobra; el no-show es politica configurable,
     * hoy no cobra).
     *
     * @var list<string>
     */
    public const ESTADOS_CON_SALDO = ['realizada', 'recuperada'];

    /**
     * Laravel pluralizaria "Sesion" con reglas del ingles; fijamos la tabla del
     * glosario en castellano de forma explicita para no depender del inflector.
     *
     * @var string
     */
    protected $table = 'sesiones';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'profesional_id',
        'paciente_id',
        'fecha_hora',
        'duracion_minutos',
        'estado',
        'valor_snapshot',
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
            'fecha_hora' => 'datetime',
            'duracion_minutos' => 'integer',
            'valor_snapshot' => 'integer',
        ];
    }

    /**
     * Fin estimado del turno: inicio + duracion. Derivado, no se guarda (D-017): el
     * horario que ocupa un turno se calcula, no se persiste una hora de fin que habria
     * que mantener en sync. Lo usan el calendario (para dibujar el bloque) y el chequeo
     * de solapamiento del alta.
     */
    public function finEstimado(): CarbonInterface
    {
        return $this->fecha_hora->copy()->addMinutes($this->duracion_minutos);
    }

    /**
     * Congela en valor_snapshot el valor que esta sesion va a sumar a la deuda del
     * paciente (axioma 5): usa $explicito si viene (el usuario tipeo un monto a mano y
     * overridea el arancel), o el {@see Paciente::valorVigente()} del paciente si no.
     *
     * Punto UNICO de congelamiento (D-018): lo llaman el alta con un estado que genera
     * saldo ({@see AgendarSesionesEnSerie::ejecutar()}) y —cuando
     * exista— la transicion de una sesion ya creada a realizada/recuperada (Bloque C).
     * No decide SI se congela (eso lo define el estado via ESTADOS_CON_SALDO); solo con
     * QUE numero. No persiste: el que llama guarda cuando corresponde. Si el paciente no
     * tiene arancel y no viene $explicito, deja null a proposito (el alta cae al ingreso
     * manual, validado en el borde).
     *
     * Cubierto por: 'congelarValor usa el valor explicito cuando viene' y 'congelarValor
     * cae al valorVigente del paciente cuando no viene valor' (tests/Feature/Models/SesionTest.php).
     */
    public function congelarValor(?int $explicito = null): static
    {
        $this->valor_snapshot = $explicito ?? $this->paciente->valorVigente();

        return $this;
    }

    /**
     * Indica si esta sesion suma a la deuda del paciente segun su estado (axioma 6).
     * Regla centralizada: no se decide "a ojo" en ninguna vista ni componente. El
     * calculo de saldo ({@see CuentaCorriente::saldo()}) se apoya en esta
     * regla via el scope hermano.
     *
     * Cubierto por: 'una sesion realizada genera saldo', 'una sesion recuperada genera
     * saldo', 'una sesion programada/cancelada/reprogramada/ausente no genera saldo'
     * (tests/Feature/Models/SesionTest.php).
     */
    public function generaSaldo(): bool
    {
        return in_array($this->estado, self::ESTADOS_CON_SALDO, true);
    }

    /**
     * Acota una consulta a las sesiones que generan saldo (axioma 6). Es la version
     * "en la base" de {@see generaSaldo()}: la usa el calculo de saldo del paciente
     * para no traer a PHP sesiones que no deben.
     *
     * Cubierto por: los tests de saldo en tests/Feature/Services/CuentaCorrienteTest.php.
     *
     * @param  Builder<Sesion>  $query
     * @return Builder<Sesion>
     */
    public function scopeGeneranSaldo(Builder $query): Builder
    {
        return $query->whereIn('estado', self::ESTADOS_CON_SALDO);
    }

    /**
     * El paciente al que pertenece la sesion.
     *
     * @return BelongsTo<Paciente, $this>
     */
    public function paciente(): BelongsTo
    {
        return $this->belongsTo(Paciente::class);
    }

    /**
     * Los pagos imputados a esta sesion. Puede haber varios: un pago parcial y su
     * complemento son dos registros con la misma sesion_id (D-014).
     *
     * @return HasMany<Pago, $this>
     */
    public function pagos(): HasMany
    {
        return $this->hasMany(Pago::class);
    }
}
