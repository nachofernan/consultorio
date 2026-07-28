<?php

namespace App\Livewire\Facturas;

use App\Models\Factura;
use App\Models\Paciente;
use App\Models\Sesion;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * El registro de facturas emitidas (D-028): el listado unico de todos los comprobantes
 * —a particular y a obra social— para que el profesional tenga de las facturas lo que ya
 * tiene de los cobros. Solo lectura: emitir se hace desde la ficha (particular) o desde el
 * reporte de obra social (institucional). No toca la plata; el monto de cada factura se
 * deriva de sus sesiones ({@see Factura::monto()}).
 *
 * Suma la bandeja "por facturar": los pacientes con solicita_factura que tienen sesiones
 * facturables sueltas (con parte del paciente y todavia sin comprobante). Es el dolor que
 * dispara el circuito: acordarse de emitir para que el paciente pueda pedir su reintegro.
 */
#[Layout('components.layouts.panel')]
class Index extends Component
{
    public function render()
    {
        $facturas = Factura::query()
            ->with(['paciente', 'financiador'])
            ->orderByDesc('fecha_emision')
            ->orderByDesc('id')
            ->get();

        $porFacturar = Paciente::query()
            ->where('solicita_factura', true)
            ->orderBy('apellido')
            ->get()
            ->map(function (Paciente $paciente) {
                $sesiones = $paciente->sesiones()
                    ->generanSaldo()
                    ->whereNull('factura_id')
                    ->get()
                    ->filter(fn (Sesion $s) => $s->partePaciente() > 0);

                return [
                    'paciente' => $paciente,
                    'cantidad' => $sesiones->count(),
                    'total' => $sesiones->sum(fn (Sesion $s) => (int) $s->partePaciente()),
                ];
            })
            ->filter(fn (array $fila) => $fila['cantidad'] > 0)
            ->values();

        return view('livewire.facturas.index', [
            'facturas' => $facturas,
            'porFacturar' => $porFacturar,
        ]);
    }
}
