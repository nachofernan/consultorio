{{-- ================= MODAL DE PAGO ================= --}}
{{-- Cobro de una sesión puntual (con su pendiente prellenado) o anticipo suelto según
     $pagoSesionId (D-014/D-021). Recibe $sesiones y $pendientePorSesion para el encabezado,
     y los estilos $inputBase / $labelBase del scope del padre. --}}
@if ($mostrarPago)
    @php $sesionCobrada = $pagoSesionId ? $sesiones->firstWhere('id', $pagoSesionId) : null; @endphp
    <div class="fixed inset-0 z-40 flex items-start justify-center overflow-y-auto bg-gray-900/40 p-4 pt-16">
        <div class="w-full max-w-md rounded-xl border border-gray-200 bg-white shadow-lg" wire:key="modal-pago">
            <div class="flex items-center justify-between border-b border-gray-100 px-5 py-3">
                <div>
                    <h2 class="text-sm font-semibold text-gray-900">{{ $pagoEditandoId ? 'Corregir pago' : ($sesionCobrada ? 'Cobrar sesión' : 'Pago sin asociar') }}</h2>
                    @if ($pagoEditandoId)
                        <p class="text-xs text-gray-500">Corregí el monto, la fecha o el medio. El saldo se ajusta y el cambio queda auditado.</p>
                    @elseif ($sesionCobrada)
                        <p class="text-xs text-gray-500">
                            {{ $sesionCobrada->fecha_hora->format('d/m/Y H:i') }} · pendiente ${{ number_format($pendientePorSesion[$sesionCobrada->id] ?? 0, 0, ',', '.') }}
                        </p>
                    @else
                        <p class="text-xs text-gray-500">Queda como anticipo hasta que lo asocies a una sesión.</p>
                    @endif
                </div>
                <button type="button" wire:click="cerrarPago" class="rounded p-1 text-gray-400 transition hover:bg-gray-100 hover:text-gray-900">
                    <x-icono name="equis" />
                </button>
            </div>

            <form wire:submit="guardarPago" class="space-y-4 px-5 py-4">
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="{{ $labelBase }}">Monto</label>
                        <input type="number" min="1" wire:model="monto_pago" class="{{ $inputBase }}">
                        @error('monto_pago') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="{{ $labelBase }}">Fecha</label>
                        <input type="date" wire:model="fecha_pago" class="{{ $inputBase }}">
                        @error('fecha_pago') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                </div>

                <div>
                    <label class="{{ $labelBase }}">Medio de pago</label>
                    <select wire:model="medio_pago" class="{{ $inputBase }}">
                        <option value="efectivo">Efectivo</option>
                        <option value="transferencia">Transferencia</option>
                    </select>
                    @error('medio_pago') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                </div>

                {{-- Quién paga (D-023): aparece si hay ALGUNA institución detrás del paciente —su
                     pagador habitual o su cobertura—, aunque pague particular: una obra social
                     puede cubrir sesiones sueltas de un paciente que normalmente paga él (el origen
                     es una guía del corte, no una jaula; la verdad es el saldo total). Nombra al
                     pagador si lo hay, y si no a la cobertura. También se puede repartir de nuevo al
                     corregir un pago: corregir() mueve el origen (no lo audita, no toca el total). --}}
                @php $institucion = $paciente->pagadorFinanciador ?? $paciente->coberturaFinanciador; @endphp
                @if ($institucion !== null)
                    <div>
                        <label class="{{ $labelBase }}">Quién paga</label>
                        <select wire:model="origen_pago" class="{{ $inputBase }}">
                            <option value="paciente">El paciente</option>
                            <option value="financiador">{{ $institucion->nombre }}</option>
                        </select>
                        <p class="mt-1 text-xs text-gray-400">Parte lo cobrado entre el paciente y su institución.</p>
                        @error('origen_pago') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                @endif

                <div>
                    <label class="{{ $labelBase }}">Observaciones <span class="text-gray-400">(opcional)</span></label>
                    <textarea wire:model="observaciones_pago" rows="2" class="{{ $inputBase }}"></textarea>
                    @error('observaciones_pago') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                </div>

                <div class="flex items-center justify-end gap-3 border-t border-gray-100 pt-4">
                    <button type="button" wire:click="cerrarPago" class="text-sm text-gray-500 hover:text-gray-900">Cancelar</button>
                    <button type="submit" wire:loading.attr="disabled" wire:target="guardarPago"
                        class="rounded-lg bg-gray-900 px-4 py-2 text-sm font-medium text-white transition hover:bg-gray-800 disabled:cursor-not-allowed disabled:opacity-70">
                        {{ $pagoEditandoId ? 'Guardar cambios' : 'Registrar pago' }}
                    </button>
                </div>
            </form>
        </div>
    </div>
@endif
