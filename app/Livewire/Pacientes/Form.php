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
 * La cobertura es el unico eje financiador de la ficha (que cobertura tiene el
 * paciente). El tipo de cobertura no se edita: se deriva de la cobertura elegida.
 */
#[Layout('components.layouts.panel')]
class Form extends Component
{
    public ?Paciente $paciente = null;

    public string $nombre = '';

    public string $apellido = '';

    public string $fecha_nacimiento = '';

    public string $dni = '';

    public string $telefono = '';

    public string $email = '';

    public string $cobertura_financiador_id = '';

    public string $estado = 'activo';

    public string $frecuencia_atencion = '';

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
            $this->fecha_nacimiento = $paciente->fecha_nacimiento?->format('Y-m-d') ?? '';
            $this->dni = $paciente->dni ?? '';
            $this->telefono = $paciente->telefono ?? '';
            $this->email = $paciente->email ?? '';
            $this->cobertura_financiador_id = (string) ($paciente->cobertura_financiador_id ?? '');
            $this->estado = $paciente->estado;
            $this->frecuencia_atencion = $paciente->frecuencia_atencion ?? '';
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
            'fecha_nacimiento' => ['nullable', 'date'],
            'dni' => ['nullable', 'string', 'max:20'],
            'telefono' => ['nullable', 'string', 'max:50'],
            'email' => ['nullable', 'email', 'max:255'],
            'cobertura_financiador_id' => ['nullable', 'exists:financiadores,id'],
            'estado' => ['required', 'in:activo,pausado,en_alta,inactivo'],
            'frecuencia_atencion' => ['nullable', 'in:semanal,dos_semanales,quincenal,mensual'],
            'forma_pago' => ['nullable', 'in:transferencia,efectivo'],
            // Es plata pero es un input directo, no un calculo: entero de pesos, no
            // negativo (D-007). Nullable: sin arancel el alta de sesion cae al ingreso
            // manual (D-018).
            'arancel' => ['nullable', 'integer', 'min:0'],
            // La parte fija que paga el paciente en prepaga. Dato de referencia de la
            // ficha: entero de pesos, no negativo. Sin logica que lo dispare desde que el
            // split real vive en los cobros (D-034).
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
            'fecha_nacimiento' => 'fecha de nacimiento',
            'dni' => 'DNI',
            'email' => 'email',
            'cobertura_financiador_id' => 'cobertura',
            'frecuencia_atencion' => 'frecuencia de atención',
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
        foreach (['fecha_nacimiento', 'dni', 'telefono', 'email', 'cobertura_financiador_id', 'frecuencia_atencion', 'observaciones', 'forma_pago', 'arancel', 'copago', 'fecha_alta'] as $campo) {
            if ($datos[$campo] === '') {
                $datos[$campo] = null;
            }
        }

        if ($this->paciente) {
            // La Action aplica el cambio y audita los campos de seguimiento (D-013):
            // estado, frecuencia, forma de pago, cobertura, arancel y copago.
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
        // Solo los financiadores activos del profesional (global scope) para el
        // select de cobertura.
        $financiadores = Financiador::query()
            ->where('activo', true)
            ->orderBy('nombre')
            ->get();

        return view('livewire.pacientes.form', compact('financiadores'));
    }
}
