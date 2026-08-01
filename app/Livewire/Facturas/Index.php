<?php

namespace App\Livewire\Facturas;

use App\Models\Cobro;
use App\Models\Factura;
use App\Models\Paciente;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * El registro de facturas emitidas (D-028): el listado unico de todos los comprobantes
 * —a particular y a obra social— para que el profesional tenga de las facturas lo que ya
 * tiene de los cobros. Solo lectura: emitir se hace desde la ficha (particular) o desde el
 * reporte de obra social (institucional). No toca la plata; el monto de cada factura es su
 * campo guardado (libre, lo escribe el usuario — D-028 revisado).
 *
 * Suma la bandeja "por facturar": los pacientes con solicita_factura que tienen bloques del
 * paciente todavia sin comprobante. Es el dolor que dispara el circuito: acordarse de emitir
 * para que el paciente pueda pedir su reintegro.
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

        return view('livewire.facturas.index', [
            'facturas' => $facturas,
            'porFacturar' => $porFacturar,
        ]);
    }
}
