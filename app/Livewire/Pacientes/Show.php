<?php

namespace App\Livewire\Pacientes;

use App\Actions\Facturas\EmitirFactura;
use App\Actions\Pagos\ActualizarPagoAction;
use App\Actions\Presentaciones\ArmarPresentacion;
use App\Actions\Sesiones\ActualizarSesionAction;
use App\Actions\Sesiones\AgendarSesionesEnSerie;
use App\Models\Paciente;
use App\Models\Pago;
use App\Models\Sesion;
use App\Services\CuentaCorriente;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;
use RuntimeException;

/**
 * Ficha de un paciente: estado de cuenta, sesiones y pagos. Este componente no calcula
 * cuanto debe el paciente -eso es CuentaCorriente::saldo()- ni decide como se aplica un
 * cambio de sesion -eso es ActualizarSesionAction-: orquesta, colecta lo que el usuario
 * tipea y muestra. Los "resumenes" (ultima sesion, frecuencia observada, variacion de
 * valor) son lecturas de presentacion sobre datos ya guardados.
 *
 * La interaccion tiene dos niveles a proposito (D-021): la edicion **inline** de una celda
 * (lapiz -> input/select -> guardar/cancelar) para el cambio de todos los dias, y el
 * **modal** de sesion para editarla entera o borrarla. Los pagos se cargan desde la fila de
 * la sesion que se esta cobrando, no desde un formulario aparte que obligue a re-elegirla.
 */
#[Layout('components.layouts.panel')]
class Show extends Component
{
    public Paciente $paciente;

    // --- Modal de sesion (detalle, alta y edicion completa) ---
    public bool $mostrarSesion = false;

    /** Modo del modal: false = ver (detalle en solo lectura), true = editar (inputs). El alta arranca en true. */
    public bool $sesionModalEdit = false;

    /** Null = alta. Con id = detalle/edicion de esa sesion. */
    public ?int $sesionModalId = null;

    public string $fecha_hora_sesion = '';

    public string $estado_sesion = 'realizada';

    public string $valor_sesion = '';

    public string $duracion_sesion = '';

    public string $observaciones_sesion = '';

    // --- Edicion inline de una celda de la tabla de sesiones ---
    /** Id de la sesion cuya celda se esta editando; null = ninguna. */
    public ?int $filaEditando = null;

    /** 'estado' o 'valor': que celda de esa fila esta abierta. */
    public ?string $campoEditando = null;

    public string $valorInline = '';

    // --- Modal de pago (cobro de una sesion o anticipo suelto) ---
    public bool $mostrarPago = false;

    /** Sesion que se esta cobrando; null = anticipo sin imputar (D-014). */
    public ?int $pagoSesionId = null;

    public string $monto_pago = '';

    public string $fecha_pago = '';

    public string $medio_pago = 'efectivo';

    /** De donde vino la plata (D-023): 'paciente' o 'financiador'. Parte lo cobrado. */
    public string $origen_pago = 'paciente';

    public string $observaciones_pago = '';

    // --- Asociar anticipo existente a una sesion (por fila de la tabla de pagos) ---
    public array $sesionParaAnticipo = [];

    // --- Sub-row de pagos de una sesion (chevron -> lista, D-022) ---
    /** Id de la sesion cuyo sub-row de pagos esta desplegado; null = ninguno. */
    public ?int $sesionPagosAbierta = null;

    /** Id del pago que se esta corrigiendo en el modal de pago; null = alta de pago. */
    public ?int $pagoEditandoId = null;

    // --- Modal de armado de presentacion (lote de obra social, D-025) ---
    public bool $mostrarPresentacion = false;

    /** Ids de las sesiones elegibles tildadas para entrar en el lote nuevo. */
    public array $sesionesParaPresentacion = [];

    // --- Modal de emision de factura al paciente (particular / copago, D-028) ---
    public bool $mostrarFactura = false;

    /** Ids de las sesiones facturables tildadas para entrar en la factura nueva. */
    public array $sesionesParaFactura = [];

    public string $numero_factura = '';

    public string $fecha_factura = '';

    public string $tipo_factura = '';

    /**
     * Orden de la tabla de sesiones. Vive en la URL a proposito: es estado de la vista, no
     * del componente — sobrevive a un refresh, se puede compartir el link ya ordenado, y no
     * suma una propiedad mas que recordar en cada interaccion (D-021).
     */
    #[Url]
    public string $orden = 'fecha';

    #[Url]
    public string $dir = 'desc';

    /** Columnas por las que se puede ordenar. Fuente unica: la usan el header y {@see ordenar()}. */
    public const ORDENABLES = ['fecha', 'estado', 'valor', 'pendiente', 'pagado'];

    public function mount(Paciente $paciente): void
    {
        $this->paciente = $paciente;
        $this->duracion_sesion = (string) $paciente->duracion_sesion_min;
        $this->fecha_pago = now()->format('Y-m-d');

        $ultimoPago = $paciente->pagos()->orderByDesc('fecha')->first();
        if ($ultimoPago !== null) {
            $this->medio_pago = $ultimoPago->medio_pago;
        } elseif ($paciente->forma_pago !== null) {
            $this->medio_pago = $paciente->forma_pago;
        } else {
            $this->medio_pago = 'transferencia';
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Lecturas de presentacion
    |--------------------------------------------------------------------------
    */

    /**
     * Cuanto falta pagar de una sesion: su valor_snapshot menos lo ya pagado (pagos.monto
     * asociados a esa sesion). Presentacion pura sobre datos ya guardados; no es
     * CuentaCorriente ni decide el saldo del paciente.
     *
     * Una sesion que no genera saldo no debe nada aunque tenga un numero cargado (D-019: un
     * turno futuro puede llevar el override de su previsto). El pendiente sigue la misma
     * regla que el saldo —el estado, axioma 6—, no la presencia del valor.
     */
    protected function pendienteDeSesion(Sesion $sesion): int
    {
        if (! $sesion->generaSaldo() || $sesion->valor_snapshot === null) {
            return 0;
        }

        // Sobre la relacion, no una query: en render() ya viene eager-loaded (with('pagos')),
        // asi que la tabla entera no dispara una consulta por fila.
        $yaPagado = (int) $sesion->pagos->sum('monto');

        return max(0, (int) $sesion->valor_snapshot - $yaPagado);
    }

    /**
     * Cuanto se cobro DE MAS en una sesion: lo pagado por encima de su valor. Es el reverso
     * de {@see pendienteDeSesion()}, que corta en 0 y esconde el excedente (D-022). Sirve
     * para el aviso rojo del sub-row: avisa, no bloquea —pagar de mas puede ser deliberado y
     * queda a favor en el saldo del paciente, que si lo cuenta (CuentaCorriente)—.
     *
     * Presentacion pura sobre la relacion ya cargada (with('pagos')). Una sesion que no
     * cobra no tiene excedente: sus pagos son anticipos, no un pago de mas.
     */
    protected function excedenteDeSesion(Sesion $sesion): int
    {
        if (! $sesion->generaSaldo() || $sesion->valor_snapshot === null) {
            return 0;
        }

        $yaPagado = (int) $sesion->pagos->sum('monto');

        return max(0, $yaPagado - (int) $sesion->valor_snapshot);
    }

    /**
     * La sesion "no paga" mas antigua del paciente, por fecha ascendente. Null si esta al
     * dia. Se usa como default del select "Asociar" de cada anticipo en la tabla de pagos.
     */
    protected function sesionPendienteMasAntigua(): ?Sesion
    {
        return $this->paciente->sesiones()
            ->generanSaldo()
            ->orderBy('fecha_hora')
            ->get()
            ->first(fn (Sesion $s) => $this->pendienteDeSesion($s) > 0);
    }

    /**
     * Frecuencia observada: promedio de dias entre sesiones consecutivas que generan saldo.
     * Es una lectura de presentacion (no una regla de negocio): no decide nada de plata,
     * solo resume un patron para mostrarlo en pantalla.
     */
    protected function frecuenciaObservada(Collection $sesionesConSaldo): ?float
    {
        if ($sesionesConSaldo->count() < 2) {
            return null;
        }

        $fechas = $sesionesConSaldo->pluck('fecha_hora')->sort()->values();

        $diffs = [];
        for ($i = 1; $i < $fechas->count(); $i++) {
            $diffs[] = $fechas[$i - 1]->diffInDays($fechas[$i]);
        }

        return array_sum($diffs) / count($diffs);
    }

    /**
     * Variacion del valor de sesion en los ultimos 6 meses: compara el valor_snapshot mas
     * antiguo contra el mas reciente dentro de la ventana. Presentacion pura sobre valores
     * ya congelados (axioma 5); no recalcula ni reinterpreta esos valores.
     *
     * @return array{monto: int, porcentaje: float}|null
     */
    protected function aumentos6Meses(Collection $sesionesConSaldo): ?array
    {
        $ventana = $sesionesConSaldo
            ->filter(fn (Sesion $s) => $s->fecha_hora->greaterThanOrEqualTo(now()->subMonths(6)))
            ->sortBy('fecha_hora')
            ->values();

        if ($ventana->count() < 2) {
            return null;
        }

        $primero = (int) $ventana->first()->valor_snapshot;
        $ultimo = (int) $ventana->last()->valor_snapshot;

        if ($primero === 0 || $primero === $ultimo) {
            return null;
        }

        return [
            'monto' => $ultimo - $primero,
            'porcentaje' => (($ultimo - $primero) / $primero) * 100,
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Orden de la tabla
    |--------------------------------------------------------------------------
    */

    /**
     * Click en un encabezado: si ya se ordenaba por esa columna invierte la direccion, y si
     * no, pasa a ordenar por ella. La fecha arranca descendente (lo mas reciente primero,
     * que es como se mira un historial); el resto ascendente.
     */
    public function ordenarPor(string $campo): void
    {
        if (! in_array($campo, self::ORDENABLES, true)) {
            return;
        }

        if ($this->orden === $campo) {
            $this->dir = $this->dir === 'asc' ? 'desc' : 'asc';

            return;
        }

        $this->orden = $campo;
        $this->dir = $campo === 'fecha' ? 'desc' : 'asc';
    }

    /**
     * Ordena la coleccion ya cargada en vez de en SQL: 'pagado' y 'pendiente' son derivados
     * (no hay columna que ordenar) y las sesiones de un paciente se traen enteras igual. El
     * estado ordena por su orden natural en {@see Sesion::ESTADOS} —programada, realizada,
     * cancelada, ausente— y no alfabeticamente, que no significaria nada.
     *
     * Presentacion pura: cambiar el orden no toca ningun numero.
     *
     * @param  Collection<int, Sesion>  $sesiones
     * @param  array<int, int>  $pagado
     * @param  array<int, int>  $pendiente
     * @return Collection<int, Sesion>
     */
    protected function ordenar(Collection $sesiones, array $pagado, array $pendiente): Collection
    {
        $clave = match ($this->orden) {
            'estado' => fn (Sesion $s) => array_search($s->estado, Sesion::ESTADOS, true),
            // Sin arancel va al fondo en ascendente, en vez de mezclarse con los baratos.
            'valor' => fn (Sesion $s) => $s->valorPrevisto() ?? PHP_INT_MAX,
            'pagado' => fn (Sesion $s) => $pagado[$s->id] ?? 0,
            'pendiente' => fn (Sesion $s) => $pendiente[$s->id] ?? 0,
            default => fn (Sesion $s) => $s->fecha_hora->getTimestamp(),
        };

        return $this->dir === 'asc'
            ? $sesiones->sortBy($clave)->values()
            : $sesiones->sortByDesc($clave)->values();
    }

    /*
    |--------------------------------------------------------------------------
    | Modal de sesion: alta y edicion completa
    |--------------------------------------------------------------------------
    */

    public function abrirNuevaSesion(): void
    {
        $this->sesionModalId = null;
        $this->fecha_hora_sesion = now()->format('Y-m-d\TH:i');
        $this->estado_sesion = 'realizada';
        $this->duracion_sesion = (string) $this->paciente->duracion_sesion_min;
        $this->valor_sesion = $this->paciente->valorVigente() !== null
            ? (string) $this->paciente->valorVigente()
            : '';
        $this->observaciones_sesion = '';
        $this->resetValidation();
        $this->sesionModalEdit = true;
        $this->mostrarSesion = true;
    }

    /**
     * Abre el modal en modo DETALLE (solo lectura): el "Ver más" de la fila. Muestra la sesion
     * entera y sus pagos sin tocar nada; el boton "Editar" de adentro pasa a inputs sin recargar
     * ({@see pasarAEdicionSesion()}). Precarga igual los campos del form para que ese salto no
     * dispare una query nueva. Se resuelve por la relacion del paciente: un id ajeno no resuelve.
     */
    public function abrirDetalleSesion(int $sesionId): void
    {
        $this->cargarSesionEnModal($this->paciente->sesiones()->findOrFail($sesionId));
        $this->sesionModalEdit = false;
        $this->mostrarSesion = true;
    }

    /**
     * Abre el modal directo en modo EDICION de la sesion elegida (inputs). El valor se prefillea
     * con el previsto ({@see Sesion::valorPrevisto()}), no con valor_snapshot: en un turno que
     * todavia no congelo, el numero que el usuario ve en pantalla es el arancel derivado, y es
     * desde ese numero desde donde quiere corregir (D-019).
     */
    public function abrirEdicionSesion(int $sesionId): void
    {
        $this->cargarSesionEnModal($this->paciente->sesiones()->findOrFail($sesionId));
        $this->sesionModalEdit = true;
        $this->mostrarSesion = true;
    }

    /** Pasa el modal de detalle a edicion sin cerrarlo: los <p> se vuelven <input> (D-021). */
    public function pasarAEdicionSesion(): void
    {
        $this->sesionModalEdit = true;
    }

    /**
     * Carga una sesion en las propiedades del modal (form de edicion). Comun al detalle y a la
     * edicion directa: los dos parten de los mismos datos, solo cambia con que modo se abre.
     */
    protected function cargarSesionEnModal(Sesion $sesion): void
    {
        $this->sesionModalId = $sesion->id;
        $this->fecha_hora_sesion = $sesion->fecha_hora->format('Y-m-d\TH:i');
        $this->estado_sesion = $sesion->estado;
        $this->duracion_sesion = (string) $sesion->duracion_minutos;
        $this->valor_sesion = $sesion->valorPrevisto() !== null ? (string) $sesion->valorPrevisto() : '';
        $this->observaciones_sesion = $sesion->observaciones ?? '';
        $this->resetValidation();
    }

    public function cerrarSesion(): void
    {
        $this->mostrarSesion = false;
        $this->sesionModalEdit = false;
        $this->sesionModalId = null;
        $this->resetValidation();
    }

    /**
     * @return array<string, array<int, string>>
     */
    protected function rulesSesion(): array
    {
        return [
            'fecha_hora_sesion' => ['required', 'date'],
            'estado_sesion' => ['required', 'in:'.implode(',', Sesion::ESTADOS)],
            'valor_sesion' => ['nullable', 'integer', 'min:0'],
            'duracion_sesion' => ['required', 'integer', 'min:5', 'max:600'],
            'observaciones_sesion' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * Guarda el modal: alta si no hay sesion cargada, edicion si la hay. Los dos caminos
     * delegan en su Action y no deciden plata acá (axioma 3) — el alta en
     * {@see AgendarSesionesEnSerie} como serie de largo 1 (camino unico de creacion, D-018)
     * y la edicion en {@see ActualizarSesionAction::editar()}, que manda cada campo por
     * donde corresponde (D-021).
     */
    public function guardarSesion(AgendarSesionesEnSerie $agendar, ActualizarSesionAction $accion): void
    {
        $datos = $this->validate($this->rulesSesion(), [], [
            'fecha_hora_sesion' => 'fecha y hora',
            'estado_sesion' => 'estado',
            'valor_sesion' => 'valor',
            'duracion_sesion' => 'duración',
            'observaciones_sesion' => 'observaciones',
        ]);

        $valor = $datos['valor_sesion'] !== '' ? (int) $datos['valor_sesion'] : null;
        $observaciones = $datos['observaciones_sesion'] !== '' ? $datos['observaciones_sesion'] : null;

        if ($this->sesionModalId !== null) {
            $accion->editar(
                $this->paciente->sesiones()->findOrFail($this->sesionModalId),
                Carbon::parse($datos['fecha_hora_sesion']),
                (int) $datos['duracion_sesion'],
                $datos['estado_sesion'],
                $valor,
                $observaciones,
            );

            session()->flash('ok', 'Sesión actualizada.');
        } else {
            $agendar->ejecutar(
                paciente: $this->paciente,
                inicio: Carbon::parse($datos['fecha_hora_sesion']),
                duracionMinutos: (int) $datos['duracion_sesion'],
                frecuencia: 'semanal',
                cantidad: 1,
                estado: $datos['estado_sesion'],
                valor: $valor,
                observaciones: $observaciones,
            );

            session()->flash('ok', 'Sesión cargada.');
        }

        $this->cerrarSesion();
    }

    /**
     * Borra la sesion abierta en el modal. {@see ActualizarSesionAction::borrar()} bloquea
     * el borrado tirando RuntimeException si tiene pagos asociados: se atrapa aca y se
     * muestra como error, sin reventar la pantalla.
     */
    public function borrarSesion(ActualizarSesionAction $accion): void
    {
        $sesion = $this->paciente->sesiones()->findOrFail($this->sesionModalId);

        try {
            $accion->borrar($sesion);
            session()->flash('ok', 'Sesión borrada.');
            $this->cerrarSesion();
        } catch (RuntimeException $e) {
            session()->flash('error', $e->getMessage());
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Edicion inline de una celda (lapiz -> input/select -> guardar/cancelar)
    |--------------------------------------------------------------------------
    */

    /**
     * Abre la edicion de una celda. Es el camino rapido para el cambio de todos los dias
     * (marcar una sesion como realizada, corregir un monto); para tocar el resto de los
     * campos esta el modal.
     */
    public function editarCelda(int $sesionId, string $campo): void
    {
        if (! in_array($campo, ['estado', 'valor'], true)) {
            return;
        }

        $sesion = $this->paciente->sesiones()->findOrFail($sesionId);

        $this->filaEditando = $sesionId;
        $this->campoEditando = $campo;
        $this->valorInline = $campo === 'estado'
            ? $sesion->estado
            : (string) ($sesion->valorPrevisto() ?? '');
        $this->resetErrorBag('valorInline');
    }

    public function cancelarCelda(): void
    {
        $this->filaEditando = null;
        $this->campoEditando = null;
        $this->valorInline = '';
        $this->resetErrorBag('valorInline');
    }

    /**
     * Guarda la celda en edicion delegando en el Action que corresponda: el estado en
     * {@see ActualizarSesionAction::cambiarEstado()} (congela el arancel si la sesion cruza
     * a cobrar) y el valor en {@see ActualizarSesionAction::corregirValor()} (mueve el saldo,
     * auditado). Este componente no recalcula nada: el saldo que muestra sale de
     * CuentaCorriente en render().
     */
    public function guardarCelda(ActualizarSesionAction $accion): void
    {
        $sesion = $this->paciente->sesiones()->findOrFail($this->filaEditando);

        if ($this->campoEditando === 'estado') {
            // Validacion del borde: el valor llega del cliente y decide si la sesion cobra.
            $this->validate(['valorInline' => ['required', 'in:'.implode(',', Sesion::ESTADOS)]], [], [
                'valorInline' => 'estado',
            ]);

            $accion->cambiarEstado($sesion, $this->valorInline);
            session()->flash('ok', 'Estado actualizado.');
        } else {
            $this->validate(['valorInline' => ['required', 'integer', 'min:0']], [], [
                'valorInline' => 'valor',
            ]);

            $accion->corregirValor($sesion, (int) $this->valorInline);
            session()->flash('ok', 'Valor corregido.');
        }

        $this->cancelarCelda();
    }

    /*
    |--------------------------------------------------------------------------
    | Modal de pago
    |--------------------------------------------------------------------------
    */

    /**
     * Abre el cobro de una sesion puntual con el monto ya prellenado con su pendiente
     * (D-021). Es el camino inverso al formulario viejo: la sesion viene del contexto de la
     * fila, no se re-elige en un select. El monto es una sugerencia editable: se puede
     * cobrar de menos.
     */
    public function abrirCobro(int $sesionId): void
    {
        $sesion = $this->paciente->sesiones()->findOrFail($sesionId);

        $this->pagoEditandoId = null;
        $this->pagoSesionId = $sesion->id;
        $this->monto_pago = (string) $this->pendienteDeSesion($sesion);
        $this->fecha_pago = now()->format('Y-m-d');
        $this->origen_pago = $this->origenSugerido();
        $this->observaciones_pago = '';
        $this->resetValidation();
        $this->mostrarPago = true;
    }

    /**
     * Quién paga por defecto según el pagador habitual del paciente (D-023): una obra
     * social (u "otro") cobra la institución; en prepaga arranca en 'paciente' porque lo
     * primero que se cobra es el copago; particular siempre el paciente. Es solo el
     * default del select —el usuario lo cambia si en esta ocasión pagó el otro lado—.
     */
    protected function origenSugerido(): string
    {
        $pagador = $this->paciente->pagadorFinanciador;

        return $pagador !== null && in_array($pagador->tipo, ['obra_social', 'otro'], true)
            ? 'financiador'
            : 'paciente';
    }

    /**
     * Abre un pago sin sesion imputada: el anticipo / saldo a favor (D-014). Sigue siendo un
     * caso real (el paciente paga tres sesiones por adelantado) y por eso conserva su
     * propia puerta, aparte del cobro por fila.
     */
    public function abrirAnticipo(): void
    {
        $this->pagoEditandoId = null;
        $this->pagoSesionId = null;
        $this->monto_pago = '';
        $this->fecha_pago = now()->format('Y-m-d');
        $this->origen_pago = $this->origenSugerido();
        $this->observaciones_pago = '';
        $this->resetValidation();
        $this->mostrarPago = true;
    }

    public function cerrarPago(): void
    {
        $this->mostrarPago = false;
        $this->pagoSesionId = null;
        $this->pagoEditandoId = null;
        $this->resetValidation();
    }

    /**
     * @return array<string, array<int, string>>
     */
    protected function rulesPago(): array
    {
        return [
            'monto_pago' => ['required', 'integer', 'min:1'],
            'fecha_pago' => ['required', 'date'],
            'medio_pago' => ['required', 'in:efectivo,transferencia'],
            'origen_pago' => ['required', 'in:paciente,financiador'],
            'observaciones_pago' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * Guarda el modal de pago: alta si no hay pago cargado, correccion si lo hay
     * ($pagoEditandoId). El alta imputa a la sesion (pagoSesionId null = anticipo, D-014); la
     * correccion delega en {@see ActualizarPagoAction::corregir()}, que mueve el saldo y
     * audita el monto (D-022) — este componente no recalcula nada. En los dos caminos el pago
     * y la sesion se resuelven por la relacion del paciente, asi que un id ajeno (otro
     * paciente u otro tenant via el global scope) no resuelve y corta antes de tocar plata.
     */
    public function guardarPago(ActualizarPagoAction $accion): void
    {
        $datos = $this->validate($this->rulesPago(), [], [
            'monto_pago' => 'monto',
            'fecha_pago' => 'fecha',
            'medio_pago' => 'medio de pago',
            'origen_pago' => 'origen',
            'observaciones_pago' => 'observaciones',
        ]);

        $observaciones = $datos['observaciones_pago'] !== '' ? $datos['observaciones_pago'] : null;

        // Correccion de un pago existente: incluye el origen, que se puede repartir de nuevo
        // entre el paciente y su institucion. Mueve el corte deuda/pendiente, no el saldo total,
        // y por eso corregir() no lo audita (solo el monto deja rastro).
        if ($this->pagoEditandoId !== null) {
            $pago = $this->paciente->pagos()->findOrFail($this->pagoEditandoId);

            $accion->corregir(
                $pago,
                (int) $datos['monto_pago'],
                $datos['fecha_pago'],
                $datos['medio_pago'],
                $datos['origen_pago'],
                $observaciones,
            );

            $this->cerrarPago();
            session()->flash('ok', 'Pago corregido.');

            return;
        }

        $sesionId = $this->pagoSesionId !== null
            ? $this->paciente->sesiones()->findOrFail($this->pagoSesionId)->id
            : null;

        $this->paciente->pagos()->create([
            'sesion_id' => $sesionId,
            'origen' => $datos['origen_pago'],
            'monto' => $datos['monto_pago'],
            'fecha' => $datos['fecha_pago'],
            'medio_pago' => $datos['medio_pago'],
            'observaciones' => $observaciones,
        ]);

        $this->cerrarPago();
        session()->flash('ok', 'Pago registrado.');
    }

    /**
     * Asocia un anticipo (pago sin sesion_id) a una sesion existente del paciente. Es un
     * cambio puramente de agrupacion visual: la formula de saldo suma pagos.monto tenga o no
     * sesion_id, asi que esto no altera ningun total (ver D-014 y CuentaCorriente::saldo()).
     */
    public function asociarAnticipo(int $pagoId): void
    {
        $sesionId = $this->sesionParaAnticipo[$pagoId] ?? null;

        if ($sesionId === null || $sesionId === '') {
            $this->addError('sesionParaAnticipo.'.$pagoId, 'Elegí una sesión.');

            return;
        }

        $pago = Pago::query()->whereNull('sesion_id')->findOrFail($pagoId);

        if ($pago->paciente_id !== $this->paciente->id) {
            abort(404);
        }

        $sesion = $this->paciente->sesiones()->findOrFail($sesionId);

        $pago->update(['sesion_id' => $sesion->id]);

        unset($this->sesionParaAnticipo[$pagoId]);

        session()->flash('ok', 'Pago asociado a la sesión.');
    }

    /*
    |--------------------------------------------------------------------------
    | Sub-row de pagos de una sesion (D-022): corregir el error humano
    |--------------------------------------------------------------------------
    */

    /**
     * Despliega (o cierra) el sub-row con los pagos de una sesion. Es solo estado de
     * presentacion: la correccion de un pago vive en su propio modal, no en la fila.
     */
    public function togglePagos(int $sesionId): void
    {
        $this->sesionPagosAbierta = $this->sesionPagosAbierta === $sesionId ? null : $sesionId;
    }

    /**
     * Abre el modal de pago cargado con un pago existente para corregirlo (D-022). Se resuelve
     * por la relacion del paciente ({@see Paciente::pagos()}), asi que un id ajeno —de otro
     * paciente u otro tenant via el global scope— no resuelve y corta antes de tocar nada.
     * Precarga tambien el origen: en la correccion se puede repartir de nuevo entre el
     * paciente y su institucion (una OS que habilito la sesion despues, p. ej.).
     */
    public function editarPago(int $pagoId): void
    {
        $pago = $this->paciente->pagos()->findOrFail($pagoId);

        $this->pagoEditandoId = $pago->id;
        $this->pagoSesionId = $pago->sesion_id;
        $this->monto_pago = (string) $pago->monto;
        $this->fecha_pago = $pago->fecha->format('Y-m-d');
        $this->medio_pago = $pago->medio_pago;
        $this->origen_pago = $pago->origen;
        $this->observaciones_pago = $pago->observaciones ?? '';
        $this->resetValidation();
        $this->mostrarPago = true;
    }

    /**
     * Borra un pago (el caso "lo cargue dos veces") via {@see ActualizarPagoAction::borrar()}.
     * Se resuelve por la relacion del paciente: un id ajeno no resuelve. Baja el "haber", asi
     * que el saldo vuelve a subir por lo que ese pago cubria (CuentaCorriente en render()).
     */
    public function borrarPago(int $pagoId, ActualizarPagoAction $accion): void
    {
        $pago = $this->paciente->pagos()->findOrFail($pagoId);

        $accion->borrar($pago);

        // Si el modal estaba abierto justo sobre este pago, se cierra: quedó sin sujeto.
        if ($this->pagoEditandoId === $pagoId) {
            $this->cerrarPago();
        }

        session()->flash('ok', 'Pago eliminado.');
    }

    /*
    |--------------------------------------------------------------------------
    | Armado de una presentacion (lote de obra social, D-025 paso 2b)
    |--------------------------------------------------------------------------
    | Solo arma el lote desde la ficha; el circuito (facturar/presentar/cobrar/rechazar)
    | se opera desde el reporte "Pendiente por obra social" (App\Livewire\ObraSocial\Reporte).
    */

    public function abrirPresentacion(): void
    {
        $this->sesionesParaPresentacion = [];
        $this->resetValidation();
        $this->mostrarPresentacion = true;
    }

    public function cerrarPresentacion(): void
    {
        $this->mostrarPresentacion = false;
        $this->sesionesParaPresentacion = [];
        $this->resetValidation();
    }

    /**
     * Arma un lote nuevo con las sesiones elegibles tildadas, via {@see ArmarPresentacion}.
     * El financiador es el institucional del paciente (pagador y, si no tiene, cobertura);
     * el periodo toma el mes de la sesion mas antigua tildada —si el usuario mezcla meses,
     * el Action igual normaliza a startOfMonth—. No decide plata: el lote nace en
     * 'pendiente_facturacion' y su monto se deriva de la parte institucional ya congelada
     * de las sesiones (axioma 2), esta pantalla solo agrupa. Las sesiones se resuelven por
     * la relacion del paciente, asi que un id ajeno no entra al lote.
     */
    public function armarPresentacion(ArmarPresentacion $accion): void
    {
        $this->validate([
            'sesionesParaPresentacion' => ['required', 'array', 'min:1'],
            'sesionesParaPresentacion.*' => ['integer'],
        ], [
            'sesionesParaPresentacion.required' => 'Elegí al menos una sesión.',
            'sesionesParaPresentacion.min' => 'Elegí al menos una sesión.',
        ]);

        $financiador = $this->paciente->pagadorFinanciador ?? $this->paciente->coberturaFinanciador;

        if ($financiador === null) {
            return;
        }

        $sesiones = $this->paciente->sesiones()->whereIn('id', $this->sesionesParaPresentacion)->get();

        $periodo = $sesiones->sortBy('fecha_hora')->first()->fecha_hora;

        $accion->ejecutar($financiador, $this->paciente, $periodo, $sesiones);

        session()->flash('ok', 'Presentación armada.');
        $this->cerrarPresentacion();
    }

    /*
    |--------------------------------------------------------------------------
    | Emision de una factura al paciente (comprobante fiscal, D-028)
    |--------------------------------------------------------------------------
    | El eje FISCAL, gemelo del armado de presentacion pero para la parte del paciente
    | (particular / copago). Es un satelite de seguimiento: no toca la plata, solo agrupa
    | sesiones bajo un comprobante. La factura de obra social se emite desde el reporte
    | (via GestionarPresentacion::facturar), no desde aca.
    */

    public function abrirFactura(): void
    {
        $this->sesionesParaFactura = [];
        $this->numero_factura = '';
        $this->fecha_factura = now()->format('Y-m-d');
        $this->tipo_factura = '';
        $this->resetValidation();
        $this->mostrarFactura = true;
    }

    public function cerrarFactura(): void
    {
        $this->mostrarFactura = false;
        $this->sesionesParaFactura = [];
        $this->resetValidation();
    }

    /**
     * Emite la factura al paciente con las sesiones facturables tildadas, via
     * {@see EmitirFactura}. numero es opcional (se puede registrar antes de tener el nro de
     * AFIP, D-028). No decide plata: la factura deriva su monto de la parte del paciente ya
     * congelada (axioma 2). Las sesiones se resuelven por la relacion del paciente, asi que
     * un id ajeno no entra al comprobante.
     */
    public function emitirFactura(EmitirFactura $accion): void
    {
        $datos = $this->validate([
            'sesionesParaFactura' => ['required', 'array', 'min:1'],
            'sesionesParaFactura.*' => ['integer'],
            'numero_factura' => ['nullable', 'string', 'max:100'],
            'fecha_factura' => ['required', 'date'],
            'tipo_factura' => ['nullable', 'string', 'max:20'],
        ], [
            'sesionesParaFactura.required' => 'Elegí al menos una sesión.',
            'sesionesParaFactura.min' => 'Elegí al menos una sesión.',
        ], [
            'numero_factura' => 'número',
            'fecha_factura' => 'fecha',
            'tipo_factura' => 'tipo',
        ]);

        $sesiones = $this->paciente->sesiones()->whereIn('id', $this->sesionesParaFactura)->get();

        $accion->ejecutar(
            $this->paciente,
            Carbon::parse($datos['fecha_factura']),
            $datos['numero_factura'] !== '' ? $datos['numero_factura'] : null,
            $sesiones,
            $datos['tipo_factura'] !== '' ? $datos['tipo_factura'] : null,
        );

        session()->flash('ok', 'Factura registrada.');
        $this->cerrarFactura();
    }

    public function render()
    {
        $cuenta = app(CuentaCorriente::class);
        $saldo = $cuenta->saldo($this->paciente);
        // El split del saldo (D-023): cuánto de esa deuda es del propio paciente y cuánto
        // está pendiente de sus instituciones. Los dos suman el saldo total.
        $deudaPaciente = $cuenta->deudaPaciente($this->paciente);
        $pendienteInstitucion = $cuenta->pendienteInstitucion($this->paciente);

        $sesiones = $this->paciente->sesiones()->with('pagos')->get();

        // La tabla de abajo muestra SOLO los anticipos (pagos sin sesion imputada): son los
        // unicos que no tienen una fila donde vivir. Los pagos de una sesion se ven y se
        // corrigen en su sub-row (D-022), no duplicados aca.
        $anticipos = $this->paciente->pagos()->whereNull('sesion_id')->orderByDesc('fecha')->get();

        $sesionesConSaldo = $sesiones->filter(fn (Sesion $s) => $s->generaSaldo())->values();

        // Default del select "Asociar" de cada anticipo: la sesion no paga mas antigua.
        // Solo si la fila todavia no tiene una eleccion propia (no pisa lo que el usuario
        // ya haya tocado).
        $sesionPendiente = $this->sesionPendienteMasAntigua();
        if ($sesionPendiente !== null) {
            foreach ($anticipos as $p) {
                if (! array_key_exists($p->id, $this->sesionParaAnticipo)) {
                    $this->sesionParaAnticipo[$p->id] = (string) $sesionPendiente->id;
                }
            }
        }

        // Pagado/pendiente/excedente por sesion para la fila: presentacion pura sobre pagos
        // ya guardados. Se apoya en la relacion ya cargada (with('pagos')) para no disparar
        // una query por fila.
        $pagadoPorSesion = [];
        $pendientePorSesion = [];
        $excedentePorSesion = [];
        foreach ($sesiones as $s) {
            $pagadoPorSesion[$s->id] = (int) $s->pagos->sum('monto');
            $pendientePorSesion[$s->id] = $this->pendienteDeSesion($s);
            $excedentePorSesion[$s->id] = $this->excedenteDeSesion($s);
        }

        $sesiones = $this->ordenar($sesiones, $pagadoPorSesion, $pendientePorSesion);

        // Circuito de obra social (D-025): los lotes ya armados, read-only aca (se operan
        // desde el reporte), y las sesiones sueltas que podrian entrar en un lote nuevo.
        $presentaciones = $this->paciente->presentaciones()->orderByDesc('periodo')->get();

        $financiadorInstitucional = $this->paciente->pagadorFinanciador ?? $this->paciente->coberturaFinanciador;

        $sesionesElegibles = $this->paciente->sesiones()
            ->generanSaldo()
            ->whereNull('presentacion_id')
            ->orderBy('fecha_hora')
            ->get()
            ->filter(fn (Sesion $s) => $s->parteInstitucion() > 0)
            ->values();

        // Facturas (comprobantes) emitidas al paciente y las sesiones facturables sueltas
        // (con parte del paciente y todavia sin comprobante) para el modal de emision (D-028).
        $facturas = $this->paciente->facturas()->orderByDesc('fecha_emision')->get();

        $sesionesFacturables = $this->paciente->sesiones()
            ->generanSaldo()
            ->whereNull('factura_id')
            ->orderBy('fecha_hora')
            ->get()
            ->filter(fn (Sesion $s) => $s->partePaciente() > 0)
            ->values();

        // La sesion que muestra el modal de detalle: se busca en la coleccion ya cargada
        // (con sus pagos), sin una query extra. Null salvo que el modal este abierto en modo ver.
        $sesionDetalle = $this->mostrarSesion && ! $this->sesionModalEdit && $this->sesionModalId !== null
            ? $sesiones->firstWhere('id', $this->sesionModalId)
            : null;

        return view('livewire.pacientes.show', [
            'paciente' => $this->paciente,
            'sesionDetalle' => $sesionDetalle,
            'saldo' => $saldo,
            'deudaPaciente' => $deudaPaciente,
            'pendienteInstitucion' => $pendienteInstitucion,
            'ultimaSesion' => $sesionesConSaldo->sortByDesc('fecha_hora')->first(),
            'frecuenciaObservada' => $this->frecuenciaObservada($sesionesConSaldo),
            'aumentos6Meses' => $this->aumentos6Meses($sesionesConSaldo),
            'sesiones' => $sesiones,
            'anticipos' => $anticipos,
            'pagadoPorSesion' => $pagadoPorSesion,
            'pendientePorSesion' => $pendientePorSesion,
            'excedentePorSesion' => $excedentePorSesion,
            'presentaciones' => $presentaciones,
            'financiadorInstitucional' => $financiadorInstitucional,
            'sesionesElegibles' => $sesionesElegibles,
            'facturas' => $facturas,
            'sesionesFacturables' => $sesionesFacturables,
        ]);
    }
}
