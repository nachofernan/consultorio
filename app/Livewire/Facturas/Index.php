<?php

namespace App\Livewire\Facturas;

use App\Models\Cobro;
use App\Models\Factura;
use App\Models\Paciente;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * El registro de facturas emitidas (D-028): el listado único de todos los comprobantes —a
 * particular y a obra social— para que el profesional tenga de las facturas lo que ya tiene de
 * los cobros y las presentaciones. Con buscador, filtro por receptor y orden, mismo patrón que
 * {@see \App\Livewire\Presentaciones\Index}.
 *
 * El "Ver más" (modal de detalle, solo lectura, con las sesiones que cubre) vive acá.
 * EMITIR y EDITAR se hacen desde la ficha del paciente ({@see \App\Livewire\Pacientes\Show}):
 * ahí es donde se decide qué sesiones cubre un comprobante y donde el profesional ya está
 * mirando el estado de cuenta cuando corrige uno.
 *
 * Suma la bandeja "por facturar": los pacientes con solicita_factura que tienen bloques del
 * paciente todavía sin comprobante. Es el dolor que dispara el circuito: acordarse de emitir
 * para que el paciente pueda pedir su reintegro.
 */
#[Layout('components.layouts.panel')]
class Index extends Component
{
    #[Url(as: 'q')]
    public string $busqueda = '';

    /** '' = todos, 'paciente' = particular, 'financiador' = institucional. */
    #[Url]
    public string $receptor = '';

    /** '' = todos, o uno de {@see \App\Models\Factura::ESTADOS}. */
    #[Url]
    public string $estado = '';

    /** Columna por la que se ordena el listado. */
    #[Url]
    public string $orden = 'fecha_emision';

    /** Direccion del orden: 'asc' o 'desc'. */
    #[Url]
    public string $dir = 'desc';

    /** La factura cuyo detalle (sus sesiones facturadas) se está viendo en el modal. Null = cerrado. */
    public ?int $verId = null;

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
        $facturas = Factura::query()
            ->with(['paciente', 'financiador', 'cobros', 'presentacion.paciente', 'presentacion.cobros'])
            ->when($this->receptor === 'paciente', fn (Builder $q) => $q->whereNull('financiador_id'))
            ->when($this->receptor === 'financiador', fn (Builder $q) => $q->whereNotNull('financiador_id'))
            ->when($this->estado !== '', fn (Builder $q) => $q->where('estado', $this->estado))
            ->when($this->busqueda !== '', function (Builder $q) {
                $term = '%'.$this->busqueda.'%';
                $q->where(function (Builder $q) use ($term) {
                    $q->where('numero', 'like', $term)
                        ->orWhereHas('paciente', fn (Builder $q) => $q
                            ->where('nombre', 'like', $term)
                            ->orWhere('apellido', 'like', $term))
                        ->orWhereHas('financiador', fn (Builder $q) => $q->where('nombre', 'like', $term));
                });
            })
            ->orderBy($this->columnaOrden(), $this->dir === 'asc' ? 'asc' : 'desc')
            ->orderByDesc('id')
            ->get();

        $porFacturar = Paciente::query()
            ->where('solicita_factura', true)
            ->orderBy('apellido')
            ->get()
            ->map(function (Paciente $paciente) {
                // Los bloques del paciente (financiador null, no condonado) todavia sin
                // comprobante: lo que falta emitir para que pueda pedir el reintegro (D-029 Etapa 4).
                $cobros = Cobro::query()
                    ->whereIn('sesion_id', $paciente->sesiones()->select('id'))
                    ->whereNull('financiador_id')
                    ->where('estado', '!=', 'condonado')
                    ->whereNull('factura_id')
                    ->get();

                return [
                    'paciente' => $paciente,
                    'cantidad' => $cobros->pluck('sesion_id')->unique()->count(),
                    'total' => (int) $cobros->sum('monto'),
                ];
            })
            ->filter(fn (array $fila) => $fila['cantidad'] > 0)
            ->values();

        $detalle = $this->verId !== null
            ? Factura::query()
                ->with(['paciente', 'financiador', 'cobros.sesion', 'presentacion.cobros.sesion', 'presentacion.financiador', 'presentacion.paciente'])
                ->find($this->verId)
            : null;

        return view('livewire.facturas.index', [
            'facturas' => $facturas,
            'porFacturar' => $porFacturar,
            'detalle' => $detalle,
        ]);
    }

    /**
     * Traduce la columna elegida a algo que la query pueda ordenar. El receptor es una de dos
     * relaciones segun el tipo de factura (paciente o financiador): se resuelve con un COALESCE
     * de dos subconsultas correlacionadas —misma idea que {@see \App\Livewire\Presentaciones\Index},
     * pero con una sola columna para los dos casos porque acá conviven en el mismo listado—.
     *
     * @return string|\Illuminate\Contracts\Database\Query\Expression
     */
    private function columnaOrden()
    {
        return match ($this->orden) {
            'numero' => 'numero',
            'estado' => 'estado',
            'monto' => 'monto',
            'receptor' => DB::raw(
                '(select coalesce('.
                '(select apellido from pacientes where pacientes.id = facturas.paciente_id), '.
                '(select nombre from financiadores where financiadores.id = facturas.financiador_id)'.
                '))'
            ),
            default => 'fecha_emision',
        };
    }
}
