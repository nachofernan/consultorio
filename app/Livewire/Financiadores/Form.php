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

    public string $esquema_pago = '';

    public ?int $plazo_dias = null;

    public ?int $dia_limite_presentacion = null;

    public string $observaciones = '';

    public bool $activo = true;

    public function mount(?Financiador $financiador = null): void
    {
        if ($financiador && $financiador->exists) {
            $this->financiador = $financiador;
            $this->nombre = $financiador->nombre;
            $this->tipo = $financiador->tipo;
            $this->esquema_pago = $financiador->esquema_pago ?? '';
            $this->plazo_dias = $financiador->plazo_dias;
            $this->dia_limite_presentacion = $financiador->dia_limite_presentacion;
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
            'esquema_pago' => ['nullable', 'in:'.implode(',', Financiador::ESQUEMAS)],
            // El plazo en dias solo tiene sentido con esquema 'dias_fijos'; ahi es
            // obligatorio (sin plazo no hay proyeccion). 'mes_vencido' lo ignora.
            'plazo_dias' => ['nullable', 'integer', 'min:1', 'max:365', 'required_if:esquema_pago,dias_fijos'],
            'dia_limite_presentacion' => ['nullable', 'integer', 'between:1,31'],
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

        if ($datos['esquema_pago'] === '') {
            $datos['esquema_pago'] = null;
        }

        // 'mes_vencido' no usa plazo_dias: se limpia para no dejar un dato colgado que
        // el calculador ignoraria igual. Sin esquema, no hay nada de plazos.
        if ($datos['esquema_pago'] !== 'dias_fijos') {
            $datos['plazo_dias'] = null;
        }

        if ($datos['esquema_pago'] === null) {
            $datos['dia_limite_presentacion'] = null;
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
