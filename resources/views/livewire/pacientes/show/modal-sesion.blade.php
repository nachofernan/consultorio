{{-- ================= MODAL DE SESIÓN ================= --}}
{{-- Alta y edición completa de una sesión (D-021): fecha, estado, duración, valor y
     observaciones, más el borrado. Recibe $paciente, el mapa $estadoSesionLabel y los
     estilos $inputBase / $labelBase del scope del padre. --}}
@if ($mostrarSesion)
    <div class="fixed inset-0 z-40 flex items-start justify-center overflow-y-auto bg-gray-900/40 p-4 pt-16">
        <div class="w-full max-w-md rounded-xl border border-gray-200 bg-white shadow-lg" wire:key="modal-sesion">
            <div class="flex items-center justify-between border-b border-gray-100 px-5 py-3">
                <h2 class="text-sm font-semibold text-gray-900">{{ $sesionModalId ? 'Editar sesión' : 'Nueva sesión' }}</h2>
                <button type="button" wire:click="cerrarSesion" class="rounded p-1 text-gray-400 transition hover:bg-gray-100 hover:text-gray-900">
                    <x-icono name="equis" />
                </button>
            </div>

            <form wire:submit="guardarSesion" class="space-y-4 px-5 py-4">
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="{{ $labelBase }}">Fecha y hora</label>
                        <input type="datetime-local" wire:model="fecha_hora_sesion" class="{{ $inputBase }}">
                        @error('fecha_hora_sesion') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="{{ $labelBase }}">Estado</label>
                        <select wire:model="estado_sesion" class="{{ $inputBase }}">
                            @foreach (\App\Models\Sesion::ESTADOS as $e)
                                <option value="{{ $e }}">{{ $estadoSesionLabel[$e] }}</option>
                            @endforeach
                        </select>
                        @error('estado_sesion') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="{{ $labelBase }}">Duración (min)</label>
                        <input type="number" min="5" max="600" wire:model="duracion_sesion" class="{{ $inputBase }}">
                        @error('duracion_sesion') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="{{ $labelBase }}">Valor</label>
                        <input type="number" min="0" wire:model="valor_sesion" class="{{ $inputBase }}">
                        @error('valor_sesion') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                        <p class="mt-1 text-xs text-gray-400">
                            @if ($paciente->valorVigente() !== null)
                                Arancel del paciente: ${{ number_format($paciente->valorVigente(), 0, ',', '.') }}. Dejalo igual y el turno lo sigue si cambia.
                            @else
                                El paciente no tiene arancel cargado.
                            @endif
                        </p>
                    </div>
                </div>

                <div>
                    <label class="{{ $labelBase }}">Observaciones <span class="text-gray-400">(opcional)</span></label>
                    <textarea wire:model="observaciones_sesion" rows="2" class="{{ $inputBase }}"></textarea>
                    @error('observaciones_sesion') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                </div>

                <div class="flex items-center justify-between gap-3 border-t border-gray-100 pt-4">
                    <div>
                        @if ($sesionModalId)
                            <button
                                type="button"
                                wire:click="borrarSesion"
                                wire:confirm="¿Seguro que querés borrar esta sesión?"
                                class="inline-flex items-center gap-1.5 rounded-lg px-2 py-1.5 text-sm font-medium text-red-600 transition hover:bg-red-50"
                            >
                                <x-icono name="tacho" /> Borrar
                            </button>
                        @endif
                    </div>
                    <div class="flex items-center gap-3">
                        <button type="button" wire:click="cerrarSesion" class="text-sm text-gray-500 hover:text-gray-900">Cancelar</button>
                        <button type="submit" wire:loading.attr="disabled" wire:target="guardarSesion"
                            class="rounded-lg bg-gray-900 px-4 py-2 text-sm font-medium text-white transition hover:bg-gray-800 disabled:cursor-not-allowed disabled:opacity-70">
                            Guardar
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>
@endif
