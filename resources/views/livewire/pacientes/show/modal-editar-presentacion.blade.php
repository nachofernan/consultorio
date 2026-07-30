{{-- ================= MODAL EDITAR PRESENTACIÓN ================= --}}
{{-- Edita una presentación ya armada: el estado, el período y las sesiones que agrupa. El
     financiador es el ancla y no cambia. Las sesiones candidatas son las que tienen un cobro de
     ese financiador ya en este lote o suelto. Recibe $presentacionEditando, $sesionesEditables y
     $montoEditablePorSesion. --}}
@if ($mostrarEditarPresentacion && $presentacionEditando !== null)
    @php
        $estadoLabelEdit = [
            'creada' => 'Creada',
            'presentada' => 'Presentada',
            'cobrada' => 'Cobrada',
            'rechazada' => 'Rechazada',
        ];
    @endphp
    <div class="fixed inset-0 z-40 flex items-start justify-center overflow-y-auto bg-gray-900/40 p-4 pt-16">
        <div class="w-full max-w-lg rounded-xl border border-gray-200 bg-white shadow-lg" wire:key="modal-editar-presentacion">
            <div class="flex items-center justify-between border-b border-gray-100 px-5 py-3">
                <div>
                    <h2 class="text-sm font-semibold text-gray-900">Editar presentación</h2>
                    <p class="text-xs text-gray-500">{{ $presentacionEditando->financiador->nombre }}</p>
                </div>
                <button type="button" wire:click="cerrarEditarPresentacion" class="rounded p-1 text-gray-400 transition hover:bg-gray-100 hover:text-gray-900">
                    <x-icono name="equis" />
                </button>
            </div>

            <form wire:submit="guardarEditarPresentacion" class="px-5 py-4">
                {{-- Estado y período --}}
                <div class="mb-4 grid grid-cols-2 gap-3">
                    <div>
                        <label class="mb-1 block text-xs font-medium text-gray-600">Estado</label>
                        <select wire:model="editEstadoPresentacion"
                            class="w-full rounded-lg border-gray-300 text-sm focus:border-gray-500 focus:ring-gray-500">
                            @foreach (\App\Models\Presentacion::ESTADOS as $e)
                                <option value="{{ $e }}">{{ $estadoLabelEdit[$e] ?? $e }}</option>
                            @endforeach
                        </select>
                        @error('editEstadoPresentacion') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-medium text-gray-600">Período <span class="text-gray-400">(opcional)</span></label>
                        <input type="month" wire:model="editPeriodoPresentacion"
                            class="w-full rounded-lg border-gray-300 text-sm focus:border-gray-500 focus:ring-gray-500">
                        @error('editPeriodoPresentacion') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                </div>

                <label class="mb-1 block text-xs font-medium text-gray-600">Sesiones</label>
                @error('editSesionesPresentacion') <p class="mb-2 text-xs text-red-600">{{ $message }}</p> @enderror

                @if ($sesionesEditables->isEmpty())
                    <p class="py-6 text-center text-sm text-gray-500">No hay sesiones para este financiador.</p>
                @else
                    <div class="max-h-72 space-y-1 overflow-y-auto">
                        @php $mesActual = null; @endphp
                        @foreach ($sesionesEditables as $s)
                            @php $mes = ucfirst($s->fecha_hora->translatedFormat('F Y')); @endphp
                            @if ($mes !== $mesActual)
                                <p class="px-2 pt-2 text-xs font-semibold uppercase tracking-wide text-gray-400">{{ $mes }}</p>
                                @php $mesActual = $mes; @endphp
                            @endif
                            <label class="flex items-center justify-between gap-3 rounded-lg px-2 py-2 text-sm hover:bg-gray-50">
                                <span class="flex items-center gap-2">
                                    <input type="checkbox" wire:model="editSesionesPresentacion" value="{{ $s->id }}" class="rounded border-gray-300 text-gray-900 focus:ring-gray-500">
                                    {{ $s->fecha_hora->format('d/m/Y') }}
                                </span>
                                <span class="text-gray-500">se cobra ${{ number_format($montoEditablePorSesion[$s->id] ?? 0, 0, ',', '.') }}</span>
                            </label>
                        @endforeach
                    </div>
                @endif

                <div class="mt-4 flex items-center justify-end gap-3 border-t border-gray-100 pt-4">
                    <button type="button" wire:click="cerrarEditarPresentacion" class="text-sm text-gray-500 hover:text-gray-900">Cancelar</button>
                    <button type="submit" wire:loading.attr="disabled" wire:target="guardarEditarPresentacion"
                        class="rounded-lg bg-gray-900 px-4 py-2 text-sm font-medium text-white transition hover:bg-gray-800 disabled:cursor-not-allowed disabled:opacity-70">
                        Guardar cambios
                    </button>
                </div>
            </form>
        </div>
    </div>
@endif
