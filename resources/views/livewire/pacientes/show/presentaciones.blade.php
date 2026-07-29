{{-- ================= OBRA SOCIAL (PRESENTACIONES) ================= --}}
{{-- Los lotes de facturación del paciente, en solo lectura: el circuito (facturar,
     presentar, cobrar, rechazar) se opera desde el reporte "Pendiente por obra social"
     (D-025), no desde acá. Solo se arma el lote nuevo. Recibe $presentaciones,
     $financiadorInstitucional y $sesionesElegibles (para el modal de armado). --}}
<div class="mb-8">
    @php
        $estadoGestionLabel = [
            'pendiente_facturacion' => 'Pendiente de facturar',
            'facturado' => 'Facturado',
            'presentado' => 'Presentado',
            'cobrado' => 'Cobrado',
            'rechazado' => 'Rechazado',
        ];
        $estadoGestionBadge = [
            'pendiente_facturacion' => 'bg-gray-100 text-gray-600 ring-gray-500/20',
            'facturado' => 'bg-blue-50 text-blue-700 ring-blue-600/20',
            'presentado' => 'bg-indigo-50 text-indigo-700 ring-indigo-600/20',
            'cobrado' => 'bg-emerald-50 text-emerald-700 ring-emerald-600/20',
            'rechazado' => 'bg-red-50 text-red-700 ring-red-600/20',
        ];
    @endphp

    <div class="mb-4 flex items-center justify-between border-b border-gray-200 pb-2.5">
        <h2 class="flex items-center gap-2.5 text-base font-semibold text-gray-900 before:block before:h-4 before:w-1 before:rounded-full before:bg-terracota-600 before:content-['']">Obra social</h2>
        @if ($financiadorInstitucional !== null)
            <button
                type="button"
                wire:click="abrirPresentacion"
                class="inline-flex items-center gap-1.5 rounded-lg border border-gray-300 px-3 py-2 text-sm font-medium text-gray-700 transition hover:bg-gray-50"
            >
                <x-icono name="mas" class="h-4 w-4" /> Armar presentación
            </button>
        @endif
    </div>

    @if ($financiadorInstitucional === null)
        <p class="mb-3 text-sm text-gray-400">Este paciente no tiene financiador institucional.</p>
    @endif

    <div class="overflow-x-auto rounded-xl border border-gray-200 bg-white shadow-sm">
        <table class="min-w-full divide-y divide-gray-200 text-sm">
            <thead class="border-b border-gray-200 bg-gray-50 text-left text-xs font-medium uppercase tracking-wide text-gray-600">
                <tr>
                    <th class="px-4 py-3">Período</th>
                    <th class="px-4 py-3">Financiador</th>
                    <th class="px-4 py-3">Estado</th>
                    <th class="px-4 py-3 text-right">Monto</th>
                    <th class="px-4 py-3 text-right">Cobrado</th>
                    <th class="px-4 py-3 text-right">Pendiente</th>
                    <th class="px-4 py-3"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse ($presentaciones as $p)
                    <tr wire:key="presentacion-{{ $p->id }}">
                        <td class="whitespace-nowrap px-4 py-3 text-gray-900">{{ ucfirst($p->periodo->translatedFormat('M Y')) }}</td>
                        <td class="px-4 py-3 text-gray-600">{{ $p->financiador->nombre }}</td>
                        <td class="px-4 py-3">
                            <span class="inline-flex rounded-full px-2 py-0.5 text-xs font-medium ring-1 ring-inset {{ $estadoGestionBadge[$p->estado_gestion] }}">
                                {{ $estadoGestionLabel[$p->estado_gestion] }}
                            </span>
                        </td>
                        <td class="px-4 py-3 text-right text-gray-900">${{ number_format($p->monto(), 0, ',', '.') }}</td>
                        <td class="px-4 py-3 text-right text-gray-600">${{ number_format($p->montoCobrado(), 0, ',', '.') }}</td>
                        <td class="px-4 py-3 text-right font-medium text-amber-600">${{ number_format($p->pendiente(), 0, ',', '.') }}</td>
                        <td class="px-4 py-3 text-right">
                            <a href="{{ route('obra-social.reporte') }}" class="text-sm text-gray-500 hover:text-gray-900 hover:underline" wire:navigate>
                                Gestionar en Obra social
                            </a>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="px-4 py-8 text-center text-gray-500">Sin presentaciones armadas.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
