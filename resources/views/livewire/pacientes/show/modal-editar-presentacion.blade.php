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
        // Estado del cobro de cada sesión: mismo lenguaje visual que la tabla de sesiones.
        $cobroTextEdit = ['pendiente' => 'text-amber-700', 'cobrado' => 'text-emerald-700'];
        $cobroLabelEdit = ['pendiente' => 'Pendiente', 'cobrado' => 'Cobrado'];
        // Cuántos cobros pendientes tiene hoy el lote: el número que ofrece saldar el checkbox.
        $pendientesDelLote = $presentacionEditando->cobros->where('estado', 'pendiente')->count();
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
                        <label class="{{ $labelBase }}">Estado</label>
                        <select wire:model.live="editEstadoPresentacion" class="{{ $inputBase }}">
                            @foreach (\App\Models\Presentacion::ESTADOS as $e)
                                <option value="{{ $e }}">{{ $estadoLabelEdit[$e] ?? $e }}</option>
                            @endforeach
                        </select>
                        @error('editEstadoPresentacion') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="{{ $labelBase }}">Período <span class="text-gray-400">(opcional)</span></label>
                        <input type="month" wire:model="editPeriodoPresentacion" class="{{ $inputBase }}">
                        @error('editPeriodoPresentacion') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                </div>

                <label class="{{ $labelBase }}">Sesiones</label>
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
                            @php $estadoSesion = $estadoEditablePorSesion[$s->id] ?? 'pendiente'; @endphp
                            <label class="flex items-center justify-between gap-3 rounded-lg px-2 py-2 text-sm hover:bg-gray-50">
                                <span class="flex items-center gap-2">
                                    <input type="checkbox" wire:model="editSesionesPresentacion" value="{{ $s->id }}" class="rounded border-gray-300 text-gray-900 focus:ring-gray-500">
                                    {{ $s->fecha_hora->format('d/m/Y') }}
                                </span>
                                <span class="flex items-center gap-2">
                                    <span class="text-xs font-medium {{ $cobroTextEdit[$estadoSesion] ?? 'text-gray-500' }}">{{ $cobroLabelEdit[$estadoSesion] ?? ucfirst($estadoSesion) }}</span>
                                    <span class="text-gray-500">${{ number_format($montoEditablePorSesion[$s->id] ?? 0, 0, ',', '.') }}</span>
                                </span>
                            </label>
                        @endforeach
                    </div>
                @endif

                {{-- Cascada OPCIONAL: al pasar el lote a 'cobrada', ofrecer saldar sus cobros
                     pendientes. Nunca obligatorio: sin el tilde, 'cobrada' es solo la etiqueta. --}}
                @if ($editEstadoPresentacion === 'cobrada' && $pendientesDelLote > 0)
                    <div class="mt-4 rounded-lg border border-emerald-200 bg-emerald-50/60 px-3 py-3">
                        <label class="flex items-start gap-2.5 text-sm text-gray-700">
                            <input type="checkbox" wire:model.live="editSaldarCobros" class="mt-0.5 rounded border-gray-300 text-emerald-600 focus:ring-emerald-500">
                            <span>
                                Marcar también como cobrados los
                                <span class="font-semibold">{{ $pendientesDelLote }}</span>
                                cobro{{ $pendientesDelLote === 1 ? '' : 's' }} pendiente{{ $pendientesDelLote === 1 ? '' : 's' }} de este lote.
                            </span>
                        </label>

                        @if ($editSaldarCobros)
                            <div class="mt-3 grid grid-cols-2 gap-3 pl-7">
                                <div>
                                    <label class="{{ $labelBase }}">Fecha de cobro</label>
                                    <input type="date" wire:model="editSaldarFecha" class="{{ $inputBase }}">
                                    @error('editSaldarFecha') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                                </div>
                                <div>
                                    <label class="{{ $labelBase }}">Medio</label>
                                    <select wire:model="editSaldarMedio" class="{{ $inputBase }}">
                                        <option value="transferencia">Transferencia</option>
                                        <option value="efectivo">Efectivo</option>
                                    </select>
                                    @error('editSaldarMedio') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                                </div>
                            </div>
                        @endif
                    </div>
                @endif

                <div class="mt-4 flex items-center justify-between gap-3 border-t border-gray-100 pt-4">
                    <button type="button" wire:click="eliminarPresentacion"
                        wire:confirm="¿Eliminar esta presentación? Los cobros quedan, solo se suelta el lote."
                        class="text-sm text-red-600 transition hover:text-red-700">Eliminar presentación</button>
                    <div class="flex items-center gap-3">
                        <button type="button" wire:click="cerrarEditarPresentacion" class="text-sm text-gray-500 hover:text-gray-900">Cancelar</button>
                        <button type="submit" wire:loading.attr="disabled" wire:target="guardarEditarPresentacion"
                            class="rounded-lg bg-gray-900 px-4 py-2 text-sm font-medium text-white transition hover:bg-gray-800 disabled:cursor-not-allowed disabled:opacity-70">
                            Guardar cambios
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>
@endif
