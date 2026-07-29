<div class="mx-auto max-w-5xl px-4 py-8">
    <div class="mb-6">
        <h1 class="text-2xl font-semibold text-gray-900">Facturas</h1>
        <p class="mt-1 text-sm text-gray-500">
            El registro de comprobantes emitidos, a particular y a obra social. Emitir se hace
            desde la ficha del paciente o desde el reporte de obra social.
        </p>
    </div>

    {{-- ================= BANDEJA "POR FACTURAR" ================= --}}
    {{-- Pacientes que piden factura y tienen sesiones facturables sueltas: el recordatorio
         de emitir para que puedan pedir el reintegro. --}}
    @if ($porFacturar->isNotEmpty())
        <div class="mb-8 rounded-xl border border-amber-200 bg-amber-50 p-4">
            <h2 class="mb-3 text-sm font-semibold text-amber-800">Por facturar</h2>
            <div class="space-y-2">
                @foreach ($porFacturar as $fila)
                    <a href="{{ route('pacientes.ficha', $fila['paciente']) }}" wire:navigate
                        class="flex items-center justify-between gap-3 rounded-lg bg-white px-3 py-2 text-sm shadow-sm ring-1 ring-amber-100 transition hover:ring-amber-300">
                        <span class="font-medium text-gray-900">{{ $fila['paciente']->apellido }}, {{ $fila['paciente']->nombre }}</span>
                        <span class="text-gray-500">
                            {{ $fila['cantidad'] }} {{ $fila['cantidad'] === 1 ? 'sesión' : 'sesiones' }} · ${{ number_format($fila['total'], 0, ',', '.') }}
                        </span>
                    </a>
                @endforeach
            </div>
        </div>
    @endif

    {{-- ================= LISTADO DE FACTURAS EMITIDAS ================= --}}
    <div class="overflow-x-auto rounded-xl border border-gray-200 bg-white shadow-sm">
        <table class="min-w-full divide-y divide-gray-200 text-sm">
            <thead class="border-b border-gray-200 bg-gray-50 text-left text-xs font-medium uppercase tracking-wide text-gray-600">
                <tr>
                    <th class="px-4 py-3">Fecha</th>
                    <th class="px-4 py-3">Número</th>
                    <th class="px-4 py-3">Receptor</th>
                    <th class="px-4 py-3">Tipo</th>
                    <th class="px-4 py-3 text-right">Monto</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse ($facturas as $f)
                    <tr wire:key="factura-{{ $f->id }}">
                        <td class="whitespace-nowrap px-4 py-3 text-gray-900">{{ $f->fecha_emision->format('d/m/Y') }}</td>
                        <td class="px-4 py-3 text-gray-600">{{ $f->numero ?? '—' }}</td>
                        <td class="px-4 py-3">
                            <span class="text-gray-900">{{ $f->receptorNombre() }}</span>
                            <span class="ml-1.5 inline-flex rounded-full px-2 py-0.5 text-xs font-medium ring-1 ring-inset {{ $f->financiador_id !== null ? 'bg-indigo-50 text-indigo-700 ring-indigo-600/20' : 'bg-gray-100 text-gray-600 ring-gray-500/20' }}">
                                {{ $f->financiador_id !== null ? 'Institución' : 'Paciente' }}
                            </span>
                        </td>
                        <td class="px-4 py-3 text-gray-600">{{ $f->tipo ?? '—' }}</td>
                        <td class="px-4 py-3 text-right text-gray-900">${{ number_format($f->monto(), 0, ',', '.') }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="px-4 py-10 text-center text-gray-500">Todavía no se emitió ninguna factura.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
