{{-- ================= MODAL DE COBRO ================= --}}
{{-- Da vuelta un bloque (cobro) 'pendiente' → 'cobrado' (D-029). El bloque ya sabe cuánto y
     de quién: acá solo se elige con qué medio y en qué fecha entró la plata. Recibe
     $cobroActivo (el bloque que se está cobrando) y los estilos $inputBase / $labelBase del
     scope del padre. --}}
@if ($mostrarCobro)
    @php $quien = $cobroActivo?->financiador?->nombre ?? 'Paciente'; @endphp
    <div class="fixed inset-0 z-40 flex items-start justify-center overflow-y-auto bg-gray-900/40 p-4 pt-16">
        <div class="w-full max-w-md rounded-xl border border-gray-200 bg-white shadow-lg" wire:key="modal-cobro">
            <div class="flex items-center justify-between border-b border-gray-100 px-5 py-3">
                <div>
                    <h2 class="text-sm font-semibold text-gray-900">Registrar cobro</h2>
                    @if ($cobroActivo)
                        <p class="text-xs text-gray-500">
                            {{ $quien }} · ${{ number_format((int) $cobroActivo->monto, 0, ',', '.') }}
                        </p>
                    @endif
                </div>
                <button type="button" wire:click="cerrarCobro" class="rounded p-1 text-gray-400 transition hover:bg-gray-100 hover:text-gray-900">
                    <x-icono name="equis" />
                </button>
            </div>

            <form wire:submit="guardarCobro" class="space-y-4 px-5 py-4">
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="{{ $labelBase }}">Medio de pago</label>
                        <select wire:model="medio_cobro" class="{{ $inputBase }}">
                            <option value="efectivo">Efectivo</option>
                            <option value="transferencia">Transferencia</option>
                        </select>
                        @error('medio_cobro') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="{{ $labelBase }}">Fecha</label>
                        <input type="date" wire:model="fecha_cobro" class="{{ $inputBase }}">
                        @error('fecha_cobro') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                </div>

                <div class="flex items-center justify-end gap-3 border-t border-gray-100 pt-4">
                    <button type="button" wire:click="cerrarCobro" class="text-sm text-gray-500 hover:text-gray-900">Cancelar</button>
                    <button type="submit" wire:loading.attr="disabled" wire:target="guardarCobro"
                        class="rounded-lg bg-gray-900 px-4 py-2 text-sm font-medium text-white transition hover:bg-gray-800 disabled:cursor-not-allowed disabled:opacity-70">
                        Registrar cobro
                    </button>
                </div>
            </form>
        </div>
    </div>
@endif
