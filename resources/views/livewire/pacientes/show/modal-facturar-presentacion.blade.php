{{-- ============ MODAL FACTURAR PRESENTACIÓN (lote de OS) ============ --}}
{{-- Emite la factura del lote al financiador (D-028). El monto se precarga con el total de la
     presentación y es libre: si se despega, se avisa (blando), no se bloquea. El número es
     opcional. Es un satélite: no toca la plata ni el estado del lote. Recibe
     $presentacionFacturando (el lote, con sus cobros y financiador cargados). --}}
@if ($presentacionFacturando !== null)
    @php
        $totalLote = (int) $presentacionFacturando->cobros->sum('monto');
    @endphp
    <div class="fixed inset-0 z-40 flex items-start justify-center overflow-y-auto bg-gray-900/40 p-4 pt-16">
        <div class="w-full max-w-lg rounded-xl border border-gray-200 bg-white shadow-lg" wire:key="modal-facturar-presentacion">
            <div class="flex items-center justify-between border-b border-gray-100 px-5 py-3">
                <div>
                    <h2 class="text-sm font-semibold text-gray-900">Facturar presentación</h2>
                    <p class="text-xs text-gray-500">
                        Comprobante a {{ $presentacionFacturando->financiador->nombre }}
                        · {{ $presentacionFacturando->periodo !== null ? ucfirst($presentacionFacturando->periodo->translatedFormat('M Y')) : 'sin período' }}.
                    </p>
                </div>
                <button type="button" wire:click="cerrarFacturarPresentacion" class="rounded p-1 text-gray-400 transition hover:bg-gray-100 hover:text-gray-900">
                    <x-icono name="equis" />
                </button>
            </div>

            <form wire:submit="facturarPresentacion" class="px-5 py-4">
                <div class="mb-4 grid grid-cols-3 gap-3">
                    <div class="col-span-2">
                        <label class="mb-1 block text-xs font-medium text-gray-600">Número</label>
                        <input type="text" wire:model="numeroFacturaPres" placeholder="A-0001-00000001"
                            class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm focus:border-gray-500 focus:ring-gray-500">
                        @error('numeroFacturaPres') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-medium text-gray-600">Fecha</label>
                        <input type="date" wire:model="fechaFacturaPres"
                            class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm focus:border-gray-500 focus:ring-gray-500">
                        @error('fechaFacturaPres') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                </div>

                <div class="mb-4 grid grid-cols-2 gap-3">
                    <div>
                        <label class="mb-1 block text-xs font-medium text-gray-600">Monto</label>
                        <div class="relative">
                            <span class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-sm text-gray-400">$</span>
                            <input type="number" min="1" wire:model.blur="montoFacturaPres"
                                class="w-full rounded-lg border border-gray-300 bg-white py-2 pl-6 pr-3 text-sm focus:border-gray-500 focus:ring-gray-500">
                        </div>
                        @error('montoFacturaPres') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                        @if ($totalLote > 0 && (int) $montoFacturaPres !== $totalLote)
                            <p class="mt-1 text-xs text-amber-600">Distinto del total del lote (${{ number_format($totalLote, 0, ',', '.') }}).</p>
                        @endif
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-medium text-gray-600">Tipo <span class="text-gray-400">(opcional)</span></label>
                        <input type="text" wire:model="tipoFacturaPres" placeholder="A / B / C"
                            class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm focus:border-gray-500 focus:ring-gray-500">
                        @error('tipoFacturaPres') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                </div>

                <div class="mt-4 flex items-center justify-end gap-3 border-t border-gray-100 pt-4">
                    <button type="button" wire:click="cerrarFacturarPresentacion" class="text-sm text-gray-500 hover:text-gray-900">Cancelar</button>
                    <button type="submit" wire:loading.attr="disabled" wire:target="facturarPresentacion"
                        class="rounded-lg bg-gray-900 px-4 py-2 text-sm font-medium text-white transition hover:bg-gray-800 disabled:cursor-not-allowed disabled:opacity-70">
                        Registrar factura
                    </button>
                </div>
            </form>
        </div>
    </div>
@endif
