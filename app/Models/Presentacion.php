<?php

namespace App\Models;

use App\Actions\Presentaciones\GestionarPresentacion;
use App\Models\Concerns\BelongsToProfesional;
use App\Services\CalculadorVencimiento;
use App\Services\CuentaCorriente;
use Carbon\CarbonImmutable;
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
 * Capa 2 completa hasta 2c: entidad + link + armado (2b) y el circuito de fechas + cobro
 * (2c) —{@see fechaCobroEstimada()} y {@see GestionarPresentacion} manejan las transiciones
 * y el pago origen=financiador linkeado—. Faltan las alertas/reporte (2d) y la UI.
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
        'factura_id',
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
     * Lo efectivamente cobrado de este lote: Σ monto de sus pagos institucionales
     * ({@see pagos()}, origen=financiador). Derivado, no guardado (axioma 2). Normalmente
     * un solo pago; puede haber varios si el cobro entro en partes (un rechazo parcial deja
     * el resto pendiente y despues llega otro pago, D-025 2c). Pesos enteros (D-007).
     *
     * Cubierto por: PresentacionTest ('el cobrado suma los pagos institucionales del lote',
     * 'un lote sin pagos tiene cobrado 0').
     */
    public function montoCobrado(): int
    {
        return (int) $this->pagos()->sum('monto');
    }

    /**
     * Lo que la obra social todavia debe por este lote: {@see monto()} facturado menos
     * {@see montoCobrado()} ya ingresado. Es el pendiente del lote que alimenta el reporte
     * "Pendiente por obra social" (D-025, paso 2d / README §11). Derivado, no guardado
     * (axioma 2).
     *
     * Un lote 'cobrado' de forma PARCIAL (el pago fue menor al monto, D-025 2c) sigue
     * teniendo pendiente > 0: el estado dice "ya entro algo", el pendiente dice "falta
     * esto". Puede dar negativo si la OS pago de mas; el reporte lo trata como sin
     * pendiente (no lo lista).
     *
     * Cubierto por: PresentacionTest ('el pendiente es el monto menos lo cobrado', 'un
     * cobro parcial deja pendiente el resto', 'un lote saldado tiene pendiente 0').
     */
    public function pendiente(): int
    {
        return $this->monto() - $this->montoCobrado();
    }

    /**
     * Fecha TOPE para presentar la documentacion de este lote ante la obra social (D-025,
     * paso 2d). Proyeccion blanda derivada del `dia_limite_presentacion` del financiador y
     * el periodo del lote via {@see CalculadorVencimiento::fechaLimitePresentacion()}; no se
     * guarda. Null si el financiador no tiene dia limite cargado. Pasada esta fecha sin
     * haber presentado, el lote entra en la alerta "por presentar fuera de fecha".
     *
     * Cubierto por: PresentacionTest ('la fecha limite de presentacion deriva del dia
     * limite del financiador', 'la fecha limite es null sin dia limite cargado').
     */
    public function fechaLimitePresentacion(): ?CarbonImmutable
    {
        return (new CalculadorVencimiento)->fechaLimitePresentacion(
            $this->financiador,
            $this->periodo,
        );
    }

    /**
     * Fecha ESTIMADA en que deberia ingresar el cobro de este lote (D-025, paso 2c).
     * Proyeccion blanda, NO plata: se deriva del esquema del financiador via
     * {@see CalculadorVencimiento} y no se guarda —si manana cambia el plazo de la obra
     * social, re-proyecta al plazo actual (a diferencia del {@see monto()}, que si es
     * plata y ya viene congelado en la sesion, D-023)—.
     *
     * 'dias_fijos' ancla en fecha_presentacion (`+ plazo_dias`): null mientras no se
     * presento. 'mes_vencido' ancla en el periodo (fin del mes siguiente), asi que hay
     * estimacion apenas se arma el lote. La fecha REAL de cobro, cuando ingresa, vive en
     * fecha_cobro_real (la carga {@see GestionarPresentacion::registrarCobro()}).
     *
     * Cubierto por: PresentacionTest ('la fecha estimada de cobro deriva por dias fijos
     * desde la presentacion', 'la fecha estimada de cobro deriva por mes vencido desde el
     * periodo', 'la fecha estimada de cobro es null sin ancla').
     */
    public function fechaCobroEstimada(): ?CarbonImmutable
    {
        return (new CalculadorVencimiento)->estimarCobro(
            $this->financiador,
            $this->fecha_presentacion,
            $this->periodo,
        );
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
     * El comprobante fiscal emitido para este lote (D-028). Null mientras el lote esta en
     * 'pendiente_facturacion'; lo crea y linkea {@see GestionarPresentacion::facturar()}. El
     * nro de factura y la fecha de facturacion viven en la factura, no en el lote: la
     * presentacion es el circuito temporal, la factura es el comprobante. Su
     * {@see Factura::monto()} coincide con {@see monto()} (ambas Σ parteInstitucion de las
     * mismas sesiones).
     *
     * @return BelongsTo<Factura, $this>
     */
    public function factura(): BelongsTo
    {
        return $this->belongsTo(Factura::class);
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

    /**
     * Los pagos institucionales que saldaron este lote (D-025, paso 2c). Normalmente uno
     * (el cobro de la obra social), pero puede haber varios si el cobro entra en partes
     * (un rechazo parcial deja el resto pendiente y despues llega otro pago). No entran en
     * el {@see monto()} —que es lo facturado, derivado de las sesiones—; son el "haber"
     * del circuito. Bajan {@see CuentaCorriente::pendienteInstitucion()} por su origen.
     *
     * @return HasMany<Pago, $this>
     */
    public function pagos(): HasMany
    {
        return $this->hasMany(Pago::class);
    }
}
