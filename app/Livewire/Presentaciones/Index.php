<?php

namespace App\Livewire\Presentaciones;

use App\Models\Financiador;
use App\Models\Paciente;
use App\Models\Presentacion;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * El visualizador de presentaciones: el listado unico de todos los lotes que se le presentaron
 * a las obras sociales / prestadores, de todos los pacientes. Es la pestaña que antes era el
 * reporte de obra social, ahora reducida a lo esencial: una tabla con buscador y filtros.
 *
 * Solo lectura. Armar, editar y mover el estado de una presentacion se hace desde la ficha del
 * paciente. No toca la plata: el monto de cada lote se deriva de los cobros que agrupa
 * ({@see Presentacion::monto()}); aca se muestra la misma Σ via withSum, sin recalcular nada.
 */
#[Layout('components.layouts.panel')]
class Index extends Component
{
    #[Url(as: 'q')]
    public string $busqueda = '';

    #[Url]
    public string $estado = '';

    /** La presentacion cuyo detalle (sus sesiones) se está viendo en el modal. Null = cerrado. */
    public ?int $verId = null;

    /** Columna por la que se ordena el listado. */
    #[Url]
    public string $orden = 'created_at';

    /** Direccion del orden: 'asc' o 'desc'. */
    #[Url]
    public string $dir = 'desc';

    /**
     * Ordena por una columna. Si ya se ordenaba por ella, invierte la direccion; si es una
     * columna nueva, arranca descendente.
     */
    public function ordenarPor(string $campo): void
    {
        if ($this->orden === $campo) {
            $this->dir = $this->dir === 'asc' ? 'desc' : 'asc';
        } else {
            $this->orden = $campo;
            $this->dir = 'desc';
        }
    }

    public function verDetalle(int $id): void
    {
        $this->verId = $id;
    }

    public function cerrarDetalle(): void
    {
        $this->verId = null;
    }

    public function render()
    {
        $presentaciones = Presentacion::query()
            ->with(['paciente', 'financiador', 'factura'])
            ->withSum('cobros', 'monto')
            ->when($this->estado !== '', fn (Builder $q) => $q->where('estado', $this->estado))
            ->when($this->busqueda !== '', function (Builder $q) {
                $term = '%'.$this->busqueda.'%';
                $q->where(function (Builder $q) use ($term) {
                    $q->whereHas('paciente', fn (Builder $q) => $q
                        ->where('nombre', 'like', $term)
                        ->orWhere('apellido', 'like', $term))
                        ->orWhereHas('financiador', fn (Builder $q) => $q->where('nombre', 'like', $term));
                });
            })
            ->orderBy($this->columnaOrden(), $this->dir === 'asc' ? 'asc' : 'desc')
            ->orderByDesc('id')
            ->get();

        $detalle = $this->verId !== null
            ? Presentacion::query()->with(['paciente', 'financiador', 'cobros.sesion'])->find($this->verId)
            : null;

        return view('livewire.presentaciones.index', [
            'presentaciones' => $presentaciones,
            'detalle' => $detalle,
        ]);
    }

    /**
     * Traduce la columna elegida a algo que la query pueda ordenar. Paciente y financiador son
     * relaciones: se ordenan con una subconsulta correlacionada (sin joins que rompan el withSum).
     * El monto usa el alias del withSum('cobros', 'monto').
     *
     * @return string|\Illuminate\Contracts\Database\Query\Builder
     */
    private function columnaOrden()
    {
        return match ($this->orden) {
            'periodo' => 'periodo',
            'estado' => 'estado',
            'monto' => 'cobros_sum_monto',
            'paciente' => Paciente::select('apellido')->whereColumn('pacientes.id', 'presentaciones.paciente_id'),
            'financiador' => Financiador::select('nombre')->whereColumn('financiadores.id', 'presentaciones.financiador_id'),
            default => 'created_at',
        };
    }
}
