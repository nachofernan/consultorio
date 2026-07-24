<?php

namespace App\Livewire\Agenda;

use App\Actions\Sesiones\ActualizarSesionAction;
use App\Actions\Sesiones\AgendarSesionesEnSerie;
use App\Models\Paciente;
use App\Models\Sesion;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Livewire\Attributes\Layout;
use Livewire\Component;
use RuntimeException;

/**
 * Agenda liviana (D-017): vista semanal de turnos y alta de sesiones, single o en serie.
 * Este componente orquesta y muestra; no decide plata. El alta delega la creacion en
 * {@see AgendarSesionesEnSerie} (los turnos nacen 'programada', que no genera saldo,
 * axioma 6) y solo se encarga del borde: validar, evitar superposiciones y recordar la
 * duracion habitual en el paciente para ofrecerla la proxima vez.
 */
#[Layout('components.layouts.panel')]
class Index extends Component
{
    /** Lunes de la semana visible (Y-m-d). Navega de a semanas con los botones. */
    public string $inicioSemana;

    // --- Alta de turno ---
    public bool $mostrarAlta = false;

    public string $paciente_id = '';

    public string $fecha = '';

    public string $hora = '09:00';

    public int $duracion = 50;

    /**
     * Override del precio de estos turnos (D-019). Vacio = el turno no guarda valor propio
     * y su previsto se deriva del arancel vigente del paciente, asi un aumento posterior
     * llega solo a los turnos ya agendados.
     */
    public string $valor = '';

    public bool $repetir = false;

    public string $frecuencia = 'semanal';

    public int $cantidad = 4;

    // --- Edicion de un turno existente ---
    public bool $mostrarEdicion = false;

    public ?int $sesionEditandoId = null;

    public string $fecha_edicion = '';

    public string $hora_edicion = '';

    public int $duracion_edicion = 50;

    public string $estado_edicion = '';

    public string $valor_edicion = '';

    public function mount(): void
    {
        $this->inicioSemana = now()->startOfWeek()->format('Y-m-d');
        $this->fecha = now()->format('Y-m-d');
    }

    public function semanaAnterior(): void
    {
        $this->inicioSemana = Carbon::parse($this->inicioSemana)->subWeek()->format('Y-m-d');
    }

    public function semanaSiguiente(): void
    {
        $this->inicioSemana = Carbon::parse($this->inicioSemana)->addWeek()->format('Y-m-d');
    }

    public function hoy(): void
    {
        $this->inicioSemana = now()->startOfWeek()->format('Y-m-d');
    }

    /**
     * Abre el formulario de alta, opcionalmente con una fecha ya elegida (al tocar el
     * "+ Turno" de un dia del calendario). La duracion se precarga cuando se elige el
     * paciente (ver updatedPacienteId).
     */
    public function abrirAlta(?string $fecha = null): void
    {
        $this->reset(['paciente_id', 'repetir', 'frecuencia', 'valor']);
        $this->cantidad = 4;
        $this->fecha = $fecha ?? now()->format('Y-m-d');
        $this->hora = '09:00';
        $this->duracion = 50;
        $this->mostrarAlta = true;
    }

    public function cerrarAlta(): void
    {
        $this->mostrarAlta = false;
        $this->resetValidation();
    }

    /**
     * Al elegir el paciente, precarga su duracion habitual (D-017): el numero que quedo
     * de la ultima vez. Es solo el default que se ofrece; se puede pisar en el form.
     */
    public function updatedPacienteId(string $value): void
    {
        if ($value === '') {
            return;
        }

        $paciente = Paciente::find($value);
        if ($paciente !== null) {
            $this->duracion = $paciente->duracion_sesion_min;
        }
    }

    /**
     * @return array<string, array<int, string>>
     */
    protected function rules(): array
    {
        return [
            'paciente_id' => ['required', 'exists:pacientes,id'],
            'fecha' => ['required', 'date'],
            'hora' => ['required', 'date_format:H:i'],
            'duracion' => ['required', 'integer', 'min:5', 'max:600'],
            'valor' => ['nullable', 'integer', 'min:0'],
            'frecuencia' => ['required', 'in:'.implode(',', AgendarSesionesEnSerie::FRECUENCIAS)],
            'cantidad' => ['required', 'integer', 'min:1', 'max:52'],
        ];
    }

    /**
     * Da de alta el turno (o la serie). Pasos del borde: valida, arma el inicio,
     * chequea que ninguna ocurrencia se superponga con un turno ya agendado, delega la
     * creacion en el Action y recuerda la duracion en el paciente. Si "repetir" esta
     * apagado, la serie es de un solo turno (cantidad 1): el alta simple es el caso
     * degenerado del lote, no una rama aparte.
     *
     * El valor viaja opcional (D-019): vacio significa "vale lo que vale este paciente" y
     * el turno nace sin valor propio, derivando su previsto del arancel. Se manda un
     * numero solo cuando estos turnos valen algo distinto del arancel vigente.
     */
    public function guardar(AgendarSesionesEnSerie $agendar): void
    {
        $datos = $this->validate($this->rules(), [], [
            'paciente_id' => 'paciente',
            'fecha' => 'fecha',
            'hora' => 'hora',
            'duracion' => 'duración',
            'valor' => 'valor',
            'frecuencia' => 'frecuencia',
            'cantidad' => 'cantidad',
        ]);

        $paciente = Paciente::findOrFail($datos['paciente_id']);
        $inicio = Carbon::parse($datos['fecha'].' '.$datos['hora']);
        $cantidad = $this->repetir ? (int) $datos['cantidad'] : 1;

        $ocurrencias = $agendar->ocurrencias($inicio, $datos['frecuencia'], $cantidad);

        $colisiones = Sesion::ocurrenciasSuperpuestas($ocurrencias, (int) $datos['duracion']);
        if ($colisiones->isNotEmpty()) {
            $this->addError('hora', $this->mensajeDeColision($colisiones));

            return;
        }

        $agendar->ejecutar(
            $paciente,
            $inicio,
            (int) $datos['duracion'],
            $datos['frecuencia'],
            $cantidad,
            valor: $datos['valor'] !== '' && $datos['valor'] !== null ? (int) $datos['valor'] : null,
        );

        // Recordar la duracion habitual del paciente para la proxima alta (D-017). No se
        // audita: la duracion es logistica, no una decision de cobranza.
        if ($paciente->duracion_sesion_min !== (int) $datos['duracion']) {
            $paciente->update(['duracion_sesion_min' => (int) $datos['duracion']]);
        }

        $this->mostrarAlta = false;
        session()->flash('ok', $cantidad === 1 ? 'Turno agendado.' : "Se agendaron {$cantidad} turnos.");
    }

    /**
     * @param  Collection<int, CarbonInterface>  $colisiones
     */
    protected function mensajeDeColision(Collection $colisiones): string
    {
        $fechas = $colisiones->map(fn (CarbonInterface $f) => $f->format('d/m H:i'))->implode(', ');

        return $colisiones->count() === 1
            ? "Ese horario ya tiene un turno ({$fechas})."
            : "Estos turnos de la serie se superponen con otros: {$fechas}.";
    }

    /**
     * Abre el panel de edicion de un turno ya agendado (D-018 Bloque D): precarga los
     * campos con lo que la sesion tiene hoy. No decide nada de plata, solo colecta.
     */
    public function abrirEdicion(int $sesionId): void
    {
        $sesion = Sesion::findOrFail($sesionId);

        $this->sesionEditandoId = $sesion->id;
        $this->fecha_edicion = $sesion->fecha_hora->format('Y-m-d');
        $this->hora_edicion = $sesion->fecha_hora->format('H:i');
        $this->duracion_edicion = $sesion->duracion_minutos;
        $this->estado_edicion = $sesion->estado;
        // Se prefillea con el previsto, no con valor_snapshot: es el numero que el usuario
        // ve en pantalla y desde el que quiere corregir (D-019).
        $this->valor_edicion = $sesion->valorPrevisto() !== null ? (string) $sesion->valorPrevisto() : '';
        $this->resetValidation();
        $this->mostrarEdicion = true;
    }

    public function cerrarEdicion(): void
    {
        $this->mostrarEdicion = false;
        $this->sesionEditandoId = null;
        $this->resetValidation();
    }

    /**
     * @return array<string, array<int, string>>
     */
    protected function rulesEdicion(): array
    {
        return [
            'fecha_edicion' => ['required', 'date'],
            'hora_edicion' => ['required', 'date_format:H:i'],
            'duracion_edicion' => ['required', 'integer', 'min:5', 'max:600'],
            'valor_edicion' => ['nullable', 'integer', 'min:0'],
        ];
    }

    /**
     * Mueve fecha/hora y duracion de un turno (D-018 Bloque D). Es logistica de agenda,
     * no una decision de cobranza (mismo criterio que duracion_sesion_min en D-017): por
     * eso es un update() plano, sin pasar por ActualizarSesionAction y sin auditoria.
     * Valida solapamiento con {@see Sesion::ocurrenciasSuperpuestas()} excluyendose a si
     * misma para no chocar contra su propio horario actual.
     *
     * El valor SI pasa por {@see ActualizarSesionAction::corregirValor()} (auditado): es
     * precio, no logistica. Solo se toca si el numero tipeado difiere del previsto que se
     * mostraba —si coincide, el turno se deja sin valor propio para que siga derivando del
     * arancel y un aumento posterior lo alcance (D-019).
     */
    public function guardarEdicion(ActualizarSesionAction $accion): void
    {
        $datos = $this->validate($this->rulesEdicion(), [], [
            'fecha_edicion' => 'fecha',
            'hora_edicion' => 'hora',
            'duracion_edicion' => 'duración',
            'valor_edicion' => 'valor',
        ]);

        $sesion = Sesion::findOrFail($this->sesionEditandoId);
        $nuevoInicio = Carbon::parse($datos['fecha_edicion'].' '.$datos['hora_edicion']);

        $colisiones = Sesion::ocurrenciasSuperpuestas(
            collect([$nuevoInicio]),
            (int) $datos['duracion_edicion'],
            $sesion->id,
        );

        if ($colisiones->isNotEmpty()) {
            $this->addError('hora_edicion', 'Ese horario ya tiene un turno.');

            return;
        }

        $sesion->update([
            'fecha_hora' => $nuevoInicio,
            'duracion_minutos' => (int) $datos['duracion_edicion'],
        ]);

        $valorTipeado = $datos['valor_edicion'] !== '' && $datos['valor_edicion'] !== null
            ? (int) $datos['valor_edicion']
            : null;

        if ($valorTipeado !== null && $valorTipeado !== $sesion->valorPrevisto()) {
            $accion->corregirValor($sesion, $valorTipeado);
        }

        $this->mostrarEdicion = false;
        session()->flash('ok', 'Turno actualizado.');
    }

    /**
     * Cambia el estado del turno en edicion (D-018 Bloque D): delega de lleno en
     * {@see ActualizarSesionAction::cambiarEstado()}, que congela el arancel si
     * corresponde y deja la auditoria. A diferencia de mover fecha/duracion, esto SI es
     * una decision de cobranza (axioma 6).
     */
    public function cambiarEstadoEdicion(ActualizarSesionAction $accion): void
    {
        // Validacion del borde: el valor llega del cliente y decide si la sesion cobra.
        $this->validate(['estado_edicion' => ['required', 'in:'.implode(',', Sesion::ESTADOS)]], [], [
            'estado_edicion' => 'estado',
        ]);

        $sesion = Sesion::findOrFail($this->sesionEditandoId);

        $accion->cambiarEstado($sesion, $this->estado_edicion);

        $this->mostrarEdicion = false;
        session()->flash('ok', 'Estado del turno actualizado.');
    }

    /**
     * Borra el turno en edicion. {@see ActualizarSesionAction::borrar()} bloquea el
     * borrado si tiene pagos asociados; se atrapa aca y se muestra como error.
     */
    public function borrarEdicion(ActualizarSesionAction $accion): void
    {
        $sesion = Sesion::findOrFail($this->sesionEditandoId);

        try {
            $accion->borrar($sesion);
            $this->mostrarEdicion = false;
            session()->flash('ok', 'Turno borrado.');
        } catch (RuntimeException $e) {
            session()->flash('error', $e->getMessage());
        }
    }

    public function render()
    {
        $inicio = Carbon::parse($this->inicioSemana)->startOfDay();
        $fin = $inicio->copy()->addDays(7);

        $sesiones = Sesion::query()
            ->with('paciente')
            ->whereBetween('fecha_hora', [$inicio, $fin])
            ->orderBy('fecha_hora')
            ->get()
            ->groupBy(fn (Sesion $s) => $s->fecha_hora->format('Y-m-d'));

        $dias = Collection::times(7, fn (int $n) => $inicio->copy()->addDays($n - 1));

        return view('livewire.agenda.index', [
            'dias' => $dias,
            'sesionesPorDia' => $sesiones,
            'pacientes' => Paciente::query()->where('estado', '!=', 'inactivo')->orderBy('nombre')->orderBy('apellido')->get(),
            'frecuencias' => AgendarSesionesEnSerie::FRECUENCIAS,
            // El panel de edicion la usa para mostrar de quien es el turno y si su valor
            // esta fijado o derivado. La vista ya la referenciaba sin que nadie la pasara.
            'sesionEditando' => $this->sesionEditandoId !== null
                ? Sesion::with('paciente')->find($this->sesionEditandoId)
                : null,
        ]);
    }
}
