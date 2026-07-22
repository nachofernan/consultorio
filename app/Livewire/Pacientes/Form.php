<?php

namespace App\Livewire\Pacientes;

use App\Actions\Pacientes\ActualizarPacienteAction;
use App\Models\Paciente;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Alta y edicion de la ficha del paciente. Un mismo componente cubre los dos
 * casos: si recibe un Paciente (ruta de edicion) precarga sus campos; si no,
 * es un alta. El profesional_id no se toca aca — lo autocompleta el trait
 * BelongsToProfesional al crear.
 *
 * En el circuito chico la modalidad es siempre 'particular' (D-011); no se
 * ofrece como campo editable hasta que existan los financiadores.
 */
#[Layout('components.layouts.panel')]
class Form extends Component
{
    public ?Paciente $paciente = null;

    public string $nombre = '';

    public string $apellido = '';

    public string $telefono = '';

    public string $email = '';

    public string $estado = 'activo';

    public string $forma_pago = '';

    public bool $solicita_factura = false;

    public string $observaciones = '';

    public string $fecha_alta = '';

    public function mount(?Paciente $paciente = null): void
    {
        if ($paciente && $paciente->exists) {
            $this->paciente = $paciente;
            $this->nombre = $paciente->nombre;
            $this->apellido = $paciente->apellido;
            $this->telefono = $paciente->telefono ?? '';
            $this->email = $paciente->email ?? '';
            $this->estado = $paciente->estado;
            $this->forma_pago = $paciente->forma_pago ?? '';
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
            'estado' => ['required', 'in:activo,pausado,en_alta,inactivo'],
            'forma_pago' => ['nullable', 'in:transferencia,efectivo'],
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
            'forma_pago' => 'forma de pago',
            'fecha_alta' => 'fecha de alta',
        ];
    }

    public function save()
    {
        $datos = $this->validate();

        // Los opcionales vacios se guardan como null, no como cadena vacia.
        foreach (['telefono', 'email', 'forma_pago', 'observaciones', 'fecha_alta'] as $campo) {
            if ($datos[$campo] === '') {
                $datos[$campo] = null;
            }
        }

        if ($this->paciente) {
            // La Action aplica el cambio y audita los campos de seguimiento (D-013).
            app(ActualizarPacienteAction::class)->ejecutar($this->paciente, $datos);
            session()->flash('ok', 'Paciente actualizado.');
        } else {
            // tipo_cobertura queda en su default 'particular' (D-011).
            Paciente::create($datos);
            session()->flash('ok', 'Paciente creado.');
        }

        return redirect()->route('pacientes.index');
    }

    public function render()
    {
        return view('livewire.pacientes.form');
    }
}
