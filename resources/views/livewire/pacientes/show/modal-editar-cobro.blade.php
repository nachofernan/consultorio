{{-- ================= MODAL DE EDICIÓN DE COBRO ================= --}}
{{-- Edición completa de un bloque (cobro) desde la ficha (D-036): monto, financiador, estado
     —pendiente / cobrado / condonado— y, si queda cobrado, medio y fecha. El estado se elige
     acá: cobrar, condonar y revertir dejaron de ser botones sueltos y son este formulario.
     Recibe $cobroEditando (el bloque) y $financiadoresCobro; los estilos $inputBase / $labelBase
     vienen del scope del padre. --}}
@if ($mostrarEditarCobro && $cobroEditando)
    <div class="fixed inset-0 z-40 flex items-start justify-center overflow-y-auto bg-gray-900/40 p-4 pt-16">
        <div
            class="w-full max-w-md rounded-xl border border-gray-200 bg-white shadow-lg"
            wire:key="modal-editar-cobro"
            x-data="{ estado: $wire.entangle('editEstado') }"
        >
            <div class="flex items-center justify-between border-b border-gray-100 px-5 py-3">
                <div>
                    <h2 class="text-sm font-semibold text-gray-900">Editar cobro</h2>
                    <p class="text-xs text-gray-500">
                        {{ $cobroEditando->sesion?->fecha_hora->format('d/m/Y') }}
                    </p>
                </div>
                <button type="button" wire:click="cerrarEditarCobro" class="rounded p-1 text-gray-400 transition hover:bg-gray-100 hover:text-gray-900">
                    <x-icono name="equis" />
                </button>
            </div>

            <form wire:submit="guardarEditarCobro" class="space-y-4 px-5 py-4">
                <div>
                    <label class="{{ $labelBase }}">Monto</label>
                    <div class="relative">
                        <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-sm text-gray-400">$</span>
                        <input type="number" min="1" wire:model="editMonto" class="{{ $inputBase }} pl-6">
                    </div>
                    @error('editMonto') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="{{ $labelBase }}">Financiador</label>
                        <select wire:model="editFinanciadorId" class="{{ $inputBase }}">
                            <option value="">Paciente</option>
                            @foreach ($financiadoresCobro as $f)
                                <option value="{{ $f->id }}">{{ $f->nombre }}</option>
                            @endforeach
                        </select>
                        @error('editFinanciadorId') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="{{ $labelBase }}">Estado</label>
                        <select x-model="estado" class="{{ $inputBase }}">
                            <option value="pendiente">Pendiente</option>
                            <option value="cobrado">Cobrado</option>
                            <option value="condonado">Condonado</option>
                        </select>
                        @error('editEstado') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                </div>

                {{-- Medio y fecha solo si el bloque queda cobrado: si entró plata, con qué y cuándo. --}}
                <div class="grid grid-cols-2 gap-3" x-show="estado === 'cobrado'" x-cloak>
                    <div>
                        <label class="{{ $labelBase }}">Medio de pago</label>
                        <select wire:model="editMedio" class="{{ $inputBase }}">
                            <option value="efectivo">Efectivo</option>
                            <option value="transferencia">Transferencia</option>
                        </select>
                        @error('editMedio') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="{{ $labelBase }}">Fecha</label>
                        <input type="date" wire:model="editFecha" class="{{ $inputBase }}">
                        @error('editFecha') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                </div>

                <div class="flex items-center justify-between border-t border-gray-100 pt-4">
                    {{-- Eliminar: el monto vuelve a "sin asignar" en la sesión (D-036). --}}
                    <button type="button" wire:click="eliminarCobro"
                        wire:confirm="¿Eliminar este cobro? El monto vuelve a quedar sin asignar en la sesión."
                        class="text-sm font-medium text-red-600 transition hover:text-red-800">
                        Eliminar
                    </button>
                    <div class="flex items-center gap-3">
                        <button type="button" wire:click="cerrarEditarCobro" class="text-sm text-gray-500 hover:text-gray-900">Cancelar</button>
                        <button type="submit" wire:loading.attr="disabled" wire:target="guardarEditarCobro"
                            class="rounded-lg bg-gray-900 px-4 py-2 text-sm font-medium text-white transition hover:bg-gray-800 disabled:cursor-not-allowed disabled:opacity-70">
                            Guardar cambios
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>
@endif
