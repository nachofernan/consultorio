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
use Illuminate\Support\Collection;

/**
 * Un turno atendido o previsto (README §7). Es el hecho que genera plata: al pasar a
 * 'realizada' congela el valor vigente del paciente en valor_snapshot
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
     * Los cuatro estados posibles de una sesion (D-020). Responden UNA sola pregunta:
     * ¿paso y cobra? 'programada' todavia no paso; 'realizada' paso y cobra; 'cancelada'
     * no paso y no cobra; 'ausente' es el no-show (hoy no cobra, politica configurable).
     *
     * Fuente unica: la consumen los selects de la ficha y la agenda y la validacion del
     * borde. Antes habia seis: 'recuperada' era financieramente identica a 'realizada' y
     * 'reprogramada' a 'cancelada'. Ese eje —el de por que esta el turno aca— es logistica
     * y se mudo a {@see repone()}.
     *
     * @var list<string>
     */
    public const ESTADOS = ['programada', 'realizada', 'cancelada', 'ausente'];

    /**
     * Los estados en los que una sesion genera saldo/deuda (axioma 6). Fuente unica de
     * verdad de la regla: la usan {@see generaSaldo()} y {@see scopeGeneranSaldo()}.
     * 'programada', 'cancelada' y 'ausente' NO generan nada (la cancelacion con
     * anticipacion no se cobra; el no-show hoy tampoco).
     *
     * Que una sesion reponga a otra ({@see repone()}) no cambia nada de esto: una
     * reposicion que se hizo es 'realizada' y cobra como cualquier otra (D-020).
     *
     * @var list<string>
     */
    public const ESTADOS_CON_SALDO = ['realizada'];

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
        'repone_sesion_id',
        'presentacion_id',
        'factura_id',
        'valor_snapshot',
        'copago_snapshot',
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
            'copago_snapshot' => 'integer',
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
     * exista— la transicion de una sesion ya creada a realizada (Bloque C).
     * No decide SI se congela (eso lo define el estado via ESTADOS_CON_SALDO); solo con
     * QUE numero. No persiste: el que llama guarda cuando corresponde. Si el paciente no
     * tiene arancel y no viene $explicito, deja null a proposito (el turno queda sin valor
     * propio y {@see valorPrevisto()} devuelve null, que la UI muestra como "falta arancel").
     *
     * Desde D-019 el alta tambien lo llama con un $explicito para un estado que NO genera
     * saldo: ahi el numero no es un congelamiento sino el override del previsto de ese
     * turno puntual. Se guarda en la misma columna a proposito —es el mismo dato, lo que
     * cambia es su dureza, y la dureza la da el estado— y no suma al saldo porque
     * {@see generaSaldo()} lo excluye.
     *
     * Congela ADEMAS la parte a cargo del paciente en copago_snapshot (D-023): el split entre
     * el paciente y su institución se fija con el mismo valor que se congela, para que un
     * cambio posterior de pagador/copago no reescriba el pasado (axioma 5). La parte sale de
     * {@see Paciente::montoACargoDelPaciente()} —particular paga todo, obra social nada,
     * prepaga el copago—; la de la institución se deriva ({@see parteInstitucion()}).
     *
     * Cubierto por: 'congelarValor usa el valor explicito cuando viene' y 'congelarValor
     * cae al valorVigente del paciente cuando no viene valor' (tests/Feature/Models/SesionTest.php).
     */
    public function congelarValor(?int $explicito = null): static
    {
        $this->valor_snapshot = $explicito ?? $this->paciente->valorVigente();
        $this->copago_snapshot = $this->valor_snapshot === null
            ? null
            : $this->paciente->montoACargoDelPaciente($this->valor_snapshot);

        return $this;
    }

    /**
     * La parte de esta sesión a cargo del PACIENTE (D-023), congelada en copago_snapshot al
     * realizarla. Fallback "paga todo" (`copago_snapshot ?? valor_snapshot`) para las filas
     * anteriores al split: preserva exacto el saldo que se mostraba antes de D-023. Null solo
     * si la sesión todavía no tiene valor. Presentación/plata: la consume el split de
     * {@see CuentaCorriente::deudaPaciente()} y la ficha.
     */
    public function partePaciente(): ?int
    {
        if ($this->valor_snapshot === null) {
            return null;
        }

        return $this->copago_snapshot ?? $this->valor_snapshot;
    }

    /**
     * La parte de esta sesión a cargo de la INSTITUCIÓN (D-023): el resto tras la parte del
     * paciente. `valor − copago` para prepaga, todo el valor para obra social, 0 para
     * particular. Con el fallback "paga todo" da 0, como antes del split. La consume
     * {@see CuentaCorriente::pendienteInstitucion()} y la ficha.
     */
    public function parteInstitucion(): int
    {
        if ($this->valor_snapshot === null) {
            return 0;
        }

        return $this->valor_snapshot - ($this->copago_snapshot ?? $this->valor_snapshot);
    }

    /**
     * El monto que se le muestra al profesional para esta sesion, genere saldo o no
     * (D-019): el valor propio de la sesion si lo tiene —congelado al realizarse, o
     * fijado a mano como override de un turno futuro—, y si no el arancel vigente del
     * paciente.
     *
     * Toda sesion tiene precio previsto aunque todavia no sea deuda. Que la columna este
     * en null NO significa "sin precio": significa "vale lo que vale este paciente". Por
     * eso el previsto se deriva en vez de copiarse en cada fila al agendar — asi un
     * aumento del arancel se refleja solo en los turnos ya agendados que nadie toco a
     * mano, sin corregirlos uno por uno.
     *
     * Es presentacion, no plata: lo consumen la agenda y la ficha. El saldo NO sale de
     * aca (sale de valor_snapshot filtrado por estado, {@see CuentaCorriente::saldo()}):
     * mostrar el previsto de un turno programado no lo convierte en deuda. Devuelve null
     * solo si el paciente no tiene arancel cargado; la UI muestra ahi el aviso de que
     * falta definirlo, en vez de un precio fantasma.
     *
     * Cubierto por: tests de SesionTest ('valorPrevisto usa el valor propio de la sesion
     * cuando lo tiene', 'valorPrevisto cae al arancel del paciente cuando la sesion no
     * tiene valor', 'valorPrevisto es null si no hay ni valor propio ni arancel').
     */
    public function valorPrevisto(): ?int
    {
        return $this->valor_snapshot ?? $this->paciente->valorVigente();
    }

    /**
     * De las $ocurrencias que se quieren ocupar, cuales pisan un turno ya existente del
     * profesional. Dos turnos se superponen si uno arranca antes de que el otro termine y
     * viceversa (inicio_a < fin_b && inicio_b < fin_a). No cuentan los turnos 'cancelada':
     * liberaron el horario ('ausente' si lo ocupo, el paciente no vino pero el turno paso).
     * Se traen los candidatos de la ventana
     * [primer inicio - 1 dia, ultimo fin] y se comparan en PHP con el fin derivado
     * ({@see finEstimado()}), sin SQL dependiente del motor.
     *
     * Punto UNICO de chequeo de solapamiento (D-018 Bloque C): lo consume el alta de la
     * agenda (App\Livewire\Agenda\Index::guardar) y —cuando exista— el mover-turno
     * (Bloque D), que pasa $exceptoSesionId para que la sesion que se mueve no choque
     * contra si misma al caer en un hueco que solo ocupaba ella.
     *
     * Cubierto por: tests de SesionTest ('detecta el solapamiento de dos turnos', 'no
     * marca solapamiento cuando los turnos no se pisan', 'un turno excluido de si mismo no
     * colisiona al moverse a su propio hueco', 'los turnos cancelada no ocupan horario').
     *
     * @param  Collection<int, CarbonInterface>  $ocurrencias
     * @return Collection<int, CarbonInterface> las ocurrencias que colisionan
     */
    public static function ocurrenciasSuperpuestas(Collection $ocurrencias, int $duracionMinutos, ?int $exceptoSesionId = null): Collection
    {
        $primerInicio = $ocurrencias->first();
        $ultimoFin = $ocurrencias->last()->copy()->addMinutes($duracionMinutos);

        $existentes = static::query()
            ->where('estado', '!=', 'cancelada')
            ->when($exceptoSesionId !== null, fn (Builder $q) => $q->whereKeyNot($exceptoSesionId))
            ->whereBetween('fecha_hora', [$primerInicio->copy()->subDay(), $ultimoFin])
            ->get();

        return $ocurrencias->filter(function (CarbonInterface $inicio) use ($duracionMinutos, $existentes) {
            $fin = $inicio->copy()->addMinutes($duracionMinutos);

            return $existentes->contains(
                fn (Sesion $s) => $s->fecha_hora->lt($fin) && $s->finEstimado()->gt($inicio)
            );
        })->values();
    }

    /**
     * Indica si esta sesion suma a la deuda del paciente segun su estado (axioma 6).
     * Regla centralizada: no se decide "a ojo" en ninguna vista ni componente. El
     * calculo de saldo ({@see CuentaCorriente::saldo()}) se apoya en esta
     * regla via el scope hermano.
     *
     * Cubierto por: 'una sesion realizada genera saldo', 'una sesion
     * programada/cancelada/ausente no genera saldo'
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
     * La sesion que esta repone, si repone alguna (D-020). Es el eje LOGISTICO: contesta
     * "¿por que esta este turno aca?", no "¿paso y cobra?" —eso lo contesta {@see estado}—.
     * Que una sesion sea reposicion de otra no cambia si genera saldo: una reposicion que
     * se hizo es 'realizada' y cobra igual que cualquier otra.
     *
     * Reemplaza al viejo estado 'recuperada', que mezclaba las dos preguntas en una sola
     * columna. Sin UI todavia: la estructura queda armada y marcarla es pantalla.
     *
     * @return BelongsTo<Sesion, $this>
     */
    public function repone(): BelongsTo
    {
        return $this->belongsTo(Sesion::class, 'repone_sesion_id');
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

    /**
     * Los cobros (bloques de imputacion) en que se divide la deuda de esta sesion (D-029).
     * Una sesion realizada arma sus cobros por defecto al realizarse
     * ({@see \App\Actions\Cobros\GenerarCobrosDeSesion}): uno al paciente, y —si hay parte
     * institucional— otro a la institucion. La suma de sus montos iguala la deuda de la
     * sesion. ETAPA 1: existen pero todavia no alimentan el saldo (Etapa 2).
     *
     * @return HasMany<Cobro, $this>
     */
    public function cobros(): HasMany
    {
        return $this->hasMany(Cobro::class);
    }

    /**
     * La presentacion (lote de facturacion de obra social) que agrupa esta sesion, si
     * esta incluida en alguno (D-025). Null = todavia no presentada (particular, o
     * realizada aun sin armar el lote). Que la sesion pertenezca a un lote no cambia su
     * plata: el monto del lote se deriva de {@see parteInstitucion()}, ya congelada.
     *
     * @return BelongsTo<Presentacion, $this>
     */
    public function presentacion(): BelongsTo
    {
        return $this->belongsTo(Presentacion::class);
    }

    /**
     * La factura (comprobante fiscal) que agrupa esta sesion, si se facturo (D-028). Es el
     * eje FISCAL, separado del logistico de la presentacion: una sesion de obra social lleva
     * las dos. Null = todavia no facturada. Que la sesion se facture no cambia su plata: la
     * factura es un satelite de seguimiento, deriva su monto de {@see partePaciente()} /
     * {@see parteInstitucion()}, ya congeladas.
     *
     * @return BelongsTo<Factura, $this>
     */
    public function factura(): BelongsTo
    {
        return $this->belongsTo(Factura::class);
    }
}
