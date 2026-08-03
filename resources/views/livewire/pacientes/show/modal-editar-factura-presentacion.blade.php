{{-- ================= MODAL EDITAR FACTURA DE PRESENTACIÓN (INSTITUCIONAL) ================= --}}
{{-- Gemelo institucional de modal-editar-factura: la factura de una presentación no etiqueta
     sesiones propias (cuelga del lote entero via presentacion_id), así que solo deja corregir
     los campos fiscales. Reusa EditarFactura con una colección de sesiones vacía (D-028): no
     re-etiqueta nada, solo actualiza número/fecha/monto/tipo/observaciones. Se puede eliminar
     (el lote y sus cobros quedan intactos, solo pierde el comprobante). Recibe
     $facturaPresEditando. --}}
@if ($facturaPresEditando !== null)
    <div class="fixed inset-0 z-40 flex items-start justify-center overflow-y-auto bg-gray-900/40 p-4 pt-16">
        <div class="w-full max-w-lg rounded-xl border border-gray-200 bg-white shadow-lg" wire:key="modal-editar-factura-pres">
            <div class="flex items-center justify-between border-b border-gray-100 px-5 py-3">
                <div>
                    <h2 class="text-sm font-semibold text-gray-900">Editar factura de la presentación</h2>
                    <p class="text-xs text-gray-500">
                        {{ $facturaPresEditando->financiador->nombre ?? '—' }}
                        @if ($facturaPresEditando->presentacion?->periodo)
                            · {{ ucfirst($facturaPresEditando->presentacion->periodo->translatedFormat('M Y')) }}
                        @endif
                    </p>
                </div>
                <button type="button" wire:click="cerrarEditarFacturaPresentacion" class="rounded p-1 text-gray-400 transition hover:bg-gray-100 hover:text-gray-900">
                    <x-icono name="equis" />
                </button>
            </div>

            <form wire:submit="guardarEditarFacturaPresentacion" class="px-5 py-4">
                <div class="mb-4 grid grid-cols-3 gap-3">
                    <div class="col-span-2">
                        <label class="mb-1 block text-xs font-medium text-gray-600">Número</label>
                        <input type="text" wire:model="numeroFacturaPresEdit" placeholder="B-0001-00000001"
                            class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm focus:border-gray-500 focus:ring-gray-500">
                        @error('numeroFacturaPresEdit') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-medium text-gray-600">Fecha</label>
                        <input type="date" wire:model="fechaFacturaPresEdit"
                            class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm focus:border-gray-500 focus:ring-gray-500">
                        @error('fechaFacturaPresEdit') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                </div>

                <div class="mb-4 grid grid-cols-2 gap-3">
                    <div>
                        <label class="mb-1 block text-xs font-medium text-gray-600">Monto</label>
                        <div class="relative">
                            <span class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-sm text-gray-400">$</span>
                            <input type="number" min="1" wire:model="montoFacturaPresEdit"
                                class="w-full rounded-lg border border-gray-300 bg-white py-2 pl-6 pr-3 text-sm focus:border-gray-500 focus:ring-gray-500">
                        </div>
                        @error('montoFacturaPresEdit') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-medium text-gray-600">Tipo <span class="text-gray-400">(opcional)</span></label>
                        <input type="text" wire:model="tipoFacturaPresEdit" placeholder="A / B / C"
                            class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm focus:border-gray-500 focus:ring-gray-500">
                        @error('tipoFacturaPresEdit') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                </div>

                <div class="mb-2">
                    <label class="mb-1 block text-xs font-medium text-gray-600">Observaciones <span class="text-gray-400">(opcional)</span></label>
                    <textarea wire:model="observacionesFacturaPresEdit" rows="2" placeholder="Nota interna del comprobante…"
                        class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm focus:border-gray-500 focus:ring-gray-500"></textarea>
                    @error('observacionesFacturaPresEdit') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                </div>

                <div class="mt-4 flex items-center justify-between gap-3 border-t border-gray-100 pt-4">
                    <button type="button" wire:click="eliminarFacturaPresentacion" wire:confirm="¿Eliminar esta factura? El lote y sus cobros quedan intactos."
                        class="text-sm text-red-600 hover:text-red-800">Eliminar</button>
                    <div class="flex items-center gap-3">
                        <button type="button" wire:click="cerrarEditarFacturaPresentacion" class="text-sm text-gray-500 hover:text-gray-900">Cancelar</button>
                        <button type="submit" wire:loading.attr="disabled" wire:target="guardarEditarFacturaPresentacion"
                            class="rounded-lg bg-gray-900 px-4 py-2 text-sm font-medium text-white transition hover:bg-gray-800 disabled:cursor-not-allowed disabled:opacity-70">
                            Guardar
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>
@endif
