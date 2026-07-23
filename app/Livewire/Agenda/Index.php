<?php

namespace App\Livewire\Agenda;

use App\Actions\Sesiones\AgendarSesionesEnSerie;
use App\Models\Paciente;
use App\Models\Sesion;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Livewire\Attributes\Layout;
use Livewire\Component;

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

    public bool $repetir = false;

    public string $frecuencia = 'semanal';

    public int $cantidad = 4;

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
        $this->reset(['paciente_id', 'repetir', 'frecuencia']);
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
     */
    public function guardar(AgendarSesionesEnSerie $agendar): void
    {
        $datos = $this->validate($this->rules(), [], [
            'paciente_id' => 'paciente',
            'fecha' => 'fecha',
            'hora' => 'hora',
            'duracion' => 'duración',
            'frecuencia' => 'frecuencia',
            'cantidad' => 'cantidad',
        ]);

        $paciente = Paciente::findOrFail($datos['paciente_id']);
        $inicio = Carbon::parse($datos['fecha'].' '.$datos['hora']);
        $cantidad = $this->repetir ? (int) $datos['cantidad'] : 1;

        $ocurrencias = $agendar->ocurrencias($inicio, $datos['frecuencia'], $cantidad);

        $colisiones = $this->ocurrenciasSuperpuestas($ocurrencias, (int) $datos['duracion']);
        if ($colisiones->isNotEmpty()) {
            $this->addError('hora', $this->mensajeDeColision($colisiones));

            return;
        }

        $agendar->ejecutar($paciente, $inicio, (int) $datos['duracion'], $datos['frecuencia'], $cantidad);

        // Recordar la duracion habitual del paciente para la proxima alta (D-017). No se
        // audita: la duracion es logistica, no una decision de cobranza.
        if ($paciente->duracion_sesion_min !== (int) $datos['duracion']) {
            $paciente->update(['duracion_sesion_min' => (int) $datos['duracion']]);
        }

        $this->mostrarAlta = false;
        session()->flash('ok', $cantidad === 1 ? 'Turno agendado.' : "Se agendaron {$cantidad} turnos.");
    }

    /**
     * De las ocurrencias que se van a crear, cuales pisan un turno ya existente del
     * profesional. Dos turnos se superponen si uno arranca antes de que el otro termine
     * y viceversa (inicio_a < fin_b && inicio_b < fin_a). No cuentan los turnos
     * 'cancelada' ni 'reprogramada': liberaron el horario. Se traen los candidatos de la
     * ventana [primer inicio - 1 dia, ultimo fin] y se comparan en PHP con el fin
     * derivado ({@see Sesion::finEstimado()}), sin SQL dependiente del motor.
     *
     * @param  Collection<int, CarbonInterface>  $ocurrencias
     * @return Collection<int, CarbonInterface> las ocurrencias que colisionan
     */
    protected function ocurrenciasSuperpuestas(Collection $ocurrencias, int $duracion): Collection
    {
        $primerInicio = $ocurrencias->first();
        $ultimoFin = $ocurrencias->last()->copy()->addMinutes($duracion);

        $existentes = Sesion::query()
            ->whereNotIn('estado', ['cancelada', 'reprogramada'])
            ->whereBetween('fecha_hora', [$primerInicio->copy()->subDay(), $ultimoFin])
            ->get();

        return $ocurrencias->filter(function (CarbonInterface $inicio) use ($duracion, $existentes) {
            $fin = $inicio->copy()->addMinutes($duracion);

            return $existentes->contains(
                fn (Sesion $s) => $s->fecha_hora->lt($fin) && $s->finEstimado()->gt($inicio)
            );
        })->values();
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
        ]);
    }
}
