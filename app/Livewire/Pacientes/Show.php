<?php

namespace App\Livewire\Pacientes;

use App\Actions\Sesiones\ActualizarSesionAction;
use App\Actions\Sesiones\AgendarSesionesEnSerie;
use App\Models\Paciente;
use App\Models\Pago;
use App\Models\Sesion;
use App\Services\CuentaCorriente;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Livewire\Attributes\Layout;
use Livewire\Component;
use RuntimeException;

/**
 * Ficha de un paciente: estado de cuenta y alta rapida de sesiones/pagos. Este
 * componente no calcula cuanto debe el paciente -eso es CuentaCorriente::saldo()-
 * solo orquesta la carga de sesiones/pagos y presenta lo que ya existe. Los
 * "resumenes" (ultima sesion, frecuencia observada, variacion de valor) son
 * lecturas de presentacion sobre datos ya guardados, no logica de negocio nueva.
 */
#[Layout('components.layouts.panel')]
class Show extends Component
{
    public Paciente $paciente;

    // --- Alta de sesion ---
    public string $fecha_hora_sesion = '';

    public string $estado_sesion = 'realizada';

    public string $valor_snapshot = '';

    public string $duracion_sesion = '';

    public string $observaciones_sesion = '';

    // --- Edicion inline del valor de una sesion ya cargada ---
    public ?int $sesionEditandoValor = null;

    public string $valorEditado = '';

    // --- Select de "cambiar estado" por fila de la tabla de sesiones ---
    public array $estadoSeleccionado = [];

    // --- Alta de pago ---
    public string $monto_pago = '';

    public string $fecha_pago = '';

    public string $medio_pago = 'efectivo';

    public string $sesion_id_pago = '';

    public string $observaciones_pago = '';

    // --- Asociar anticipo existente a una sesion (por fila de la tabla de pagos) ---
    public array $sesionParaAnticipo = [];

    public function mount(Paciente $paciente): void
    {
        $this->paciente = $paciente;
        $this->fecha_hora_sesion = now()->format('Y-m-d\TH:i');
        $this->fecha_pago = now()->format('Y-m-d');
        $this->duracion_sesion = (string) $paciente->duracion_sesion_min;

        // Prefillea con el arancel vigente del paciente (D-018 Bloque A), no con la
        // ultima sesion: es la fuente unica del "valor vigente" del axioma 5.
        if ($paciente->valorVigente() !== null) {
            $this->valor_snapshot = (string) $paciente->valorVigente();
        }

        $ultimoPago = $paciente->pagos()->orderByDesc('fecha')->first();
        if ($ultimoPago !== null) {
            $this->medio_pago = $ultimoPago->medio_pago;
        } elseif ($paciente->forma_pago !== null) {
            $this->medio_pago = $paciente->forma_pago;
        } else {
            $this->medio_pago = 'transferencia';
        }

        $this->preseleccionarSesionPendiente();
    }

    /**
     * Preselecciona en sesion_id_pago la sesion no paga mas antigua (la que tiene
     * valor_snapshot > lo ya pagado), y prefillea monto_pago con su pendiente via
     * pendienteDeSesion(). Si no hay ninguna sesion con pendiente, deja el select en
     * "Sin asociar (anticipo)" como estaba. Presentacion pura: no decide cuanto debe
     * el paciente, solo sugiere donde imputar el proximo pago.
     */
    protected function preseleccionarSesionPendiente(): void
    {
        $sesionPendiente = $this->sesionPendienteMasAntigua();

        if ($sesionPendiente === null) {
            return;
        }

        $this->sesion_id_pago = (string) $sesionPendiente->id;
        $this->monto_pago = (string) $this->pendienteDeSesion($sesionPendiente);
    }

    /**
     * La sesion "no paga" mas antigua del paciente (valor_snapshot > lo ya pagado),
     * por fecha_hora ascendente. Null si el paciente esta al dia o no tiene sesiones
     * que generen saldo. Usado tanto para preseleccionar sesion_id_pago como para
     * default del select "Asociar" de cada anticipo en la tabla de pagos.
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
     * Cuanto falta pagar de una sesion: su valor_snapshot menos lo ya pagado
     * (pagos.monto asociados a esa sesion). Extraido de updatedSesionIdPago() para
     * reusarlo tambien al preseleccionar la sesion por defecto (mount() y
     * guardarPago()). Presentacion pura sobre datos ya guardados; no es
     * CuentaCorriente ni decide el saldo del paciente.
     *
     * Una sesion que no genera saldo no debe nada aunque tenga un numero cargado
     * (D-019: un turno futuro puede llevar el override de su previsto). El pendiente
     * sigue la misma regla que el saldo —el estado, axioma 6—, no la presencia del valor.
     */
    protected function pendienteDeSesion(Sesion $sesion): int
    {
        if (! $sesion->generaSaldo() || $sesion->valor_snapshot === null) {
            return 0;
        }

        $yaPagado = (int) $sesion->pagos()->sum('monto');

        return max(0, (int) $sesion->valor_snapshot - $yaPagado);
    }

    /**
     * @return array<string, array<int, string>>
     */
    protected function rulesSesion(): array
    {
        $requiereValor = in_array($this->estado_sesion, Sesion::ESTADOS_CON_SALDO, true);

        return [
            'fecha_hora_sesion' => ['required', 'date'],
            'estado_sesion' => ['required', 'in:'.implode(',', Sesion::ESTADOS)],
            'valor_snapshot' => [$requiereValor ? 'required' : 'nullable', 'integer', 'min:0'],
            'duracion_sesion' => ['required', 'integer', 'min:5', 'max:600'],
            'observaciones_sesion' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * Carga una sesion del paciente a traves del camino unico de creacion (D-018):
     * delega en {@see AgendarSesionesEnSerie} como una serie de largo 1 con el estado
     * elegido. No decide si genera saldo ni con que valor lo congela: eso lo resuelve el
     * Action segun el estado (Sesion::ESTADOS_CON_SALDO, axioma 6) usando el valor tipeado
     * si viene o el arancel del paciente si no. La duracion la tipea el usuario en el
     * formulario (Bloque D), con default la duracion_sesion_min del paciente. La
     * validacion del borde sigue exigiendo valor cuando el estado genera saldo.
     */
    public function guardarSesion(AgendarSesionesEnSerie $agendar): void
    {
        $datos = $this->validate($this->rulesSesion(), [], [
            'fecha_hora_sesion' => 'fecha y hora',
            'estado_sesion' => 'estado',
            'valor_snapshot' => 'valor',
            'duracion_sesion' => 'duración',
            'observaciones_sesion' => 'observaciones',
        ]);

        $sesion = $agendar->ejecutar(
            paciente: $this->paciente,
            inicio: Carbon::parse($datos['fecha_hora_sesion']),
            duracionMinutos: (int) $datos['duracion_sesion'],
            frecuencia: 'semanal',
            cantidad: 1,
            estado: $datos['estado_sesion'],
            valor: $datos['valor_snapshot'] !== '' ? (int) $datos['valor_snapshot'] : null,
            observaciones: $datos['observaciones_sesion'] !== '' ? $datos['observaciones_sesion'] : null,
        )->first();

        $duracionPrevia = $datos['duracion_sesion'];

        $this->reset(['fecha_hora_sesion', 'estado_sesion', 'valor_snapshot', 'observaciones_sesion']);
        $this->fecha_hora_sesion = now()->format('Y-m-d\TH:i');
        $this->estado_sesion = 'realizada';
        $this->duracion_sesion = $duracionPrevia;
        // Recien cargada la sesion pasa a ser "la ultima": prefillear con su
        // valor para no reescribir el numero al cargar varias seguidas.
        if ($sesion->valor_snapshot !== null) {
            $this->valor_snapshot = (string) $sesion->valor_snapshot;
        }

        session()->flash('ok', 'Sesión cargada.');
    }

    /**
     * Prefillea monto_pago con el saldo pendiente de la sesion elegida (valor_snapshot
     * menos lo ya pagado de esa sesion). Es solo una sugerencia inicial: el usuario
     * puede editarla a mano (ej. pagar de menos). Presentacion pura, no recalcula
     * saldo del paciente ni toca CuentaCorriente.
     */
    public function updatedSesionIdPago(string $value): void
    {
        if ($value === '') {
            $this->monto_pago = '';

            return;
        }

        $sesion = $this->paciente->sesiones()->find($value);
        if ($sesion === null || $sesion->valor_snapshot === null) {
            $this->monto_pago = '';

            return;
        }

        $this->monto_pago = (string) $this->pendienteDeSesion($sesion);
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
            'sesion_id_pago' => ['nullable', 'exists:sesiones,id'],
            'observaciones_pago' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * Registra un pago del paciente. sesion_id_pago vacio = anticipo (D-014): no
     * asume que todo pago se imputa a una sesion.
     */
    public function guardarPago(): void
    {
        $datos = $this->validate($this->rulesPago(), [], [
            'monto_pago' => 'monto',
            'fecha_pago' => 'fecha',
            'medio_pago' => 'medio de pago',
            'sesion_id_pago' => 'sesión',
            'observaciones_pago' => 'observaciones',
        ]);

        if ($datos['sesion_id_pago'] !== '' && $datos['sesion_id_pago'] !== null) {
            // Que la sesion elegida sea del propio paciente (y por lo tanto del
            // mismo tenant, via el global scope de Sesion).
            $this->paciente->sesiones()->findOrFail($datos['sesion_id_pago']);
        }

        $this->paciente->pagos()->create([
            'sesion_id' => $datos['sesion_id_pago'] !== '' ? $datos['sesion_id_pago'] : null,
            'monto' => $datos['monto_pago'],
            'fecha' => $datos['fecha_pago'],
            'medio_pago' => $datos['medio_pago'],
            'observaciones' => $datos['observaciones_pago'] !== '' ? $datos['observaciones_pago'] : null,
        ]);

        $medioPagoPrevio = $this->medio_pago;

        $this->reset(['monto_pago', 'fecha_pago', 'medio_pago', 'sesion_id_pago', 'observaciones_pago']);
        $this->fecha_pago = now()->format('Y-m-d');
        $this->medio_pago = $medioPagoPrevio;
        $this->preseleccionarSesionPendiente();

        session()->flash('ok', 'Pago registrado.');
    }

    /**
     * Asocia un anticipo (pago sin sesion_id) a una sesion existente del paciente.
     * Es un cambio puramente de agrupacion visual: la formula de saldo suma
     * pagos.monto tenga o no sesion_id, asi que esto no altera ningun total (ver
     * D-014 y el comentario de CuentaCorriente::saldo()).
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

    /**
     * Cambia el estado de una sesion (D-018 Bloque D): delega de lleno en
     * {@see ActualizarSesionAction::cambiarEstado()}, que decide si corresponde congelar
     * el arancel (solo si la sesion todavia no tenia valor) y deja la auditoria. Este
     * componente no recalcula nada: el saldo mostrado sale de CuentaCorriente en render().
     * El nuevo estado viaja en $estadoSeleccionado[$sesionId] (el select de la fila).
     */
    public function cambiarEstadoSesion(int $sesionId, ActualizarSesionAction $accion): void
    {
        $nuevoEstado = $this->estadoSeleccionado[$sesionId] ?? null;

        // Validacion del borde: el select solo ofrece Sesion::ESTADOS, pero el valor llega
        // del cliente y termina en una columna que decide si la sesion cobra (axioma 6).
        if (! in_array($nuevoEstado, Sesion::ESTADOS, true)) {
            return;
        }

        $sesion = $this->paciente->sesiones()->findOrFail($sesionId);

        $accion->cambiarEstado($sesion, $nuevoEstado);

        session()->flash('ok', 'Estado de la sesión actualizado.');
    }

    /**
     * Abre la edicion inline del valor de una fila de la tabla de sesiones. Se prefillea
     * con el previsto ({@see Sesion::valorPrevisto()}), no con valor_snapshot: en un turno
     * que todavia no congelo, el numero que el usuario ve en pantalla es el arancel
     * derivado, y es desde ese numero desde donde quiere corregir (D-019).
     */
    public function editarValorSesion(int $sesionId): void
    {
        $sesion = $this->paciente->sesiones()->findOrFail($sesionId);

        $this->sesionEditandoValor = $sesionId;
        $this->valorEditado = $sesion->valorPrevisto() !== null ? (string) $sesion->valorPrevisto() : '';
        $this->resetErrorBag('valorEditado');
    }

    public function cancelarEdicionValorSesion(): void
    {
        $this->sesionEditandoValor = null;
        $this->valorEditado = '';
        $this->resetErrorBag('valorEditado');
    }

    /**
     * Corrige el valor_snapshot de una sesion ya cargada (D-018 Bloque D): delega de
     * lleno en {@see ActualizarSesionAction::corregirValor()}, que mueve el saldo y deja
     * la auditoria del par anterior/nuevo. Este componente solo colecta el numero tipeado
     * y cierra el modo edicion.
     */
    public function guardarValorSesion(int $sesionId, ActualizarSesionAction $accion): void
    {
        $this->validate([
            'valorEditado' => ['required', 'integer', 'min:0'],
        ], [], [
            'valorEditado' => 'valor',
        ]);

        $sesion = $this->paciente->sesiones()->findOrFail($sesionId);

        $accion->corregirValor($sesion, (int) $this->valorEditado);

        $this->cancelarEdicionValorSesion();

        session()->flash('ok', 'Valor corregido.');
    }

    /**
     * Borra una sesion (D-018 Bloque D). {@see ActualizarSesionAction::borrar()} bloquea
     * el borrado tirando RuntimeException si la sesion tiene pagos asociados: se atrapa
     * aca y se muestra como error, sin reventar la pantalla.
     */
    public function borrarSesion(int $sesionId, ActualizarSesionAction $accion): void
    {
        $sesion = $this->paciente->sesiones()->findOrFail($sesionId);

        try {
            $accion->borrar($sesion);
            session()->flash('ok', 'Sesión borrada.');
        } catch (RuntimeException $e) {
            session()->flash('error', $e->getMessage());
        }
    }

    /**
     * Frecuencia observada: promedio de dias entre sesiones consecutivas que
     * generan saldo. Es una lectura de presentacion (no una regla de negocio):
     * no decide nada de plata, solo resume un patron para mostrarlo en pantalla.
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
     * Variacion del valor de sesion en los ultimos 6 meses: compara el
     * valor_snapshot mas antiguo contra el mas reciente dentro de la ventana.
     * Presentacion pura sobre valores ya congelados (axioma 5); no recalcula ni
     * reinterpreta esos valores.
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

    public function render()
    {
        $saldo = app(CuentaCorriente::class)->saldo($this->paciente);

        $sesiones = $this->paciente->sesiones()->orderByDesc('fecha_hora')->get();
        $pagos = $this->paciente->pagos()->with('sesion')->orderByDesc('fecha')->get();

        $sesionesConSaldo = $sesiones->filter(fn (Sesion $s) => $s->generaSaldo())->values();

        $ultimaSesion = $sesionesConSaldo->sortByDesc('fecha_hora')->first();
        $frecuenciaObservada = $this->frecuenciaObservada($sesionesConSaldo);
        $aumentos6Meses = $this->aumentos6Meses($sesionesConSaldo);

        // Default del select "Asociar" de cada anticipo: la misma sesion no paga
        // mas antigua que se sugiere en el formulario de registrar pago. Solo si
        // la fila todavia no tiene una eleccion propia (no pisa lo que el usuario
        // ya haya tocado).
        $sesionPendiente = $this->sesionPendienteMasAntigua();
        if ($sesionPendiente !== null) {
            foreach ($pagos as $p) {
                if ($p->sesion_id === null && ! array_key_exists($p->id, $this->sesionParaAnticipo)) {
                    $this->sesionParaAnticipo[$p->id] = (string) $sesionPendiente->id;
                }
            }
        }

        // Default del select "cambiar estado" de cada fila: el estado actual de la
        // sesion, para no mostrar el select vacio ni pisar una eleccion en curso del
        // usuario (mismo criterio que sesionParaAnticipo arriba).
        foreach ($sesiones as $s) {
            if (! array_key_exists($s->id, $this->estadoSeleccionado)) {
                $this->estadoSeleccionado[$s->id] = $s->estado;
            }
        }

        // Pagado/pendiente por sesion para la fila de la tabla (D-018 Bloque D):
        // presentacion pura sobre pagos ya guardados, via pendienteDeSesion() existente.
        $pagadoPorSesion = [];
        $pendientePorSesion = [];
        foreach ($sesiones as $s) {
            $pagadoPorSesion[$s->id] = (int) $s->pagos()->sum('monto');
            $pendientePorSesion[$s->id] = $this->pendienteDeSesion($s);
        }

        $ultimoMontoPagado = $this->paciente->pagos()->orderByDesc('fecha')->first()?->monto;

        return view('livewire.pacientes.show', [
            'paciente' => $this->paciente,
            'saldo' => $saldo,
            'ultimaSesion' => $ultimaSesion,
            'frecuenciaObservada' => $frecuenciaObservada,
            'aumentos6Meses' => $aumentos6Meses,
            'sesiones' => $sesiones,
            'pagos' => $pagos,
            'pagadoPorSesion' => $pagadoPorSesion,
            'pendientePorSesion' => $pendientePorSesion,
            'ultimoMontoPagado' => $ultimoMontoPagado,
        ]);
    }
}
