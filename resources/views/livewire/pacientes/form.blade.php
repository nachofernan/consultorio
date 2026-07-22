<div>
    @php $editando = $paciente !== null; @endphp

    <div class="mb-6 flex items-center gap-3">
        <a href="{{ route('pacientes.index') }}" class="text-sm text-gray-500 hover:text-gray-900">← Pacientes</a>
    </div>

    <h1 class="mb-6 text-2xl font-semibold text-gray-900">
        {{ $editando ? 'Editar paciente' : 'Nuevo paciente' }}
    </h1>

    <form wire:submit="save" class="max-w-2xl space-y-6">
        <div class="rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div>
                    <label for="nombre" class="mb-1 block text-sm font-medium text-gray-700">Nombre</label>
                    <input type="text" id="nombre" wire:model="nombre" autofocus
                        class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-500">
                    @error('nombre') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label for="apellido" class="mb-1 block text-sm font-medium text-gray-700">Apellido</label>
                    <input type="text" id="apellido" wire:model="apellido"
                        class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-500">
                    @error('apellido') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label for="telefono" class="mb-1 block text-sm font-medium text-gray-700">Teléfono <span class="text-gray-400">(opcional)</span></label>
                    <input type="text" id="telefono" wire:model="telefono"
                        class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-500">
                    @error('telefono') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label for="email" class="mb-1 block text-sm font-medium text-gray-700">Email <span class="text-gray-400">(opcional)</span></label>
                    <input type="email" id="email" wire:model="email"
                        class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-500">
                    @error('email') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                </div>
            </div>
        </div>

        <div class="rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
            <div class="mb-4">
                <span class="mb-1 block text-sm font-medium text-gray-700">Modalidad de cobro</span>
                <div class="flex items-center gap-2">
                    <span class="inline-flex items-center rounded-full bg-gray-100 px-2.5 py-0.5 text-xs font-medium text-gray-700 ring-1 ring-inset ring-gray-500/20">Particular</span>
                    <span class="text-xs text-gray-400">Las otras modalidades se habilitan al cargar los financiadores.</span>
                </div>
            </div>

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div>
                    <label for="estado" class="mb-1 block text-sm font-medium text-gray-700">Estado</label>
                    <select id="estado" wire:model="estado"
                        class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-500">
                        <option value="activo">Activo</option>
                        <option value="pausado">Pausado</option>
                        <option value="en_alta">En alta</option>
                        <option value="inactivo">Inactivo</option>
                    </select>
                    @error('estado') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label for="forma_pago" class="mb-1 block text-sm font-medium text-gray-700">Forma de pago <span class="text-gray-400">(opcional)</span></label>
                    <select id="forma_pago" wire:model="forma_pago"
                        class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-500">
                        <option value="">—</option>
                        <option value="transferencia">Transferencia</option>
                        <option value="efectivo">Efectivo</option>
                    </select>
                    @error('forma_pago') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label for="fecha_alta" class="mb-1 block text-sm font-medium text-gray-700">Fecha de alta <span class="text-gray-400">(opcional)</span></label>
                    <input type="date" id="fecha_alta" wire:model="fecha_alta"
                        class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-500">
                    @error('fecha_alta') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                </div>

                <div class="flex items-end">
                    <label class="flex items-center gap-2 text-sm text-gray-700">
                        <input type="checkbox" wire:model="solicita_factura" class="rounded border-gray-300">
                        Solicita factura
                    </label>
                </div>
            </div>

            <div class="mt-4">
                <label for="observaciones" class="mb-1 block text-sm font-medium text-gray-700">Observaciones <span class="text-gray-400">(opcional)</span></label>
                <textarea id="observaciones" wire:model="observaciones" rows="3"
                    class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-500"></textarea>
                @error('observaciones') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
            </div>
        </div>

        <div class="flex items-center gap-3">
            <button
                type="submit"
                wire:loading.attr="disabled"
                wire:target="save"
                class="flex items-center justify-center gap-2 rounded-lg bg-gray-900 px-4 py-2 text-sm font-medium text-white transition hover:bg-gray-800 disabled:cursor-not-allowed disabled:opacity-70"
            >
                <svg wire:loading wire:target="save" class="h-4 w-4 animate-spin" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
                </svg>
                <span>{{ $editando ? 'Guardar cambios' : 'Crear paciente' }}</span>
            </button>
            <a href="{{ route('pacientes.index') }}" class="text-sm text-gray-500 hover:text-gray-900">Cancelar</a>
        </div>
    </form>
</div>
