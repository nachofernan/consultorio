<?php

namespace App\Livewire\Pacientes;

use App\Actions\Cobros\RegistrarCobro;
use App\Actions\Facturas\EditarFactura;
use App\Actions\Facturas\EmitirFactura;
use App\Actions\Facturas\FacturarPresentacion;
use App\Actions\Facturas\GestionarFactura;
use App\Actions\Presentaciones\ArmarPresentacion;
use App\Actions\Presentaciones\EditarPresentacion;
use App\Actions\Presentaciones\GestionarPresentacion;
use App\Actions\Sesiones\ActualizarSesionAction;
use App\Actions\Sesiones\AgendarSesionesEnSerie;
use App\Models\Cobro;
use App\Models\Factura;
use App\Models\Financiador;
use App\Models\Paciente;
use App\Models\Presentacion;
use App\Models\Sesion;
use App\Services\CuentaCorriente;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;
use RuntimeException;

/**
 * Ficha de un paciente: estado de cuenta, sesiones y cobros. Este componente no calcula
 * cuanto debe el paciente -eso es CuentaCorriente::saldo()- ni decide como se mueve un
 * cobro -eso es RegistrarCobro-: orquesta, colecta lo que el usuario tipea y muestra. Los
 * "resumenes" (ultima sesion, frecuencia observada, variacion de valor) son lecturas de
 * presentacion sobre datos ya guardados.
 *
 * ETAPA 3 (D-029): la cobranza dejo de ser un Pago de monto libre. Una sesion realizada ya
 * viene partida en COBROS (bloques de imputacion, {@see Cobro}), cada uno con su
 * monto, su financiador (null = el paciente) y su estado. Cobrar es dar vuelta un bloque
 * 'pendiente' → 'cobrado' ({@see RegistrarCobro}); condonarlo o revertirlo son los otros dos
 * movimientos. El bloque es atomico: se cobra entero.
 *
 * La interaccion tiene dos niveles a proposito (D-021): la edicion **inline** de una celda
 * (lapiz -> input/select -> guardar/cancelar) para el cambio de todos los dias, y el
 * **modal** de sesion para editarla entera o borrarla. Los cobros se operan desde el sub-row
 * de la sesion (chevron -> bloques), no desde un formulario aparte.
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

    // --- Modal de cobro (dar vuelta un bloque 'pendiente' -> 'cobrado', D-029) ---
    public bool $mostrarCobro = false;

    /** Id del cobro que se esta cobrando; null = modal cerrado. */
    public ?int $cobroId = null;

    public string $medio_cobro = 'transferencia';

    public string $fecha_cobro = '';

    // --- Modal de edicion completa de un cobro (D-036: "Editar" del row) ---
    public bool $mostrarEditarCobro = false;

    /** Id del cobro que se esta editando; null = modal cerrado. */
    public ?int $cobroEditandoId = null;

    public string $editMonto = '';

    /** '' = a cargo del paciente (financiador_id null); si no, el id del financiador. */
    public string $editFinanciadorId = '';

    public string $editEstado = 'pendiente';

    public string $editMedio = 'transferencia';

    public string $editFecha = '';

    // --- Modal de alta de un cobro (imputacion manual de la deuda de una sesion, D-034) ---
    public bool $mostrarNuevoCobro = false;

    /** Id de la sesion sobre cuya deuda se esta creando el bloque; null = modal cerrado. */
    public ?int $sesionParaCobroId = null;

    public string $nuevoMonto = '';

    /** '' = a cargo del paciente (financiador_id null); si no, el id del financiador. */
    public string $nuevoFinanciadorId = '';

    public string $nuevoEstadoCobro = 'pendiente';

    public string $nuevoMedio = 'transferencia';

    public string $nuevaFechaCobro = '';

    // --- Modal de armado de presentacion (lote de obra social) ---
    public bool $mostrarPresentacion = false;

    /** Id del financiador (de los que tiene el paciente) al que se le arma la presentacion. */
    public string $financiadorPresentacionId = '';

    /** Mes que cubre la presentacion, formato 'YYYY-MM' (input month). '' = sin periodo. */
    public string $periodoPresentacion = '';

    /** Ids de las sesiones elegibles tildadas para entrar en la presentacion nueva. */
    public array $sesionesParaPresentacion = [];

    // --- Modal de edicion de una presentacion ---
    public bool $mostrarEditarPresentacion = false;

    /** Id de la presentacion que se edita; null = modal cerrado. */
    public ?int $presentacionEditandoId = null;

    /** Mes de la presentacion editada, formato 'YYYY-MM'. '' = sin periodo. */
    public string $editPeriodoPresentacion = '';

    /** Estado actual (editable) de la presentacion. */
    public string $editEstadoPresentacion = 'creada';

    /** Ids de las sesiones tildadas para la presentacion editada. */
    public array $editSesionesPresentacion = [];

    /** Si al pasar el lote a 'cobrada' se saldan tambien sus cobros pendientes. Siempre opcional. */
    public bool $editSaldarCobros = false;

    /** Fecha con la que se saldan los cobros del lote (formato 'YYYY-MM-DD'). */
    public string $editSaldarFecha = '';

    /** Medio con el que se saldan los cobros del lote ('efectivo' | 'transferencia'). */
    public string $editSaldarMedio = 'transferencia';

    // --- Modal de emision de factura al paciente (particular / copago, D-028) ---
    public bool $mostrarFactura = false;

    /** Ids de las sesiones facturables tildadas para entrar en la factura nueva. */
    public array $sesionesParaFactura = [];

    public string $numero_factura = '';

    public string $fecha_factura = '';

    public string $tipo_factura = '';

    /**
     * Monto de la factura al paciente. Campo LIBRE (D-028 revisado): se precarga con la Σ de los
     * bloques de las sesiones tildadas —{@see updatedSesionesParaFactura()} lo mantiene en vivo—
     * y es pisable. Si el usuario lo despega de esa suma, el modal avisa (guardarrail blando), no
     * bloquea. String porque es un input; se castea a int al emitir.
     */
    public string $monto_factura = '';

    // --- Modal de emision de factura de una presentacion (lote de OS, D-028) ---

    /** Id de la presentacion que se factura; null = modal cerrado. */
    public ?int $presentacionFacturandoId = null;

    public string $numeroFacturaPres = '';

    public string $fechaFacturaPres = '';

    public string $tipoFacturaPres = '';

    /**
     * Monto de la factura del lote. Campo LIBRE: se precarga con el monto de la presentacion (los
     * "rangos") y es pisable; el modal avisa si se despega. String porque es un input.
     */
    public string $montoFacturaPres = '';

    // --- Modal de ver/editar una factura del paciente (D-028) ---

    /** Id de la factura que se ve/edita; null = modal cerrado. */
    public ?int $facturaEditandoId = null;

    /** Ids de las sesiones tildadas para la factura editada (los bloques del paciente que agrupa). */
    public array $sesionesFacturaEdit = [];

    public string $numeroFacturaEdit = '';

    public string $fechaFacturaEdit = '';

    public string $tipoFacturaEdit = '';

    public string $observacionesFacturaEdit = '';

    /**
     * Monto de la factura editada. Campo LIBRE (D-028 revisado): se precarga con la Σ de los
     * bloques del paciente de las sesiones tildadas —{@see updatedSesionesFacturaEdit()} lo mantiene
     * en vivo— y es pisable; el modal avisa si se despega. String porque es un input.
     */
    public string $montoFacturaEdit = '';

    /** Estado de la factura editada (solo particulares, D-028): creada / presentada / cobrada. */
    public string $estadoFacturaEdit = 'creada';

    /** Si al pasar la factura a 'cobrada' se saldan tambien sus cobros pendientes. Siempre opcional. */
    public bool $saldarFacturaEdit = false;

    /** Fecha con la que se saldan los cobros de la factura (formato 'YYYY-MM-DD'). */
    public string $saldarFacturaEditFecha = '';

    /** Medio con el que se saldan los cobros de la factura ('efectivo' | 'transferencia'). */
    public string $saldarFacturaEditMedio = 'transferencia';

    // --- Modal "Ver factura" (solo lectura, particular o institucional, D-028) ---

    /** Id de la factura que se está viendo en detalle; null = modal cerrado. */
    public ?int $facturaVerId = null;

    // --- Modal de ver/editar una factura INSTITUCIONAL (de una presentación, D-028) ---
    // Gemelo del bloque anterior pero para la factura que cuelga de una presentación entera
    // (financiador_id + presentacion_id): no tiene sesiones que elegir, solo campos fiscales.

    /** Id de la factura de presentación que se edita; null = modal cerrado. */
    public ?int $facturaPresEditandoId = null;

    public string $numeroFacturaPresEdit = '';

    public string $fechaFacturaPresEdit = '';

    public string $tipoFacturaPresEdit = '';

    public string $montoFacturaPresEdit = '';

    public string $observacionesFacturaPresEdit = '';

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
    public const ORDENABLES = ['fecha', 'estado', 'valor', 'pendiente', 'cobrado'];

    public function mount(Paciente $paciente): void
    {
        $this->paciente = $paciente;
        $this->duracion_sesion = (string) $paciente->duracion_sesion_min;
        $this->fecha_cobro = now()->format('Y-m-d');
        $this->medio_cobro = $paciente->forma_pago ?? 'transferencia';
    }

    /*
    |--------------------------------------------------------------------------
    | Lecturas de presentacion
    |--------------------------------------------------------------------------
    */

    /**
     * Cuanto falta cobrar de una sesion: Σ monto de sus cobros 'pendiente'. Presentacion pura
     * sobre la relacion ya cargada (with('cobros')); no es CuentaCorriente ni decide el saldo
     * del paciente. Una sesion que no genera saldo no tiene cobros, asi que da 0 sola (axioma 6).
     */
    protected function pendienteDeSesion(Sesion $sesion): int
    {
        return (int) $sesion->cobros->where('estado', 'pendiente')->sum('monto');
    }

    /**
     * Cuanto ya se cobro de una sesion: Σ monto de sus cobros 'cobrado'. Reverso de
     * {@see pendienteDeSesion()} sobre la misma relacion cargada. No cuenta los 'condonado'
     * (esos salieron de la deuda sin plata que entrara).
     */
    protected function cobradoDeSesion(Sesion $sesion): int
    {
        return (int) $sesion->cobros->where('estado', 'cobrado')->sum('monto');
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
     * Ordena la coleccion ya cargada en vez de en SQL: 'cobrado' y 'pendiente' son derivados
     * (no hay columna que ordenar) y las sesiones de un paciente se traen enteras igual. El
     * estado ordena por su orden natural en {@see Sesion::ESTADOS} —programada, realizada,
     * cancelada, ausente— y no alfabeticamente, que no significaria nada.
     *
     * Presentacion pura: cambiar el orden no toca ningun numero.
     *
     * @param  Collection<int, Sesion>  $sesiones
     * @param  array<int, int>  $cobrado
     * @param  array<int, int>  $pendiente
     * @return Collection<int, Sesion>
     */
    protected function ordenar(Collection $sesiones, array $cobrado, array $pendiente): Collection
    {
        $clave = match ($this->orden) {
            'estado' => fn (Sesion $s) => array_search($s->estado, Sesion::ESTADOS, true),
            // Sin arancel va al fondo en ascendente, en vez de mezclarse con los baratos.
            'valor' => fn (Sesion $s) => $s->valorPrevisto() ?? PHP_INT_MAX,
            'cobrado' => fn (Sesion $s) => $cobrado[$s->id] ?? 0,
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
     * entera y sus cobros sin tocar nada; el boton "Editar" de adentro pasa a inputs sin recargar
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
     * el borrado tirando RuntimeException si tiene cobros ya cobrados: se atrapa aca y se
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
     * Abre la edicion de una celda. Es el camino rapido para el cambio de todos los dias:
     * marcar una sesion como realizada (D-036: la unica accion rapida del row es el estado).
     * Corregir el valor de la sesion vive en el modal "Ver más", no en el row.
     */
    public function editarCelda(int $sesionId, string $campo): void
    {
        if ($campo !== 'estado') {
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
     * Guarda el estado en edicion delegando en {@see ActualizarSesionAction::cambiarEstado()}
     * (congela el arancel si la sesion cruza a cobrar). Es la unica celda editable inline del row
     * (D-036); el valor se corrige desde el modal "Ver más". Este componente no recalcula nada: el
     * saldo que muestra sale de CuentaCorriente en render().
     */
    public function guardarCelda(ActualizarSesionAction $accion): void
    {
        $sesion = $this->paciente->sesiones()->findOrFail($this->filaEditando);

        // Validacion del borde: el valor llega del cliente y decide si la sesion cobra.
        $this->validate(['valorInline' => ['required', 'in:'.implode(',', Sesion::ESTADOS)]], [], [
            'valorInline' => 'estado',
        ]);

        $accion->cambiarEstado($sesion, $this->valorInline);
        session()->flash('ok', 'Estado actualizado.');

        $this->cancelarCelda();
    }

    /*
    |--------------------------------------------------------------------------
    | Cobros: dar vuelta un bloque (D-029, Etapa 3)
    |--------------------------------------------------------------------------
    */

    /**
     * Abre el modal de edicion completa de un cobro (D-036). Prefillea todos los campos con lo
     * que el bloque ya tiene; el estado se elige ahi mismo, asi que cobrar/condonar/revertir dejan
     * de ser botones sueltos y pasan a ser el estado del formulario. Se resuelve por la relacion
     * del paciente ({@see Paciente::cobros()}): un id ajeno no resuelve.
     */
    public function abrirEditarCobro(int $cobroId): void
    {
        $cobro = $this->paciente->cobros()->findOrFail($cobroId);

        $this->cobroEditandoId = $cobro->id;
        $this->editMonto = (string) $cobro->monto;
        $this->editFinanciadorId = $cobro->financiador_id !== null ? (string) $cobro->financiador_id : '';
        $this->editEstado = $cobro->estado;
        $this->editMedio = $cobro->medio_pago ?? ($this->paciente->forma_pago ?? 'transferencia');
        $this->editFecha = $cobro->fecha_cobro?->format('Y-m-d') ?? now()->format('Y-m-d');
        $this->resetValidation();
        $this->mostrarEditarCobro = true;
    }

    public function cerrarEditarCobro(): void
    {
        $this->mostrarEditarCobro = false;
        $this->cobroEditandoId = null;
        $this->resetValidation();
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    protected function rulesEditarCobro(): array
    {
        $cobrado = $this->editEstado === 'cobrado';

        return [
            'editMonto' => ['required', 'integer', 'min:1'],
            'editFinanciadorId' => ['nullable', 'integer'],
            'editEstado' => ['required', 'in:'.implode(',', Cobro::ESTADOS)],
            'editMedio' => [$cobrado ? 'required' : 'nullable', 'in:efectivo,transferencia'],
            'editFecha' => [$cobrado ? 'required' : 'nullable', 'date'],
        ];
    }

    /**
     * Guarda la edicion del cobro via {@see RegistrarCobro::actualizar()}: monto, financiador,
     * estado y —si queda cobrado— medio y fecha, todo de una. No decide plata acá (axioma 3): el
     * Action mueve el saldo (que se recalcula en render()) y audita el cambio de estado. El cobro
     * se resuelve por la relacion del paciente, asi que un id ajeno corta antes de tocar nada.
     */
    public function guardarEditarCobro(RegistrarCobro $accion): void
    {
        $datos = $this->validate($this->rulesEditarCobro(), [], [
            'editMonto' => 'monto',
            'editFinanciadorId' => 'financiador',
            'editEstado' => 'estado',
            'editMedio' => 'medio de pago',
            'editFecha' => 'fecha',
        ]);

        $cobro = $this->paciente->cobros()->findOrFail($this->cobroEditandoId);

        $cobrado = $datos['editEstado'] === 'cobrado';

        $accion->actualizar(
            $cobro,
            (int) $datos['editMonto'],
            $this->editFinanciadorId !== '' ? (int) $this->editFinanciadorId : null,
            $datos['editEstado'],
            $cobrado ? $this->editMedio : null,
            $cobrado ? $this->editFecha : null,
        );

        $this->cerrarEditarCobro();
        session()->flash('ok', 'Cobro actualizado.');
    }

    /**
     * Elimina el cobro abierto en el modal via {@see RegistrarCobro::eliminar()}: el monto vuelve
     * a "sin asignar" en la sesion (la deuda sigue, deja de estar imputada). El saldo se recalcula
     * en render(). Se resuelve por la relacion del paciente, asi que un id ajeno corta antes.
     */
    public function eliminarCobro(RegistrarCobro $accion): void
    {
        $cobro = $this->paciente->cobros()->findOrFail($this->cobroEditandoId);

        $accion->eliminar($cobro);

        $this->cerrarEditarCobro();
        session()->flash('ok', 'Cobro eliminado. El monto volvió a sin asignar.');
    }

    /**
     * Abre el modal de cobro cargado con un bloque puntual. El bloque ya sabe cuanto y de
     * quien; el modal solo pregunta con que medio y en que fecha entro la plata. Se resuelve
     * por la relacion del paciente ({@see Paciente::cobros()}): un id ajeno —de otro paciente
     * u otro tenant via el global scope— no resuelve.
     */
    public function abrirCobro(int $cobroId): void
    {
        $cobro = $this->paciente->cobros()->findOrFail($cobroId);

        $this->cobroId = $cobro->id;
        $this->fecha_cobro = now()->format('Y-m-d');
        $this->medio_cobro = $this->paciente->forma_pago ?? 'transferencia';
        $this->resetValidation();
        $this->mostrarCobro = true;
    }

    public function cerrarCobro(): void
    {
        $this->mostrarCobro = false;
        $this->cobroId = null;
        $this->resetValidation();
    }

    /**
     * @return array<string, array<int, string>>
     */
    protected function rulesCobro(): array
    {
        return [
            'medio_cobro' => ['required', 'in:efectivo,transferencia'],
            'fecha_cobro' => ['required', 'date'],
        ];
    }

    /**
     * Cobra el bloque cargado en el modal via {@see RegistrarCobro::cobrar()}: lo pasa a
     * 'cobrado', baja el saldo del paciente por su monto (CuentaCorriente en render()) y
     * deja el rastro auditado. Este componente no recalcula nada. El cobro se resuelve por la
     * relacion del paciente, asi que un id ajeno corta antes de tocar plata.
     */
    public function guardarCobro(RegistrarCobro $accion): void
    {
        $datos = $this->validate($this->rulesCobro(), [], [
            'medio_cobro' => 'medio de pago',
            'fecha_cobro' => 'fecha',
        ]);

        $cobro = $this->paciente->cobros()->findOrFail($this->cobroId);

        $accion->cobrar($cobro, $datos['medio_cobro'], $datos['fecha_cobro']);

        $this->cerrarCobro();
        session()->flash('ok', 'Cobro registrado.');
    }

    /**
     * Condona un bloque via {@see RegistrarCobro::condonar()}: el profesional decide no
     * cobrarlo. Baja de la deuda sin plata que entre. Se resuelve por la relacion del paciente.
     */
    public function condonarCobro(int $cobroId, RegistrarCobro $accion): void
    {
        $cobro = $this->paciente->cobros()->findOrFail($cobroId);

        $accion->condonar($cobro);

        session()->flash('ok', 'Cobro condonado.');
    }

    /**
     * Revierte un bloque ya asentado (cobrado/condonado) a 'pendiente' via
     * {@see RegistrarCobro::revertir()}: la correccion del error humano. El saldo vuelve a
     * subir por lo que ese bloque tapaba. Se resuelve por la relacion del paciente.
     */
    public function revertirCobro(int $cobroId, RegistrarCobro $accion): void
    {
        $cobro = $this->paciente->cobros()->findOrFail($cobroId);

        $accion->revertir($cobro);

        session()->flash('ok', 'Cobro revertido a pendiente.');
    }

    /**
     * Abre el modal de alta de un bloque sobre la deuda de una sesion. Prefillea el monto con lo
     * que todavia esta sin asignar (valor − Σ montos de los cobros ya creados): el caso comun es
     * imputar el resto entero, y desde ese numero el usuario baja si quiere partirlo. El
     * financiador arranca en el paciente y el estado en 'pendiente'. La sesion se resuelve por la
     * relacion del paciente: un id ajeno no resuelve.
     */
    public function abrirNuevoCobro(int $sesionId): void
    {
        $sesion = $this->paciente->sesiones()->with('cobros')->findOrFail($sesionId);

        $sinAsignar = (int) $sesion->valor_snapshot - (int) $sesion->cobros->sum('monto');

        $this->sesionParaCobroId = $sesion->id;
        $this->nuevoMonto = $sinAsignar > 0 ? (string) $sinAsignar : '';
        $this->nuevoFinanciadorId = '';
        $this->nuevoEstadoCobro = 'pendiente';
        $this->nuevoMedio = $this->paciente->forma_pago ?? 'transferencia';
        $this->nuevaFechaCobro = now()->format('Y-m-d');
        $this->resetValidation();
        $this->mostrarNuevoCobro = true;
    }

    public function cerrarNuevoCobro(): void
    {
        $this->mostrarNuevoCobro = false;
        $this->sesionParaCobroId = null;
        $this->resetValidation();
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    protected function rulesNuevoCobro(): array
    {
        $cobrado = $this->nuevoEstadoCobro === 'cobrado';

        return [
            'nuevoMonto' => ['required', 'integer', 'min:1'],
            'nuevoFinanciadorId' => ['nullable', 'integer'],
            'nuevoEstadoCobro' => ['required', 'in:pendiente,cobrado'],
            'nuevoMedio' => [$cobrado ? 'required' : 'nullable', 'in:efectivo,transferencia'],
            'nuevaFechaCobro' => [$cobrado ? 'required' : 'nullable', 'date'],
        ];
    }

    /**
     * Crea el bloque cargado en el modal via {@see RegistrarCobro::crear()}. No decide plata acá
     * (axioma 3): el Action lo cuelga de la sesion y —si nace 'cobrado'— baja el saldo, que se
     * recalcula solo en render(). El monto es libre: pasarse del valor esta permitido (el modal
     * avisa en vivo, no bloquea). La sesion se resuelve por la relacion del paciente, asi que un
     * id ajeno corta antes de crear nada.
     */
    public function guardarNuevoCobro(RegistrarCobro $accion): void
    {
        $datos = $this->validate($this->rulesNuevoCobro(), [], [
            'nuevoMonto' => 'monto',
            'nuevoFinanciadorId' => 'financiador',
            'nuevoEstadoCobro' => 'estado',
            'nuevoMedio' => 'medio de pago',
            'nuevaFechaCobro' => 'fecha',
        ]);

        $sesion = $this->paciente->sesiones()->findOrFail($this->sesionParaCobroId);

        $cobrado = $datos['nuevoEstadoCobro'] === 'cobrado';

        $accion->crear(
            $sesion,
            (int) $datos['nuevoMonto'],
            $this->nuevoFinanciadorId !== '' ? (int) $this->nuevoFinanciadorId : null,
            $datos['nuevoEstadoCobro'],
            $cobrado ? $this->nuevoMedio : null,
            $cobrado ? $this->nuevaFechaCobro : null,
        );

        $this->cerrarNuevoCobro();
        session()->flash('ok', 'Cobro creado.');
    }

    /*
    |--------------------------------------------------------------------------
    | Presentaciones (lote de obra social / prestador)
    |--------------------------------------------------------------------------
    | Se arma y se opera enteramente desde la ficha del paciente. Los estados son
    | etiquetas (creada -> presentada -> cobrada / rechazada) y todavia no mueven plata.
    */

    /**
     * Devuelve los financiadores que tiene el paciente (hoy solo su cobertura, sin el null):
     * la lista del select de armado. Es cero o uno; se deja como colección porque el circuito
     * de presentación/cobro elige "si hay uno queda fijo, si hay varios el usuario elige".
     *
     * @return Collection<int, Financiador>
     */
    protected function financiadoresDelPaciente(): Collection
    {
        return collect([$this->paciente->coberturaFinanciador])
            ->filter()
            ->unique('id')
            ->values();
    }

    public function abrirPresentacion(): void
    {
        $financiadores = $this->financiadoresDelPaciente();

        // Si el paciente tiene un solo financiador, queda elegido; con dos, el usuario elige.
        $this->financiadorPresentacionId = $financiadores->count() === 1
            ? (string) $financiadores->first()->id
            : '';
        $this->periodoPresentacion = '';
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
     * Al cambiar el financiador del select se limpia la selección de sesiones: las elegibles
     * son distintas según el financiador, así no queda tildada una que ya no aplica.
     */
    public function updatedFinanciadorPresentacionId(): void
    {
        $this->sesionesParaPresentacion = [];
    }

    /**
     * Arma la presentación con las sesiones elegibles tildadas, via {@see ArmarPresentacion}.
     * El financiador sale del select (uno de los que tiene el paciente) y el período es opcional
     * (un mes o "sin período"). No decide plata: la presentación nace en 'creada' y su monto se
     * deriva de los cobros institucionales que agrupa; esta pantalla solo agrupa. Las sesiones
     * se resuelven por la relación del paciente, así que un id ajeno no entra.
     */
    public function armarPresentacion(ArmarPresentacion $accion): void
    {
        $financiadores = $this->financiadoresDelPaciente();

        $this->validate([
            'financiadorPresentacionId' => ['required', 'in:'.$financiadores->pluck('id')->implode(',')],
            'periodoPresentacion' => ['nullable', 'date_format:Y-m'],
            'sesionesParaPresentacion' => ['required', 'array', 'min:1'],
            'sesionesParaPresentacion.*' => ['integer'],
        ], [
            'financiadorPresentacionId.required' => 'Elegí a qué financiador se presenta.',
            'financiadorPresentacionId.in' => 'Ese financiador no es del paciente.',
            'sesionesParaPresentacion.required' => 'Elegí al menos una sesión.',
            'sesionesParaPresentacion.min' => 'Elegí al menos una sesión.',
        ]);

        $financiador = $financiadores->firstWhere('id', (int) $this->financiadorPresentacionId);

        $sesiones = $this->paciente->sesiones()->whereIn('id', $this->sesionesParaPresentacion)->get();

        $periodo = $this->periodoPresentacion !== ''
            ? Carbon::parse($this->periodoPresentacion.'-01')
            : null;

        $accion->ejecutar($financiador, $this->paciente, $periodo, $sesiones);

        session()->flash('ok', 'Presentación armada.');
        $this->cerrarPresentacion();
    }

    /**
     * Borra una presentación via {@see GestionarPresentacion::eliminar()}: suelta la etiqueta de
     * sus cobros y borra la fila. No mueve plata (los cobros quedan). La presentación se resuelve
     * por la relación del paciente, así que un id ajeno corta antes de tocar nada.
     */
    public function eliminarPresentacion(GestionarPresentacion $accion): void
    {
        $presentacion = $this->paciente->presentaciones()->findOrFail($this->presentacionEditandoId);

        $accion->eliminar($presentacion);

        $this->cerrarEditarPresentacion();
        session()->flash('ok', 'Presentación eliminada.');
    }

    /**
     * Abre el modal de edición de una presentación: precarga su período, su estado actual y las
     * sesiones que agrupa (los sesion_id de sus cobros) tildadas. La presentación se resuelve por
     * la relación del paciente, así que un id ajeno no resuelve.
     */
    public function abrirEditarPresentacion(int $presentacionId): void
    {
        $presentacion = $this->paciente->presentaciones()->with('cobros')->findOrFail($presentacionId);

        $this->presentacionEditandoId = $presentacion->id;
        $this->editEstadoPresentacion = $presentacion->estado;
        $this->editPeriodoPresentacion = $presentacion->periodo?->format('Y-m') ?? '';
        $this->editSesionesPresentacion = $presentacion->cobros
            ->pluck('sesion_id')
            ->filter()
            ->unique()
            ->map(fn ($id) => (string) $id)
            ->values()
            ->all();
        $this->editSaldarCobros = false;
        $this->editSaldarFecha = now()->format('Y-m-d');
        $this->editSaldarMedio = 'transferencia';
        $this->resetValidation();
        $this->mostrarEditarPresentacion = true;
    }

    public function cerrarEditarPresentacion(): void
    {
        $this->mostrarEditarPresentacion = false;
        $this->presentacionEditandoId = null;
        $this->editSesionesPresentacion = [];
        $this->editSaldarCobros = false;
        $this->resetValidation();
    }

    /**
     * Guarda la edición de la presentación via {@see EditarPresentacion}: re-sincroniza las
     * sesiones que agrupa (para su financiador), el período y el estado. Ese paso NO mueve plata
     * (axioma 3): re-etiquetar cobros no toca el saldo.
     *
     * Efecto en cascada OPCIONAL: si el lote queda 'cobrada' y el usuario tildó el checkbox, se
     * saldan además sus cobros pendientes via {@see GestionarPresentacion::saldar()} (que baja el
     * saldo y audita, por el embudo real). Nunca es automático: sin el tilde, 'cobrada' es solo la
     * etiqueta. La presentación se resuelve por la relación del paciente: un id ajeno corta antes.
     */
    public function guardarEditarPresentacion(EditarPresentacion $accion, GestionarPresentacion $gestionar, RegistrarCobro $registrar): void
    {
        $saldar = $this->editEstadoPresentacion === 'cobrada' && $this->editSaldarCobros;

        $this->validate([
            'editPeriodoPresentacion' => ['nullable', 'date_format:Y-m'],
            'editEstadoPresentacion' => ['required', 'in:'.implode(',', Presentacion::ESTADOS)],
            'editSesionesPresentacion' => ['required', 'array', 'min:1'],
            'editSesionesPresentacion.*' => ['integer'],
            'editSaldarFecha' => [$saldar ? 'required' : 'nullable', 'date'],
            'editSaldarMedio' => [$saldar ? 'required' : 'nullable', 'in:efectivo,transferencia'],
        ], [
            'editSesionesPresentacion.required' => 'Elegí al menos una sesión.',
            'editSesionesPresentacion.min' => 'Elegí al menos una sesión.',
        ], [
            'editSaldarFecha' => 'fecha de cobro',
            'editSaldarMedio' => 'medio de cobro',
        ]);

        $presentacion = $this->paciente->presentaciones()->findOrFail($this->presentacionEditandoId);

        $sesiones = $this->paciente->sesiones()->whereIn('id', $this->editSesionesPresentacion)->get();

        $periodo = $this->editPeriodoPresentacion !== ''
            ? Carbon::parse($this->editPeriodoPresentacion.'-01')
            : null;

        $accion->ejecutar($presentacion, $periodo, $this->editEstadoPresentacion, $sesiones);

        if ($saldar) {
            $saldados = $gestionar->saldar($presentacion, $this->editSaldarMedio, $this->editSaldarFecha, $registrar);
            session()->flash('ok', $saldados > 0 ? "Presentación cobrada: {$saldados} cobro(s) saldado(s)." : 'Presentación actualizada.');
        } else {
            session()->flash('ok', 'Presentación actualizada.');
        }

        $this->cerrarEditarPresentacion();
    }

    /*
    |--------------------------------------------------------------------------
    | Emision de una factura al paciente (comprobante fiscal, D-028)
    |--------------------------------------------------------------------------
    | El eje FISCAL, gemelo del armado de presentacion pero para la parte del paciente
    | (particular / copago). Es un satelite de seguimiento: no toca la plata, solo agrupa
    | sesiones bajo un comprobante. La factura de obra social (asociada a una presentacion)
    | se cablea mas adelante.
    */

    public function abrirFactura(): void
    {
        $this->sesionesParaFactura = [];
        $this->numero_factura = '';
        $this->fecha_factura = now()->format('Y-m-d');
        $this->tipo_factura = '';
        $this->monto_factura = '';
        $this->resetValidation();
        $this->mostrarFactura = true;
    }

    /**
     * Mantiene el monto de la factura precargado con la Σ de los bloques del paciente de las
     * sesiones tildadas, en vivo mientras el usuario arma la seleccion. Es solo la precarga: el
     * campo sigue libre (si lo edita a mano, el modal avisa la divergencia pero no bloquea).
     */
    public function updatedSesionesParaFactura(): void
    {
        $this->monto_factura = (string) $this->montoBloquesPaciente($this->sesionesParaFactura);
    }

    /**
     * La Σ de los bloques del paciente (financiador null, no condonados, sin comprobante) de las
     * $sesionIds indicadas: exactamente lo que {@see EmitirFactura} etiquetaria. Sirve de precarga
     * del monto y de referencia para el aviso blando de divergencia. Pesos enteros (D-007).
     *
     * @param  array<int, mixed>  $sesionIds
     */
    private function montoBloquesPaciente(array $sesionIds): int
    {
        if ($sesionIds === []) {
            return 0;
        }

        return (int) Cobro::query()
            ->whereIn('sesion_id', $sesionIds)
            ->whereNull('financiador_id')
            ->where('estado', '!=', 'condonado')
            ->whereNull('factura_id')
            ->sum('monto');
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
     * AFIP, D-028). El monto es libre (D-028 revisado): se precarga con la Σ de los bloques y se
     * pasa lo que quede en el campo, que puede diverger. No decide plata: la factura es satelite.
     * Las sesiones se resuelven por la relacion del paciente, asi que un id ajeno no entra al
     * comprobante.
     */
    public function emitirFactura(EmitirFactura $accion): void
    {
        $datos = $this->validate([
            'sesionesParaFactura' => ['required', 'array', 'min:1'],
            'sesionesParaFactura.*' => ['integer'],
            'numero_factura' => ['nullable', 'string', 'max:100'],
            'fecha_factura' => ['required', 'date'],
            'monto_factura' => ['required', 'integer', 'min:1'],
            'tipo_factura' => ['nullable', 'string', 'max:20'],
        ], [
            'sesionesParaFactura.required' => 'Elegí al menos una sesión.',
            'sesionesParaFactura.min' => 'Elegí al menos una sesión.',
            'monto_factura.required' => 'Poné el monto de la factura.',
            'monto_factura.min' => 'El monto tiene que ser mayor a cero.',
        ], [
            'numero_factura' => 'número',
            'fecha_factura' => 'fecha',
            'monto_factura' => 'monto',
            'tipo_factura' => 'tipo',
        ]);

        $sesiones = $this->paciente->sesiones()->whereIn('id', $this->sesionesParaFactura)->get();

        $accion->ejecutar(
            $this->paciente,
            Carbon::parse($datos['fecha_factura']),
            $datos['numero_factura'] !== '' ? $datos['numero_factura'] : null,
            $sesiones,
            (int) $datos['monto_factura'],
            $datos['tipo_factura'] !== '' ? $datos['tipo_factura'] : null,
        );

        session()->flash('ok', 'Factura registrada.');
        $this->cerrarFactura();
    }

    /*
    |--------------------------------------------------------------------------
    | Emision de una factura de presentacion (lote de OS, al financiador, D-028)
    |--------------------------------------------------------------------------
    | La pata FISCAL de la obra social: se factura el lote entero al financiador desde su fila
    | en la lista de presentaciones. Gemelo de emitirFactura pero colgado del lote. Satelite: no
    | toca la plata. El monto se precarga con el total del lote y es libre.
    */

    /**
     * Abre el modal para facturar el lote $presentacionId, precargando el monto con el total de
     * la presentacion (los "rangos"). El lote se resuelve por la relacion del paciente, asi que
     * uno ajeno no entra. Si ya tiene factura, la guarda del Action igual la rechaza al emitir.
     */
    public function abrirFacturarPresentacion(int $presentacionId): void
    {
        $presentacion = $this->paciente->presentaciones()->with('cobros')->findOrFail($presentacionId);

        $this->presentacionFacturandoId = $presentacion->id;
        $this->numeroFacturaPres = '';
        $this->fechaFacturaPres = now()->format('Y-m-d');
        $this->tipoFacturaPres = '';
        $this->montoFacturaPres = (string) $presentacion->monto();
        $this->resetValidation();
    }

    public function cerrarFacturarPresentacion(): void
    {
        $this->presentacionFacturandoId = null;
        $this->resetValidation();
    }

    /**
     * Factura el lote elegido al financiador via {@see FacturarPresentacion}. numero es opcional
     * (D-028); el monto es libre y se pasa lo que quede en el campo (precargado con el total del
     * lote). No decide plata: la factura es satelite y no toca el saldo ni el estado del lote.
     */
    public function facturarPresentacion(FacturarPresentacion $accion): void
    {
        $datos = $this->validate([
            'numeroFacturaPres' => ['nullable', 'string', 'max:100'],
            'fechaFacturaPres' => ['required', 'date'],
            'montoFacturaPres' => ['required', 'integer', 'min:1'],
            'tipoFacturaPres' => ['nullable', 'string', 'max:20'],
        ], [
            'montoFacturaPres.required' => 'Poné el monto de la factura.',
            'montoFacturaPres.min' => 'El monto tiene que ser mayor a cero.',
        ], [
            'numeroFacturaPres' => 'número',
            'fechaFacturaPres' => 'fecha',
            'montoFacturaPres' => 'monto',
            'tipoFacturaPres' => 'tipo',
        ]);

        $presentacion = $this->paciente->presentaciones()->findOrFail($this->presentacionFacturandoId);

        $accion->ejecutar(
            $presentacion,
            Carbon::parse($datos['fechaFacturaPres']),
            $datos['numeroFacturaPres'] !== '' ? $datos['numeroFacturaPres'] : null,
            (int) $datos['montoFacturaPres'],
            $datos['tipoFacturaPres'] !== '' ? $datos['tipoFacturaPres'] : null,
        );

        session()->flash('ok', 'Factura de la presentación registrada.');
        $this->cerrarFacturarPresentacion();
    }

    /*
    |--------------------------------------------------------------------------
    | Ver / editar una factura del paciente (comprobante fiscal, D-028)
    |--------------------------------------------------------------------------
    | El gemelo de edicion de emitirFactura: se abre desde la fila de la tabla de facturas.
    | Deja corregir los campos fiscales y re-elegir que sesiones agrupa. Satelite: no toca la
    | plata. Las facturas de OS no entran por aca (cuelgan de su presentacion, no del paciente).
    */

    /**
     * Abre el modal "Ver factura" (solo lectura): el detalle completo de una factura del
     * paciente, sea particular o de una de sus presentaciones (D-028). El dato en si se toma
     * de la coleccion $facturas ya cargada en render() (con sus sesiones), sin query extra.
     */
    public function abrirVerFactura(int $facturaId): void
    {
        $this->facturaVerId = $facturaId;
    }

    public function cerrarVerFactura(): void
    {
        $this->facturaVerId = null;
    }

    /**
     * Abre el modal de ver/editar la factura $facturaId: precarga sus campos y tilda las sesiones
     * que agrupa (los sesion_id de sus cobros). La factura se resuelve por la relacion del paciente
     * ({@see Paciente::facturas()}), asi que una ajena —de otro paciente u otro tenant— no resuelve.
     */
    public function abrirEditarFactura(int $facturaId): void
    {
        $factura = $this->paciente->facturas()->with('cobros')->findOrFail($facturaId);

        $this->facturaEditandoId = $factura->id;
        $this->numeroFacturaEdit = $factura->numero ?? '';
        $this->fechaFacturaEdit = $factura->fecha_emision->format('Y-m-d');
        $this->tipoFacturaEdit = $factura->tipo ?? '';
        $this->montoFacturaEdit = (string) $factura->monto;
        $this->observacionesFacturaEdit = $factura->observaciones ?? '';
        $this->sesionesFacturaEdit = $factura->cobros
            ->pluck('sesion_id')
            ->filter()
            ->unique()
            ->map(fn ($id) => (string) $id)
            ->values()
            ->all();
        $this->estadoFacturaEdit = $factura->estado;
        $this->saldarFacturaEdit = false;
        $this->saldarFacturaEditFecha = now()->format('Y-m-d');
        $this->saldarFacturaEditMedio = $this->paciente->forma_pago ?? 'transferencia';
        $this->resetValidation();
    }

    public function cerrarEditarFactura(): void
    {
        $this->facturaEditandoId = null;
        $this->sesionesFacturaEdit = [];
        $this->saldarFacturaEdit = false;
        $this->resetValidation();
    }

    /**
     * Mantiene el monto precargado con la Σ de los bloques del paciente de las sesiones tildadas, en
     * vivo mientras el usuario reelige. Solo la precarga: el campo sigue libre (si lo pisa, el modal
     * avisa la divergencia, no bloquea). Reusa {@see montoBloquesPaciente()} pero contando tambien
     * los bloques ya en ESTA factura (que en la edicion todavia cuentan como suyos).
     */
    public function updatedSesionesFacturaEdit(): void
    {
        $this->montoFacturaEdit = (string) $this->montoBloquesFacturables(
            $this->sesionesFacturaEdit,
            $this->facturaEditandoId,
        );
    }

    /**
     * La Σ de los bloques del paciente (financiador null, no condonados) de las $sesionIds que estan
     * SUELTOS o ya en la factura $facturaId: exactamente lo que {@see EditarFactura} re-etiquetaria.
     * Sirve de precarga del monto y de referencia para el aviso blando. Pesos enteros (D-007).
     *
     * @param  array<int, mixed>  $sesionIds
     */
    private function montoBloquesFacturables(array $sesionIds, ?int $facturaId): int
    {
        if ($sesionIds === []) {
            return 0;
        }

        return (int) Cobro::query()
            ->whereIn('sesion_id', $sesionIds)
            ->whereNull('financiador_id')
            ->where('estado', '!=', 'condonado')
            ->where(fn ($q) => $q->whereNull('factura_id')->orWhere('factura_id', $facturaId))
            ->sum('monto');
    }

    /**
     * Guarda la edicion de la factura via {@see EditarFactura}: re-sincroniza que sesiones agrupa,
     * actualiza los campos fiscales y mueve su `estado` (creada/presentada/cobrada, D-028). El
     * monto es libre (se pasa lo que quede en el campo, precargado con la Σ de los bloques). Mover
     * el estado es solo etiqueta (axioma 2): no decide plata, la factura sigue siendo satelite.
     *
     * Efecto en cascada OPCIONAL: si el estado queda 'cobrada' y el usuario tildo el checkbox, se
     * saldan ademas sus cobros pendientes via {@see GestionarFactura::saldar()} (que baja el saldo
     * y audita, por el embudo real). Nunca es automatico: sin el tilde, 'cobrada' es solo la
     * etiqueta — mismo patron que {@see guardarEditarPresentacion()}. La factura se resuelve por la
     * relacion del paciente, asi que una ajena corta antes de tocar nada.
     */
    public function guardarEditarFactura(EditarFactura $accion, GestionarFactura $gestionar, RegistrarCobro $registrar): void
    {
        $saldar = $this->estadoFacturaEdit === 'cobrada' && $this->saldarFacturaEdit;

        $datos = $this->validate([
            'sesionesFacturaEdit' => ['required', 'array', 'min:1'],
            'sesionesFacturaEdit.*' => ['integer'],
            'numeroFacturaEdit' => ['nullable', 'string', 'max:100'],
            'fechaFacturaEdit' => ['required', 'date'],
            'montoFacturaEdit' => ['required', 'integer', 'min:1'],
            'tipoFacturaEdit' => ['nullable', 'string', 'max:20'],
            'observacionesFacturaEdit' => ['nullable', 'string', 'max:2000'],
            'estadoFacturaEdit' => ['required', 'in:'.implode(',', Factura::ESTADOS)],
            'saldarFacturaEditFecha' => [$saldar ? 'required' : 'nullable', 'date'],
            'saldarFacturaEditMedio' => [$saldar ? 'required' : 'nullable', 'in:efectivo,transferencia'],
        ], [
            'sesionesFacturaEdit.required' => 'Elegí al menos una sesión.',
            'sesionesFacturaEdit.min' => 'Elegí al menos una sesión.',
            'montoFacturaEdit.required' => 'Poné el monto de la factura.',
            'montoFacturaEdit.min' => 'El monto tiene que ser mayor a cero.',
        ], [
            'numeroFacturaEdit' => 'número',
            'fechaFacturaEdit' => 'fecha',
            'montoFacturaEdit' => 'monto',
            'tipoFacturaEdit' => 'tipo',
            'observacionesFacturaEdit' => 'observaciones',
            'estadoFacturaEdit' => 'estado',
            'saldarFacturaEditFecha' => 'fecha de cobro',
            'saldarFacturaEditMedio' => 'medio de cobro',
        ]);

        $factura = $this->paciente->facturas()->findOrFail($this->facturaEditandoId);

        $sesiones = $this->paciente->sesiones()->whereIn('id', $this->sesionesFacturaEdit)->get();

        $accion->ejecutar(
            $factura,
            Carbon::parse($datos['fechaFacturaEdit']),
            $datos['numeroFacturaEdit'] !== '' ? $datos['numeroFacturaEdit'] : null,
            $sesiones,
            (int) $datos['montoFacturaEdit'],
            $datos['tipoFacturaEdit'] !== '' ? $datos['tipoFacturaEdit'] : null,
            $datos['observacionesFacturaEdit'] !== '' ? $datos['observacionesFacturaEdit'] : null,
            $datos['estadoFacturaEdit'],
        );

        if ($saldar) {
            $saldados = $gestionar->saldar($factura, $this->saldarFacturaEditMedio, $this->saldarFacturaEditFecha, $registrar);
            session()->flash('ok', $saldados > 0 ? "Factura cobrada: {$saldados} cobro(s) saldado(s)." : 'Factura actualizada.');
        } else {
            session()->flash('ok', 'Factura actualizada.');
        }

        $this->cerrarEditarFactura();
    }

    /**
     * Elimina la factura abierta en el modal via {@see EditarFactura::borrar()}: suelta las
     * etiquetas de sus bloques (vuelven a estar facturables) y borra la fila. No mueve plata. La
     * factura se resuelve por la relacion del paciente, asi que una ajena corta antes.
     */
    public function eliminarFactura(EditarFactura $accion): void
    {
        $factura = $this->paciente->facturas()->findOrFail($this->facturaEditandoId);

        $accion->borrar($factura);

        session()->flash('ok', 'Factura eliminada. Sus sesiones vuelven a estar facturables.');
        $this->cerrarEditarFactura();
    }

    /*
    |--------------------------------------------------------------------------
    | Ver / editar una factura INSTITUCIONAL (de una presentacion, D-028)
    |--------------------------------------------------------------------------
    | Gemelo del bloque anterior pero para la factura que cuelga de una presentacion entera
    | (financiador_id + presentacion_id, via FacturarPresentacion): no etiqueta sesiones
    | propias, asi que solo edita los campos fiscales. Reusa EditarFactura con una coleccion
    | de sesiones vacia (D-028): con esa entrada el Action no re-etiqueta nada, solo actualiza
    | numero/fecha/monto/tipo/observaciones.
    */

    /**
     * Abre el modal de edicion de una factura institucional: precarga sus campos fiscales. Se
     * resuelve por la presentacion del paciente ({@see Presentacion::paciente()}), asi que una
     * ajena —de otro paciente u otro tenant— no resuelve.
     */
    public function abrirEditarFacturaPresentacion(int $facturaId): void
    {
        $factura = Factura::query()
            ->whereHas('presentacion', fn ($q) => $q->where('paciente_id', $this->paciente->id))
            ->findOrFail($facturaId);

        $this->facturaPresEditandoId = $factura->id;
        $this->numeroFacturaPresEdit = $factura->numero ?? '';
        $this->fechaFacturaPresEdit = $factura->fecha_emision->format('Y-m-d');
        $this->tipoFacturaPresEdit = $factura->tipo ?? '';
        $this->montoFacturaPresEdit = (string) $factura->monto;
        $this->observacionesFacturaPresEdit = $factura->observaciones ?? '';
        $this->resetValidation();
    }

    public function cerrarEditarFacturaPresentacion(): void
    {
        $this->facturaPresEditandoId = null;
        $this->resetValidation();
    }

    /**
     * @return array<string, array<int, string>>
     */
    protected function rulesEditarFacturaPresentacion(): array
    {
        return [
            'numeroFacturaPresEdit' => ['nullable', 'string', 'max:100'],
            'fechaFacturaPresEdit' => ['required', 'date'],
            'montoFacturaPresEdit' => ['required', 'integer', 'min:1'],
            'tipoFacturaPresEdit' => ['nullable', 'string', 'max:20'],
            'observacionesFacturaPresEdit' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * Guarda la edicion de la factura institucional via {@see EditarFactura}: coleccion de
     * sesiones vacia porque esta factura no etiqueta cobros propios (cuelga del lote entero via
     * presentacion_id) — el Action, con esa entrada, solo re-sincroniza los campos fiscales. No
     * toca la plata: la factura sigue siendo satelite. Se resuelve por la presentacion del
     * paciente, asi que una ajena corta antes de guardar nada.
     */
    public function guardarEditarFacturaPresentacion(EditarFactura $accion): void
    {
        $datos = $this->validate($this->rulesEditarFacturaPresentacion(), [], [
            'numeroFacturaPresEdit' => 'número',
            'fechaFacturaPresEdit' => 'fecha',
            'montoFacturaPresEdit' => 'monto',
            'tipoFacturaPresEdit' => 'tipo',
            'observacionesFacturaPresEdit' => 'observaciones',
        ]);

        $factura = Factura::query()
            ->whereHas('presentacion', fn ($q) => $q->where('paciente_id', $this->paciente->id))
            ->findOrFail($this->facturaPresEditandoId);

        $accion->ejecutar(
            $factura,
            Carbon::parse($datos['fechaFacturaPresEdit']),
            $datos['numeroFacturaPresEdit'] !== '' ? $datos['numeroFacturaPresEdit'] : null,
            collect(),
            (int) $datos['montoFacturaPresEdit'],
            $datos['tipoFacturaPresEdit'] !== '' ? $datos['tipoFacturaPresEdit'] : null,
            $datos['observacionesFacturaPresEdit'] !== '' ? $datos['observacionesFacturaPresEdit'] : null,
        );

        session()->flash('ok', 'Factura actualizada.');
        $this->cerrarEditarFacturaPresentacion();
    }

    /**
     * Elimina la factura institucional abierta en el modal via {@see EditarFactura::borrar()}. No
     * mueve plata: el lote (presentacion) y sus cobros institucionales siguen intactos, solo
     * pierden el comprobante. Se resuelve por la presentacion del paciente, asi que una ajena
     * corta antes.
     */
    public function eliminarFacturaPresentacion(EditarFactura $accion): void
    {
        $factura = Factura::query()
            ->whereHas('presentacion', fn ($q) => $q->where('paciente_id', $this->paciente->id))
            ->findOrFail($this->facturaPresEditandoId);

        $accion->borrar($factura);

        session()->flash('ok', 'Factura eliminada.');
        $this->cerrarEditarFacturaPresentacion();
    }

    public function render()
    {
        $cuenta = app(CuentaCorriente::class);
        $saldo = $cuenta->saldo($this->paciente);
        // El split del saldo (D-023): cuánto de esa deuda es del propio paciente y cuánto
        // está pendiente de sus instituciones. Los dos suman el saldo total.
        $deudaPaciente = $cuenta->deudaPaciente($this->paciente);
        $pendienteInstitucion = $cuenta->pendienteInstitucion($this->paciente);

        // Cada sesion con sus cobros (bloques) ya cargados, y el financiador de cada bloque
        // para nombrarlo en el sub-row sin una query por fila.
        $sesiones = $this->paciente->sesiones()->with('cobros.financiador')->get();

        $sesionesConSaldo = $sesiones->filter(fn (Sesion $s) => $s->generaSaldo())->values();

        // Cobrado/pendiente por sesion para la fila: presentacion pura sobre los cobros ya
        // cargados (with('cobros')), sin una query por fila.
        $cobradoPorSesion = [];
        $pendientePorSesion = [];
        foreach ($sesiones as $s) {
            $cobradoPorSesion[$s->id] = $this->cobradoDeSesion($s);
            $pendientePorSesion[$s->id] = $this->pendienteDeSesion($s);
        }

        $sesiones = $this->ordenar($sesiones, $cobradoPorSesion, $pendientePorSesion);

        // Presentaciones ya armadas del paciente, con su financiador, sus cobros y la sesión de
        // cada uno, para mostrar el sub-listado (sesión + monto + estado) bajo cada fila. Más
        // nuevas primero.
        $presentaciones = $this->paciente->presentaciones()
            ->with(['financiador', 'cobros.sesion', 'factura'])
            ->orderByDesc('created_at')
            ->get();

        // Los financiadores que tiene el paciente: la lista del select de armado.
        $financiadoresPresentacion = $this->financiadoresDelPaciente();

        // Elegibles para una presentación nueva: sesiones con un cobro institucional del
        // financiador ELEGIDO (no condonado) todavía sin presentación. Depende del select:
        // sin financiador elegido no hay lista (con dos financiadores, el usuario elige uno
        // y recién ahí aparecen sus sesiones y montos). $montoElegiblePorSesion lleva cuánto
        // se cobraría de cada una para ese financiador.
        $sesionesElegibles = collect();
        $montoElegiblePorSesion = [];

        if ($this->financiadorPresentacionId !== '') {
            $fid = (int) $this->financiadorPresentacionId;

            $filtroCobros = fn ($q) => $q
                ->where('financiador_id', $fid)
                ->where('estado', '!=', 'condonado')
                ->whereNull('presentacion_id');

            $sesionesElegibles = $this->paciente->sesiones()
                ->whereHas('cobros', $filtroCobros)
                ->with(['cobros' => $filtroCobros])
                ->orderBy('fecha_hora')
                ->get();

            foreach ($sesionesElegibles as $s) {
                $montoElegiblePorSesion[$s->id] = (int) $s->cobros->sum('monto');
            }
        }

        // Modal de edición: las sesiones candidatas para la presentación que se edita son las que
        // tienen un cobro del financiador del lote (no condonado) que YA está en este lote o está
        // suelto (sin presentación). Así se pueden sacar las de adentro y sumar las de afuera.
        $presentacionEditando = null;
        $sesionesEditables = collect();
        $montoEditablePorSesion = [];
        $estadoEditablePorSesion = [];

        if ($this->mostrarEditarPresentacion && $this->presentacionEditandoId !== null) {
            $presentacionEditando = $presentaciones->firstWhere('id', $this->presentacionEditandoId);

            if ($presentacionEditando !== null) {
                $fid = $presentacionEditando->financiador_id;
                $pid = $presentacionEditando->id;

                $filtroEdit = fn ($q) => $q
                    ->where('financiador_id', $fid)
                    ->where('estado', '!=', 'condonado')
                    ->where(fn ($qq) => $qq->whereNull('presentacion_id')->orWhere('presentacion_id', $pid));

                $sesionesEditables = $this->paciente->sesiones()
                    ->whereHas('cobros', $filtroEdit)
                    ->with(['cobros' => $filtroEdit])
                    ->orderBy('fecha_hora')
                    ->get();

                foreach ($sesionesEditables as $s) {
                    $montoEditablePorSesion[$s->id] = (int) $s->cobros->sum('monto');
                    // Estado del cobro institucional de la sesion: pendiente si queda algo por cobrar,
                    // cobrado si ya entro todo (los condonados los filtra $filtroEdit).
                    $estadoEditablePorSesion[$s->id] = $s->cobros->contains('estado', 'pendiente') ? 'pendiente' : 'cobrado';
                }
            }
        }

        // Facturas del paciente: las particulares (paciente_id directo, D-028) y las de sus
        // presentaciones (institucionales, colgadas via presentacion_id, D-028+FacturarPresentacion)
        // — las dos formas en que un comprobante le pertenece. Antes solo se mostraban las
        // particulares; el apartado de facturas de la ficha las junta a todas. Eager-loaded con
        // sus sesiones (cobros / presentacion.cobros) para contar y para el modal "Ver factura"
        // sin queries extra.
        $facturas = Factura::query()
            ->where(function ($q) {
                $q->where('paciente_id', $this->paciente->id)
                    ->orWhereHas('presentacion', fn ($qq) => $qq->where('paciente_id', $this->paciente->id));
            })
            ->with(['financiador', 'cobros.sesion', 'presentacion.cobros.sesion', 'presentacion.financiador'])
            ->orderByDesc('fecha_emision')
            ->orderByDesc('id')
            ->get();

        // Filtro de bloques del paciente aun sin comprobante: define que sesiones son facturables
        // y —eager-loaded en 'cobros'— cuanto se factura de cada una (el modal suma esos montos).
        $bloquesFacturables = fn ($q) => $q
            ->whereNull('financiador_id')
            ->where('estado', '!=', 'condonado')
            ->whereNull('factura_id');

        $sesionesFacturables = $this->paciente->sesiones()
            ->whereHas('cobros', $bloquesFacturables)
            ->with(['cobros' => $bloquesFacturables])
            ->orderBy('fecha_hora')
            ->get();

        // Modal de ver/editar factura: la factura que se edita y sus sesiones candidatas. Candidata
        // = sesion con un bloque del paciente (no condonado) que YA esta en esta factura o esta
        // suelto (sin comprobante), para poder sacar las de adentro y sumar las de afuera. El monto
        // por sesion (lo que se facturaria) va eager-loaded en 'cobros'.
        $facturaEditando = null;
        $sesionesFacturaEditables = collect();
        $montoFacturableEditPorSesion = [];

        if ($this->facturaEditandoId !== null) {
            $facturaEditando = $facturas->firstWhere('id', $this->facturaEditandoId);

            if ($facturaEditando !== null) {
                $fEditId = $facturaEditando->id;

                $bloquesEdit = fn ($q) => $q
                    ->whereNull('financiador_id')
                    ->where('estado', '!=', 'condonado')
                    ->where(fn ($qq) => $qq->whereNull('factura_id')->orWhere('factura_id', $fEditId));

                $sesionesFacturaEditables = $this->paciente->sesiones()
                    ->whereHas('cobros', $bloquesEdit)
                    ->with(['cobros' => $bloquesEdit])
                    ->orderBy('fecha_hora')
                    ->get();

                foreach ($sesionesFacturaEditables as $s) {
                    $montoFacturableEditPorSesion[$s->id] = (int) $s->cobros->sum('monto');
                }
            }
        }

        // La factura que muestra el modal "Ver factura" (solo lectura, ambos tipos): se busca en
        // la coleccion ya cargada (con sus sesiones), sin query extra. Null salvo modal abierto.
        $facturaViendo = $this->facturaVerId !== null
            ? $facturas->firstWhere('id', $this->facturaVerId)
            : null;

        // La factura institucional que edita su modal: misma coleccion ya cargada.
        $facturaPresEditando = $this->facturaPresEditandoId !== null
            ? $facturas->firstWhere('id', $this->facturaPresEditandoId)
            : null;

        // La sesion que muestra el modal de detalle: se busca en la coleccion ya cargada
        // (con sus cobros), sin una query extra. Null salvo que el modal este abierto en modo ver.
        $sesionDetalle = $this->mostrarSesion && ! $this->sesionModalEdit && $this->sesionModalId !== null
            ? $sesiones->firstWhere('id', $this->sesionModalId)
            : null;

        // El bloque que muestra el modal de cobro: se busca entre los cobros ya cargados de las
        // sesiones, sin una query extra. Null salvo que el modal de cobro este abierto.
        $cobroActivo = $this->mostrarCobro && $this->cobroId !== null
            ? $sesiones->flatMap->cobros->firstWhere('id', $this->cobroId)
            : null;

        // La sesion sobre cuya deuda se esta creando un bloque (modal de alta): se toma de la
        // coleccion ya cargada (con sus cobros) para que el modal muestre en vivo el "sin asignar".
        $sesionNuevoCobro = $this->mostrarNuevoCobro && $this->sesionParaCobroId !== null
            ? $sesiones->firstWhere('id', $this->sesionParaCobroId)
            : null;

        // El bloque que edita el modal de edicion (D-036): se busca entre los cobros ya cargados,
        // sin una query extra. Null salvo que el modal de edicion este abierto.
        $cobroEditando = $this->mostrarEditarCobro && $this->cobroEditandoId !== null
            ? $sesiones->flatMap->cobros->firstWhere('id', $this->cobroEditandoId)
            : null;

        // Opciones de financiador del alta de cobro: el paciente (financiador null) mas su
        // cobertura si la tiene. El modal agrega "Paciente" arriba.
        $financiadoresCobro = $this->financiadoresDelPaciente();

        // El lote que factura el modal de facturar-presentacion: se toma de la coleccion ya
        // cargada (con sus cobros y financiador), sin query extra. Null salvo modal abierto.
        $presentacionFacturando = $this->presentacionFacturandoId !== null
            ? $presentaciones->firstWhere('id', $this->presentacionFacturandoId)
            : null;

        return view('livewire.pacientes.show', [
            'paciente' => $this->paciente,
            'sesionDetalle' => $sesionDetalle,
            'cobroActivo' => $cobroActivo,
            'cobroEditando' => $cobroEditando,
            'sesionNuevoCobro' => $sesionNuevoCobro,
            'financiadoresCobro' => $financiadoresCobro,
            'saldo' => $saldo,
            'deudaPaciente' => $deudaPaciente,
            'pendienteInstitucion' => $pendienteInstitucion,
            'ultimaSesion' => $sesionesConSaldo->sortByDesc('fecha_hora')->first(),
            'frecuenciaObservada' => $this->frecuenciaObservada($sesionesConSaldo),
            'aumentos6Meses' => $this->aumentos6Meses($sesionesConSaldo),
            'sesiones' => $sesiones,
            'cobradoPorSesion' => $cobradoPorSesion,
            'pendientePorSesion' => $pendientePorSesion,
            'presentaciones' => $presentaciones,
            'financiadoresPresentacion' => $financiadoresPresentacion,
            'sesionesElegibles' => $sesionesElegibles,
            'montoElegiblePorSesion' => $montoElegiblePorSesion,
            'presentacionEditando' => $presentacionEditando,
            'sesionesEditables' => $sesionesEditables,
            'montoEditablePorSesion' => $montoEditablePorSesion,
            'estadoEditablePorSesion' => $estadoEditablePorSesion,
            'facturas' => $facturas,
            'sesionesFacturables' => $sesionesFacturables,
            'presentacionFacturando' => $presentacionFacturando,
            'facturaViendo' => $facturaViendo,
            'facturaPresEditando' => $facturaPresEditando,
            'facturaEditando' => $facturaEditando,
            'sesionesFacturaEditables' => $sesionesFacturaEditables,
            'montoFacturableEditPorSesion' => $montoFacturableEditPorSesion,
        ]);
    }
}
