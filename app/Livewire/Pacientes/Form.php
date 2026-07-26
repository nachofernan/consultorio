<?php

namespace App\Livewire\Pacientes;

use App\Actions\Pacientes\ActualizarPacienteAction;
use App\Models\Financiador;
use App\Models\Paciente;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Alta y edicion de la ficha del paciente. Un mismo componente cubre los dos
 * casos: si recibe un Paciente (ruta de edicion) precarga sus campos; si no,
 * es un alta. El profesional_id no se toca aca — lo autocompleta el trait
 * BelongsToProfesional al crear.
 *
 * La cobertura (que tiene) y el pagador habitual (quien le paga; vacio =
 * particular) son dos ejes independientes que pueden no coincidir. El tipo de
 * cobertura no se edita: se deriva de la cobertura elegida.
 */
#[Layout('components.layouts.panel')]
class Form extends Component
{
    public ?Paciente $paciente = null;

    public string $nombre = '';

    public string $apellido = '';

    public string $telefono = '';

    public string $email = '';

    public string $cobertura_financiador_id = '';

    public string $pagador_financiador_id = '';

    public string $estado = 'activo';

    public string $forma_pago = '';

    public string $arancel = '';

    public string $copago = '';

    public bool $solicita_factura = false;

    public string $observaciones = '';

    public string $fecha_alta = '';

    /**
     * A donde volver al guardar. 'ficha' = a la ficha del paciente que se estaba mirando;
     * cualquier otra cosa = al listado. Viaja como query param desde el link que abrio el
     * formulario: entrar a definir el arancel desde la ficha y aterrizar en el listado
     * general es perder el hilo de lo que se estaba haciendo (D-021).
     */
    #[Url]
    public string $volver = '';

    public function mount(?Paciente $paciente = null): void
    {
        if ($paciente && $paciente->exists) {
            $this->paciente = $paciente;
            $this->nombre = $paciente->nombre;
            $this->apellido = $paciente->apellido;
            $this->telefono = $paciente->telefono ?? '';
            $this->email = $paciente->email ?? '';
            $this->cobertura_financiador_id = (string) ($paciente->cobertura_financiador_id ?? '');
            $this->pagador_financiador_id = (string) ($paciente->pagador_financiador_id ?? '');
            $this->estado = $paciente->estado;
            $this->forma_pago = $paciente->forma_pago ?? '';
            $this->arancel = (string) ($paciente->arancel ?? '');
            $this->copago = (string) ($paciente->copago ?? '');
            $this->solicita_factura = $paciente->solicita_factura;
            $this->observaciones = $paciente->observaciones ?? '';
            $this->fecha_alta = $paciente->fecha_alta?->format('Y-m-d') ?? '';
        }
    }

    /**
     * @return array<string, array<int, string>>
     */
    protected function rules(): array
    {
        return [
            'nombre' => ['required', 'string', 'max:255'],
            'apellido' => ['required', 'string', 'max:255'],
            'telefono' => ['nullable', 'string', 'max:50'],
            'email' => ['nullable', 'email', 'max:255'],
            'cobertura_financiador_id' => ['nullable', 'exists:financiadores,id'],
            'pagador_financiador_id' => ['nullable', 'exists:financiadores,id'],
            'estado' => ['required', 'in:activo,pausado,en_alta,inactivo'],
            'forma_pago' => ['nullable', 'in:transferencia,efectivo'],
            // Es plata pero es un input directo, no un calculo: entero de pesos, no
            // negativo (D-007). Nullable: sin arancel el alta de sesion cae al ingreso
            // manual (D-018).
            'arancel' => ['nullable', 'integer', 'min:0'],
            // La parte fija que paga el paciente en prepaga (D-023). Entero de pesos,
            // no negativo. Solo se usa si el pagador es una prepaga; en el resto queda
            // vacio. Si supera el valor de una sesion, el congelamiento lo acota.
            'copago' => ['nullable', 'integer', 'min:0'],
            'solicita_factura' => ['boolean'],
            'observaciones' => ['nullable', 'string', 'max:2000'],
            'fecha_alta' => ['nullable', 'date'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        return [
            'nombre' => 'nombre',
            'apellido' => 'apellido',
            'email' => 'email',
            'cobertura_financiador_id' => 'cobertura',
            'pagador_financiador_id' => 'pagador',
            'forma_pago' => 'forma de pago',
            'arancel' => 'arancel',
            'copago' => 'copago',
            'fecha_alta' => 'fecha de alta',
        ];
    }

    public function save()
    {
        $datos = $this->validate();

        // Los opcionales vacios se guardan como null, no como cadena vacia.
        foreach (['telefono', 'email', 'cobertura_financiador_id', 'pagador_financiador_id', 'observaciones', 'forma_pago', 'arancel', 'copago', 'fecha_alta'] as $campo) {
            if ($datos[$campo] === '') {
                $datos[$campo] = null;
            }
        }

        if ($this->paciente) {
            // La Action aplica el cambio y audita los campos de seguimiento (D-013):
            // estado, forma de pago y cobertura/pagador.
            app(ActualizarPacienteAction::class)->ejecutar($this->paciente, $datos);
            session()->flash('ok', 'Paciente actualizado.');
        } else {
            // Sin cobertura => tipo_cobertura derivado 'particular'.
            Paciente::create($datos);
            session()->flash('ok', 'Paciente creado.');
        }

        // Se vuelve de donde se vino: si el formulario se abrio desde la ficha, ahi aterriza.
        if ($this->volver === 'ficha' && $this->paciente) {
            return redirect()->route('pacientes.ficha', $this->paciente);
        }

        return redirect()->route('pacientes.index');
    }

    public function render()
    {
        // Solo los financiadores activos del profesional (global scope) para los
        // selects de cobertura y pagador.
        $financiadores = Financiador::query()
            ->where('activo', true)
            ->orderBy('nombre')
            ->get();

        return view('livewire.pacientes.form', compact('financiadores'));
    }
}
