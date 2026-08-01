{{-- ================= MODAL REGISTRAR FACTURA ================= --}}
{{-- Registra una factura al paciente (D-028) con las sesiones facturables (con parte del
     paciente y todavía sin comprobante). El número es opcional: se puede registrar la
     intención de facturar antes de tener el nro de AFIP. Es un satélite: no toca la plata.
     Recibe $sesionesFacturables. --}}
@if ($mostrarFactura)
    <div class="fixed inset-0 z-40 flex items-start justify-center overflow-y-auto bg-gray-900/40 p-4 pt-16">
        <div class="w-full max-w-lg rounded-xl border border-gray-200 bg-white shadow-lg" wire:key="modal-factura">
            <div class="flex items-center justify-between border-b border-gray-100 px-5 py-3">
                <div>
                    <h2 class="text-sm font-semibold text-gray-900">Registrar factura</h2>
                    <p class="text-xs text-gray-500">
                        Comprobante emitido al paciente. El número podés cargarlo después.
                    </p>
                </div>
                <button type="button" wire:click="cerrarFactura" class="rounded p-1 text-gray-400 transition hover:bg-gray-100 hover:text-gray-900">
                    <x-icono name="equis" />
                </button>
            </div>

            <form wire:submit="emitirFactura" class="px-5 py-4">
                <div class="mb-4 grid grid-cols-3 gap-3">
                    <div class="col-span-2">
                        <label class="mb-1 block text-xs font-medium text-gray-600">Número</label>
                        <input type="text" wire:model="numero_factura" placeholder="B-0001-00000001"
                            class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm focus:border-gray-500 focus:ring-gray-500">
                        @error('numero_factura') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-medium text-gray-600">Fecha</label>
                        <input type="date" wire:model="fecha_factura"
                            class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm focus:border-gray-500 focus:ring-gray-500">
                        @error('fecha_factura') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                </div>

                <div class="mb-4 grid grid-cols-2 gap-3">
                    <div>
                        <label class="mb-1 block text-xs font-medium text-gray-600">Monto</label>
                        <div class="relative">
                            <span class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-sm text-gray-400">$</span>
                            <input type="number" min="1" wire:model.blur="monto_factura"
                                class="w-full rounded-lg border border-gray-300 bg-white py-2 pl-6 pr-3 text-sm focus:border-gray-500 focus:ring-gray-500">
                        </div>
                        @error('monto_factura') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                        @php
                            $sumaSel = (int) $sesionesFacturables->whereIn('id', $sesionesParaFactura)->sum(fn ($s) => $s->cobros->sum('monto'));
                        @endphp
                        @if ($sumaSel > 0 && (int) $monto_factura !== $sumaSel)
                            <p class="mt-1 text-xs text-amber-600">Distinto del total de las sesiones tildadas (${{ number_format($sumaSel, 0, ',', '.') }}).</p>
                        @endif
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-medium text-gray-600">Tipo <span class="text-gray-400">(opcional)</span></label>
                        <input type="text" wire:model="tipo_factura" placeholder="A / B / C"
                            class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm focus:border-gray-500 focus:ring-gray-500">
                        @error('tipo_factura') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                </div>

                <p class="mb-1 text-xs font-medium text-gray-600">Sesiones a incluir</p>
                @error('sesionesParaFactura') <p class="mb-2 text-xs text-red-600">{{ $message }}</p> @enderror

                @if ($sesionesFacturables->isEmpty())
                    <p class="py-6 text-center text-sm text-gray-500">No hay sesiones sueltas para facturar: todas las que tienen parte del paciente ya están en un comprobante.</p>
                @else
                    <div class="max-h-72 space-y-1 overflow-y-auto">
                        @foreach ($sesionesFacturables as $s)
                            <label class="flex items-center justify-between gap-3 rounded-lg px-2 py-2 text-sm hover:bg-gray-50">
                                <span class="flex items-center gap-2">
                                    <input type="checkbox" wire:model.live="sesionesParaFactura" value="{{ $s->id }}" class="rounded border-gray-300 text-gray-900 focus:ring-gray-500">
                                    {{ $s->fecha_hora->format('d/m/Y') }}
                                </span>
                                <span class="text-gray-500">
                                    paciente ${{ number_format((int) $s->cobros->sum('monto'), 0, ',', '.') }}
                                </span>
                            </label>
                        @endforeach
                    </div>
                @endif

                <div class="mt-4 flex items-center justify-end gap-3 border-t border-gray-100 pt-4">
                    <button type="button" wire:click="cerrarFactura" class="text-sm text-gray-500 hover:text-gray-900">Cancelar</button>
                    @if ($sesionesFacturables->isNotEmpty())
                        <button type="submit" wire:loading.attr="disabled" wire:target="emitirFactura"
                            class="rounded-lg bg-gray-900 px-4 py-2 text-sm font-medium text-white transition hover:bg-gray-800 disabled:cursor-not-allowed disabled:opacity-70">
                            Registrar factura
                        </button>
                    @endif
                </div>
            </form>
        </div>
    </div>
@endif
