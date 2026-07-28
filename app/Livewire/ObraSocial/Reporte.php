<?php

namespace App\Livewire\ObraSocial;

use App\Actions\Presentaciones\GestionarPresentacion;
use App\Models\Presentacion;
use App\Services\ReporteObraSocial;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Layout;
use Livewire\Component;
use RuntimeException;

/**
 * El reporte "Pendiente por obra social" (README §11, D-025 paso 2d). No calcula nada
 * -eso es {@see ReporteObraSocial}, logica de dominio testeada (axioma 3)-: pide el
 * panorama al "hoy" y lo muestra agrupado por institucion con sus tres alertas.
 *
 * Ademas opera el circuito de cada lote via {@see GestionarPresentacion} -la via UNICA
 * por la que avanza el estado_gestion (axioma 3): este componente solo colecta lo que el
 * usuario tipea en el modal y llama al Action. Las guardas de orden (no presentar sin
 * facturar, no cobrar un rechazo, etc.) viven en el Action y tiran RuntimeException; se
 * atrapan aca y se muestran como error, igual que Show::borrarSesion().
 */
#[Layout('components.layouts.panel')]
class Reporte extends Component
{
    /** Id de la presentacion sobre la que se abrio un modal de gestion; null = ninguno. */
    public ?int $presentacionId = null;

    /** Que modal esta abierto: 'facturar' | 'presentar' | 'cobrar' | 'rechazar' | null. */
    public ?string $accionActiva = null;

    // --- Facturar ---
    public string $nro_factura = '';

    public string $fecha_facturacion = '';

    // --- Presentar ---
    public string $fecha_presentacion = '';

    // --- Cobrar ---
    public string $monto_cobro = '';

    public string $fecha_cobro = '';

    public string $medio_cobro = 'transferencia';

    // --- Rechazar ---
    public string $motivo_rechazo = '';

    public function abrirFacturar(int $id): void
    {
        $presentacion = Presentacion::findOrFail($id);

        $this->presentacionId = $presentacion->id;
        $this->accionActiva = 'facturar';
        $this->nro_factura = $presentacion->factura?->numero ?? '';
        $this->fecha_facturacion = now()->format('Y-m-d');
        $this->resetValidation();
    }

    public function abrirPresentar(int $id): void
    {
        $this->presentacionId = Presentacion::findOrFail($id)->id;
        $this->accionActiva = 'presentar';
        $this->fecha_presentacion = now()->format('Y-m-d');
        $this->resetValidation();
    }

    /**
     * Abre el cobro con el monto prellenado en {@see Presentacion::monto()} -lo facturado-,
     * editable: cobrar menos es un cobro parcial valido (D-025 2c), no un error.
     */
    public function abrirCobrar(int $id): void
    {
        $presentacion = Presentacion::findOrFail($id);

        $this->presentacionId = $presentacion->id;
        $this->accionActiva = 'cobrar';
        $this->monto_cobro = (string) $presentacion->monto();
        $this->fecha_cobro = now()->format('Y-m-d');
        $this->medio_cobro = 'transferencia';
        $this->resetValidation();
    }

    public function abrirRechazar(int $id): void
    {
        $this->presentacionId = Presentacion::findOrFail($id)->id;
        $this->accionActiva = 'rechazar';
        $this->motivo_rechazo = '';
        $this->resetValidation();
    }

    public function cerrarAccion(): void
    {
        $this->presentacionId = null;
        $this->accionActiva = null;
        $this->resetValidation();
    }

    public function facturar(GestionarPresentacion $accion): void
    {
        $datos = $this->validate([
            'nro_factura' => ['required', 'string', 'max:100'],
            'fecha_facturacion' => ['required', 'date'],
        ], [], [
            'nro_factura' => 'nº de factura',
            'fecha_facturacion' => 'fecha',
        ]);

        try {
            $accion->facturar(
                Presentacion::findOrFail($this->presentacionId),
                Carbon::parse($datos['fecha_facturacion']),
                $datos['nro_factura'],
            );

            session()->flash('ok', 'Presentación facturada.');
            $this->cerrarAccion();
        } catch (RuntimeException $e) {
            session()->flash('error', $e->getMessage());
        }
    }

    public function presentar(GestionarPresentacion $accion): void
    {
        $datos = $this->validate([
            'fecha_presentacion' => ['required', 'date'],
        ], [], [
            'fecha_presentacion' => 'fecha',
        ]);

        try {
            $accion->presentar(
                Presentacion::findOrFail($this->presentacionId),
                Carbon::parse($datos['fecha_presentacion']),
            );

            session()->flash('ok', 'Presentación marcada como presentada.');
            $this->cerrarAccion();
        } catch (RuntimeException $e) {
            session()->flash('error', $e->getMessage());
        }
    }

    /**
     * Unico punto de plata del componente: crea el Pago origen=financiador via
     * {@see GestionarPresentacion::registrarCobro()}. El monto lo tipea el usuario (D-025
     * 2c: puede diferir del facturado, cobro parcial); este componente no lo recalcula.
     */
    public function cobrar(GestionarPresentacion $accion): void
    {
        $datos = $this->validate([
            'monto_cobro' => ['required', 'integer', 'min:1'],
            'fecha_cobro' => ['required', 'date'],
            'medio_cobro' => ['required', 'in:efectivo,transferencia'],
        ], [], [
            'monto_cobro' => 'monto',
            'fecha_cobro' => 'fecha',
            'medio_cobro' => 'medio de pago',
        ]);

        try {
            $accion->registrarCobro(
                Presentacion::findOrFail($this->presentacionId),
                (int) $datos['monto_cobro'],
                Carbon::parse($datos['fecha_cobro']),
                $datos['medio_cobro'],
            );

            session()->flash('ok', 'Cobro registrado.');
            $this->cerrarAccion();
        } catch (RuntimeException $e) {
            session()->flash('error', $e->getMessage());
        }
    }

    public function rechazar(GestionarPresentacion $accion): void
    {
        try {
            $accion->rechazar(
                Presentacion::findOrFail($this->presentacionId),
                $this->motivo_rechazo !== '' ? $this->motivo_rechazo : null,
            );

            session()->flash('ok', 'Presentación rechazada.');
            $this->cerrarAccion();
        } catch (RuntimeException $e) {
            session()->flash('error', $e->getMessage());
        }
    }

    public function render()
    {
        $panorama = app(ReporteObraSocial::class)->panorama(Carbon::now());

        $presentacionActiva = $this->presentacionId !== null
            ? Presentacion::find($this->presentacionId)
            : null;

        return view('livewire.obra-social.reporte', [...$panorama, 'presentacionActiva' => $presentacionActiva]);
    }
}
