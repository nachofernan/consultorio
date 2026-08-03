{{-- ================= FACTURAS (COMPROBANTES DEL PACIENTE) ================= --}}
{{-- Las facturas del paciente: las particulares (D-028, receptor = paciente) y las de sus
     presentaciones (institucionales, D-028 + FacturarPresentacion, receptor = financiador,
     colgadas via presentacion_id). "Ver" abre el detalle completo (solo lectura, con las
     sesiones facturadas); "Editar" abre el modal de edición según el tipo — el de sesiones
     sueltas para las particulares, el de campos fiscales para las institucionales (esas no
     tienen sesiones que elegir: cuelgan del lote entero). El estado (creada/presentada/cobrada)
     solo se edita en las particulares; en las institucionales es un espejo de lectura del estado
     de su presentación. Recibe $facturas y $sesionesFacturables (para el modal de emisión). --}}
<div class="mb-8">
    @php
        $estadoLabelFacturas = ['creada' => 'Creada', 'presentada' => 'Presentada', 'cobrada' => 'Cobrada'];
        $estadoBadgeFacturas = [
            'creada' => 'bg-gray-100 text-gray-600 ring-gray-500/20',
            'presentada' => 'bg-indigo-50 text-indigo-700 ring-indigo-600/20',
            'cobrada' => 'bg-emerald-50 text-emerald-700 ring-emerald-600/20',
        ];
    @endphp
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
                    <th class="px-4 py-3">Comprobante</th>
                    <th class="px-4 py-3">Receptor</th>
                    <th class="px-4 py-3">Estado</th>
                    <th class="px-4 py-3 text-right">Monto</th>
                    <th class="px-4 py-3"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse ($facturas as $f)
                    @php
                        $esInstitucional = $f->presentacion_id !== null;
                        $cantidadSesiones = $esInstitucional
                            ? $f->presentacion->cobros->pluck('sesion_id')->unique()->count()
                            : $f->cobros->pluck('sesion_id')->unique()->count();
                    @endphp
                    <tr wire:key="factura-{{ $f->id }}" class="transition hover:bg-gray-50/70">
                        <td class="whitespace-nowrap px-4 py-3 text-gray-900">{{ $f->fecha_emision->format('d/m/Y') }}</td>
                        <td class="whitespace-nowrap px-4 py-3">
                            <div class="text-gray-900 tabular-nums">{{ $f->numero ?? '—' }}</div>
                            <div class="mt-0.5 text-xs text-gray-400">{{ $f->tipo !== null ? 'Tipo '.$f->tipo : '—' }}</div>
                        </td>
                        {{-- El financiador es un nombre propio: va en texto, no adentro de una pill.
                             La pill queda reservada para el estado (misma gramática que el listado
                             global de facturas). --}}
                        <td class="px-4 py-3">
                            <div class="text-gray-900">{{ $f->receptorNombre() }}</div>
                            <div class="mt-0.5 text-xs text-gray-500">{{ $esInstitucional ? 'Institución' : 'Particular' }}</div>
                        </td>
                        <td class="px-4 py-3">
                            <span class="inline-flex rounded-full px-2 py-0.5 text-xs font-medium ring-1 ring-inset {{ $estadoBadgeFacturas[$f->estado] ?? '' }}">
                                {{ $estadoLabelFacturas[$f->estado] ?? $f->estado }}
                            </span>
                        </td>
                        <td class="whitespace-nowrap px-4 py-3 text-right">
                            <div class="font-medium text-gray-900 tabular-nums">${{ number_format($f->monto, 0, ',', '.') }}</div>
                            <div class="mt-0.5 text-xs text-gray-500">
                                {{ $cantidadSesiones }} {{ $cantidadSesiones === 1 ? 'sesión' : 'sesiones' }}
                            </div>
                        </td>
                        <td class="whitespace-nowrap px-4 py-3 text-right">
                            <button type="button" wire:click="abrirVerFactura({{ $f->id }})"
                                class="text-sm font-medium text-gray-500 transition hover:text-terracota-700 hover:underline">
                                Ver más
                            </button>
                            <span class="mx-1 text-gray-300">·</span>
                            <button type="button" wire:click="{{ $esInstitucional ? 'abrirEditarFacturaPresentacion' : 'abrirEditarFactura' }}({{ $f->id }})"
                                class="text-sm font-medium text-gray-500 transition hover:text-gray-900 hover:underline">
                                Editar
                            </button>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="px-4 py-8 text-center text-gray-500">Sin facturas registradas.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
