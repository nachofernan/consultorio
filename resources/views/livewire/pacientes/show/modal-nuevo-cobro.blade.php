{{-- ================= MODAL DE ALTA DE COBRO ================= --}}
{{-- Alta MANUAL de un bloque (cobro) sobre la deuda de una sesión (D-034): monto, financiador
     (Paciente = null), estado (pendiente / cobrado) y —si nace cobrado— medio y fecha. El monto
     es libre: nada bloquea. Un asistente en vivo (Alpine) avisa cuánto falta para completar, si
     quedó justo, o cuánto se pasó. Recibe $sesionNuevoCobro (la sesión), $financiadoresCobro
     (opciones) y los estilos $inputBase / $labelBase del scope del padre. --}}
@if ($mostrarNuevoCobro && $sesionNuevoCobro)
    @php
        $valorSesion = (int) $sesionNuevoCobro->valor_snapshot;
        $yaAsignado = (int) $sesionNuevoCobro->cobros->sum('monto');
        $sinAsignar = $valorSesion - $yaAsignado;
    @endphp
    <div class="fixed inset-0 z-40 flex items-start justify-center overflow-y-auto bg-gray-900/40 p-4 pt-16">
        <div
            class="w-full max-w-md rounded-xl border border-gray-200 bg-white shadow-lg"
            wire:key="modal-nuevo-cobro"
            x-data="{
                sinAsignar: @js($sinAsignar),
                monto: $wire.entangle('nuevoMonto'),
                estado: $wire.entangle('nuevoEstadoCobro'),
                get restante() { return this.sinAsignar - (Number(this.monto) || 0); },
                fmt(n) { return Math.abs(n).toLocaleString('es-AR'); },
            }"
        >
            <div class="flex items-center justify-between border-b border-gray-100 px-5 py-3">
                <div>
                    <h2 class="text-sm font-semibold text-gray-900">Agregar cobro</h2>
                    <p class="text-xs text-gray-500">
                        {{ $sesionNuevoCobro->fecha_hora->format('d/m/Y') }} ·
                        Valor ${{ number_format($valorSesion, 0, ',', '.') }} ·
                        Sin asignar ${{ number_format($sinAsignar, 0, ',', '.') }}
                    </p>
                </div>
                <button type="button" wire:click="cerrarNuevoCobro" class="rounded p-1 text-gray-400 transition hover:bg-gray-100 hover:text-gray-900">
                    <x-icono name="equis" />
                </button>
            </div>

            <form wire:submit="guardarNuevoCobro" class="space-y-4 px-5 py-4">
                {{-- Monto + asistente en vivo. El input lo llevan Alpine (para el aviso instantáneo)
                     y Livewire (entangle) a la vez; el saldo real lo calcula el server al guardar. --}}
                <div>
                    <label class="{{ $labelBase }}">Monto</label>
                    <div class="relative">
                        <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-sm text-gray-400">$</span>
                        <input type="number" min="1" x-model.number="monto" class="{{ $inputBase }} pl-6">
                    </div>
                    @error('nuevoMonto') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror

                    {{-- El aviso: falta (ámbar), justo (verde) o de más (rojo). Nunca bloquea. --}}
                    <p class="mt-1.5 text-xs font-medium" x-show="restante > 0" x-cloak
                       :class="'text-amber-600'">
                        Faltan $<span x-text="fmt(restante)"></span> para completar la sesión.
                    </p>
                    <p class="mt-1.5 text-xs font-medium text-emerald-600" x-show="restante === 0" x-cloak>
                        Sesión completa.
                    </p>
                    <p class="mt-1.5 text-xs font-semibold text-red-600" x-show="restante < 0" x-cloak>
                        Se pasa $<span x-text="fmt(restante)"></span> del valor de la sesión.
                    </p>
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="{{ $labelBase }}">Financiador</label>
                        <select wire:model="nuevoFinanciadorId" class="{{ $inputBase }}">
                            <option value="">Paciente</option>
                            @foreach ($financiadoresCobro as $f)
                                <option value="{{ $f->id }}">{{ $f->nombre }}</option>
                            @endforeach
                        </select>
                        @error('nuevoFinanciadorId') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="{{ $labelBase }}">Estado</label>
                        <select x-model="estado" class="{{ $inputBase }}">
                            <option value="pendiente">Pendiente</option>
                            <option value="cobrado">Cobrado</option>
                        </select>
                        @error('nuevoEstadoCobro') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                </div>

                {{-- Medio y fecha solo si el bloque nace cobrado: si entró plata, con qué y cuándo. --}}
                <div class="grid grid-cols-2 gap-3" x-show="estado === 'cobrado'" x-cloak>
                    <div>
                        <label class="{{ $labelBase }}">Medio de pago</label>
                        <select wire:model="nuevoMedio" class="{{ $inputBase }}">
                            <option value="efectivo">Efectivo</option>
                            <option value="transferencia">Transferencia</option>
                        </select>
                        @error('nuevoMedio') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="{{ $labelBase }}">Fecha</label>
                        <input type="date" wire:model="nuevaFechaCobro" class="{{ $inputBase }}">
                        @error('nuevaFechaCobro') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                </div>

                <div class="flex items-center justify-end gap-3 border-t border-gray-100 pt-4">
                    <button type="button" wire:click="cerrarNuevoCobro" class="text-sm text-gray-500 hover:text-gray-900">Cancelar</button>
                    <button type="submit" wire:loading.attr="disabled" wire:target="guardarNuevoCobro"
                        class="rounded-lg bg-gray-900 px-4 py-2 text-sm font-medium text-white transition hover:bg-gray-800 disabled:cursor-not-allowed disabled:opacity-70">
                        Crear cobro
                    </button>
                </div>
            </form>
        </div>
    </div>
@endif
