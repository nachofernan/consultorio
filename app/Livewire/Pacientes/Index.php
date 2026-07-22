<?php

namespace App\Livewire\Pacientes;

use App\Models\Paciente;
use App\Services\CuentaCorriente;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Listado de pacientes del profesional logueado. El global scope
 * (BelongsToProfesional) garantiza que solo se ven los propios; este componente
 * solo orquesta busqueda, paginado y la baja logica. No decide nada de plata.
 */
#[Layout('components.layouts.panel')]
#[Title('Pacientes')]
class Index extends Component
{
    use WithPagination;

    #[Url(as: 'q')]
    public string $buscar = '';

    public function updatingBuscar(): void
    {
        $this->resetPage();
    }

    /**
     * Baja logica: un paciente no se borra (acumula historia de cobros), se
     * archiva pasando su estado a 'inactivo'. El binding resuelve el modelo con
     * el global scope aplicado, asi que no se puede archivar el de otro tenant.
     */
    public function archivar(Paciente $paciente): void
    {
        $paciente->update(['estado' => 'inactivo']);
    }

    public function activar(Paciente $paciente): void
    {
        $paciente->update(['estado' => 'activo']);
    }

    public function render()
    {
        $pacientes = Paciente::query()
            ->with('coberturaFinanciador')
            ->when($this->buscar !== '', function ($query) {
                $query->where(function ($q) {
                    $q->where('nombre', 'like', "%{$this->buscar}%")
                        ->orWhere('apellido', 'like', "%{$this->buscar}%");
                });
            })
            ->orderBy('apellido')
            ->orderBy('nombre')
            ->paginate(15);

        // Saldo por paciente para la columna del listado. No es una tabla
        // agregada: son ~32 pacientes por pagina, el mismo criterio que ya
        // usa CuentaCorriente::saldo() de recalcular on-the-fly.
        $cuentaCorriente = app(CuentaCorriente::class);
        $saldos = [];
        foreach ($pacientes as $paciente) {
            $saldos[$paciente->id] = $cuentaCorriente->saldo($paciente);
        }

        return view('livewire.pacientes.index', compact('pacientes', 'saldos'));
    }
}
