<?php

namespace App\Livewire\Financiadores;

use App\Models\Financiador;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Listado de financiadores del profesional logueado. El global scope
 * (BelongsToProfesional) garantiza que solo se ven los propios; este componente
 * solo orquesta busqueda, paginado y la baja logica. No toca plata.
 */
#[Layout('components.layouts.panel')]
#[Title('Financiadores')]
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
     * Baja logica: un financiador no se borra (queda referenciado por pacientes y,
     * mas adelante, por cargos), se archiva pasando 'activo' a false. El binding
     * resuelve el modelo con el global scope aplicado, asi que no se puede archivar
     * el de otro tenant.
     */
    public function archivar(Financiador $financiador): void
    {
        $financiador->update(['activo' => false]);
    }

    public function activar(Financiador $financiador): void
    {
        $financiador->update(['activo' => true]);
    }

    public function render()
    {
        $financiadores = Financiador::query()
            ->when($this->buscar !== '', function ($query) {
                $query->where('nombre', 'like', "%{$this->buscar}%");
            })
            ->orderBy('nombre')
            ->paginate(15);

        return view('livewire.financiadores.index', compact('financiadores'));
    }
}
