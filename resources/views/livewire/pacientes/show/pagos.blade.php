{{-- ================= PAGOS ================= --}}
{{-- Solo los anticipos (pagos sin sesión imputada, D-022): son los únicos que no tienen
     una fila donde vivir. Cada uno se puede asociar a una sesión desde su select.
     Recibe $anticipos y $sesiones (para el select de asociación). --}}
<div class="mb-8">
    <div class="mb-4 flex items-center justify-between border-b border-gray-200 pb-2.5">
        <h2 class="flex items-center gap-2.5 text-base font-semibold text-gray-900 before:block before:h-4 before:w-1 before:rounded-full before:bg-terracota-600 before:content-['']">Pagos sin asociar</h2>
        <button
            type="button"
            wire:click="abrirAnticipo"
            class="inline-flex items-center gap-1.5 rounded-lg border border-gray-300 px-3 py-2 text-sm font-medium text-gray-700 transition hover:bg-gray-50"
        >
            <x-icono name="mas" class="h-4 w-4" /> Pago sin asociar
        </button>
    </div>

    <div class="overflow-x-auto rounded-xl border border-gray-200 bg-white shadow-sm">
        <table class="min-w-full divide-y divide-gray-200 text-sm">
            <thead class="border-b border-gray-200 bg-gray-50 text-left text-xs font-medium uppercase tracking-wide text-gray-600">
                <tr>
                    <th class="px-4 py-3">Fecha</th>
                    <th class="px-4 py-3">Monto</th>
                    <th class="px-4 py-3">Medio</th>
                    <th class="px-4 py-3">Asociar a sesión</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse ($anticipos as $p)
                    <tr wire:key="pago-{{ $p->id }}">
                        <td class="whitespace-nowrap px-4 py-3 text-gray-900">{{ $p->fecha->format('d/m/Y') }}</td>
                        <td class="px-4 py-3 font-medium text-gray-900">${{ number_format((int) $p->monto, 0, ',', '.') }}</td>
                        <td class="px-4 py-3 text-gray-600">{{ ucfirst($p->medio_pago) }}</td>
                        <td class="px-4 py-3 text-gray-600">
                            <div class="flex items-center gap-2">
                                <select wire:model="sesionParaAnticipo.{{ $p->id }}" class="rounded-lg border border-gray-300 bg-white px-2 py-1 text-xs focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-500">
                                    <option value="">Asociar a sesión…</option>
                                    @foreach ($sesiones as $s)
                                        <option value="{{ $s->id }}">{{ $s->fecha_hora->format('d/m/Y') }} — ${{ number_format((int) $s->valorPrevisto(), 0, ',', '.') }}</option>
                                    @endforeach
                                </select>
                                <button type="button" wire:click="asociarAnticipo({{ $p->id }})" title="Asociar" class="rounded p-1 text-emerald-600 transition hover:bg-emerald-50">
                                    <x-icono name="check" />
                                </button>
                            </div>
                            @error('sesionParaAnticipo.'.$p->id) <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="4" class="px-4 py-8 text-center text-gray-500">Sin pagos sin asociar.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
