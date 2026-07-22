<?php

namespace App\Livewire\Financiadores;

use App\Models\Financiador;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Alta y edicion de un financiador. Un mismo componente cubre los dos casos: si
 * recibe un Financiador (ruta de edicion) precarga sus campos; si no, es un alta.
 * El profesional_id no se toca aca — lo autocompleta el trait BelongsToProfesional
 * al crear. No toca plata: es catalogo (Capa 0, D-014).
 */
#[Layout('components.layouts.panel')]
class Form extends Component
{
    public ?Financiador $financiador = null;

    public string $nombre = '';

    public string $tipo = 'obra_social';

    public string $observaciones = '';

    public bool $activo = true;

    public function mount(?Financiador $financiador = null): void
    {
        if ($financiador && $financiador->exists) {
            $this->financiador = $financiador;
            $this->nombre = $financiador->nombre;
            $this->tipo = $financiador->tipo;
            $this->observaciones = $financiador->observaciones ?? '';
            $this->activo = $financiador->activo;
        }
    }

    /**
     * @return array<string, array<int, string>>
     */
    protected function rules(): array
    {
        return [
            'nombre' => ['required', 'string', 'max:255'],
            'tipo' => ['required', 'in:'.implode(',', Financiador::TIPOS)],
            'observaciones' => ['nullable', 'string', 'max:2000'],
            'activo' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        return [
            'nombre' => 'nombre',
            'tipo' => 'tipo',
        ];
    }

    public function save()
    {
        $datos = $this->validate();

        if ($datos['observaciones'] === '') {
            $datos['observaciones'] = null;
        }

        if ($this->financiador) {
            $this->financiador->update($datos);
            session()->flash('ok', 'Financiador actualizado.');
        } else {
            Financiador::create($datos);
            session()->flash('ok', 'Financiador creado.');
        }

        return redirect()->route('financiadores.index');
    }

    public function render()
    {
        return view('livewire.financiadores.form');
    }
}
