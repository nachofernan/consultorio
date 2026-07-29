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
 * Presentacion / lote de facturacion de obra social (README §7, D-025). Es una ETIQUETA
 * opcional (D-029, Etapa 5) sobre un grupo de {@see Cobro} institucionales de un (financiador,
 * paciente, periodo): les cuelga fechas y estado de gestion para seguirle el circuito temporal
 * al cobro de la obra social —que se facturo, cuando se presento, cuando deberia ingresar el
 * pago y cuando ingreso—.
 *
 * NO es una maquina contable ni un contenedor: agrupa BLOQUES que YA tienen su monto
 * institucional congelado, y el bloque existe primero (el lote se le adjunta via
 * `cobros.presentacion_id`, invirtiendo la dependencia de D-025 igual que la factura en D-032).
 * El {@see monto()} del lote se DERIVA de esos cobros, no se guarda; la entidad no toca
 * {@see CuentaCorriente::saldo()} ni el congelamiento (etiquetar un bloque no
 * cambia su monto ni su estado: la invariante saldo == deudaPaciente + pendienteInstitucion
 * queda intacta).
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
     * El monto que la institucion debe por este lote: Σ del monto de los COBROS que agrupa
     * (D-029, Etapa 5). Todos son bloques institucionales de un solo receptor —el financiador
     * del lote—, asi que suma directa, sin volver a partir la sesion por receptor (mismo
     * criterio que {@see Factura::monto()} tras la inversion de Etapa 4). Derivado, no
     * guardado: la plata ya esta congelada en el bloque, la presentacion solo lo etiqueta
     * (axioma 2, la invariante saldo == deuda + pendiente queda intacta). Pesos enteros (D-007).
     *
     * Cubierto por: PresentacionTest ('el monto deriva de los cobros institucionales del lote',
     * 'una obra social factura el valor entero de sus sesiones').
     */
    public function monto(): int
    {
        return (int) $this->cobros()->sum('monto');
    }

    /**
     * Lo efectivamente cobrado de este lote (Etapa 3/5 de D-029): Σ monto de sus COBROS ya
     * 'cobrado'. Los cobros del lote son sus bloques institucionales, dados vuelta por
     * {@see GestionarPresentacion::registrarCobro()}. Derivado, no guardado (axioma 2). Pesos
     * enteros (D-007).
     *
     * Como el cobro del lote es entero (el parcial de OS es un cable colgado hasta que se
     * resuelva como se parte un bloque), tras cobrar esto iguala a {@see monto()}; antes de
     * cobrar da 0.
     *
     * Cubierto por: PresentacionTest ('el cobrado suma los cobros institucionales cobrados del
     * lote', 'un lote sin cobrar tiene cobrado 0').
     */
    public function montoCobrado(): int
    {
        return (int) $this->cobros()->where('estado', 'cobrado')->sum('monto');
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
     * Los COBROS (bloques de imputacion) que agrupa este lote (D-029, Etapa 5). La
     * presentacion es una ETIQUETA sobre los bloques institucionales, no un contenedor de
     * sesiones: el bloque existe primero y el lote se le adjunta via `presentacion_id`, igual
     * que la {@see Factura} tras la inversion de Etapa 4. De aca derivan {@see monto()},
     * {@see montoCobrado()} y {@see pendiente()}.
     *
     * @return HasMany<Cobro, $this>
     */
    public function cobros(): HasMany
    {
        return $this->hasMany(Cobro::class);
    }
}
