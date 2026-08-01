{{-- ================= FACTURAS (COMPROBANTES DEL PACIENTE) ================= --}}
{{-- Las facturas emitidas al paciente como receptor (particular / copago), en solo
     lectura (D-028). Es un satélite de seguimiento: no toca la plata. Las facturas de
     obra social (parte institucional) se emiten desde el reporte, no acá. Recibe
     $facturas y $sesionesFacturables (para el modal de emisión). --}}
<div class="mb-8">
    <div class="mb-4 flex items-center justify-between border-b border-gray-200 pb-2.5">
        <h2 class="flex items-center gap-2.5 text-base font-semibold text-gray-900 before:block before:h-4 before:w-1 before:rounded-full before:bg-terracota-600 before:content-['']">Facturas</h2>
        <button
            type="button"
            wire:click="abrirFactura"
            class="inline-flex items-center gap-1.5 rounded-lg border border-gray-300 px-3 py-2 text-sm font-medium text-gray-700 transition hover:bg-gray-50"
        >
            <x-icono name="mas" class="h-4 w-4" /> Registrar factura
        </button>
    </div>

    <div class="overflow-x-auto rounded-xl border border-gray-200 bg-white shadow-sm">
        <table class="min-w-full divide-y divide-gray-200 text-sm">
            <thead class="border-b border-gray-200 bg-gray-50 text-left text-xs font-medium uppercase tracking-wide text-gray-600">
                <tr>
                    <th class="px-4 py-3">Fecha</th>
                    <th class="px-4 py-3">Número</th>
                    <th class="px-4 py-3">Tipo</th>
                    <th class="px-4 py-3 text-right">Sesiones</th>
                    <th class="px-4 py-3 text-right">Monto</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse ($facturas as $f)
                    <tr wire:key="factura-{{ $f->id }}" wire:click="abrirEditarFactura({{ $f->id }})"
                        class="cursor-pointer transition hover:bg-gray-50" title="Ver / editar factura">
                        <td class="whitespace-nowrap px-4 py-3 text-gray-900">{{ $f->fecha_emision->format('d/m/Y') }}</td>
                        <td class="px-4 py-3 text-gray-600">{{ $f->numero ?? '—' }}</td>
                        <td class="px-4 py-3 text-gray-600">{{ $f->tipo ?? '—' }}</td>
                        <td class="px-4 py-3 text-right text-gray-600">{{ $f->cobros()->distinct()->count('sesion_id') }}</td>
                        <td class="px-4 py-3 text-right text-gray-900">${{ number_format($f->monto, 0, ',', '.') }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="px-4 py-8 text-center text-gray-500">Sin facturas registradas.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
