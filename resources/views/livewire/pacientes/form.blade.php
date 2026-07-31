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
                        class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-500">
                    @error('nombre') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label for="apellido" class="mb-1 block text-sm font-medium text-gray-700">Apellido</label>
                    <input type="text" id="apellido" wire:model="apellido"
                        class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-500">
                    @error('apellido') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label for="dni" class="mb-1 block text-sm font-medium text-gray-700">DNI <span class="text-gray-400">(opcional)</span></label>
                    <input type="text" id="dni" wire:model="dni" inputmode="numeric"
                        class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-500">
                    @error('dni') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label for="fecha_nacimiento" class="mb-1 block text-sm font-medium text-gray-700">Fecha de nacimiento <span class="text-gray-400">(opcional)</span></label>
                    <input type="date" id="fecha_nacimiento" wire:model="fecha_nacimiento"
                        class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-500">
                    @error('fecha_nacimiento') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label for="telefono" class="mb-1 block text-sm font-medium text-gray-700">Teléfono <span class="text-gray-400">(opcional)</span></label>
                    <input type="text" id="telefono" wire:model="telefono"
                        class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-500">
                    @error('telefono') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label for="email" class="mb-1 block text-sm font-medium text-gray-700">Email <span class="text-gray-400">(opcional)</span></label>
                    <input type="email" id="email" wire:model="email"
                        class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-500">
                    @error('email') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                </div>
            </div>
        </div>

        <div class="rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
            @php
                $tipoLabel = [
                    'obra_social' => 'Obra social',
                    'prepaga' => 'Prepaga',
                    'ipross' => 'IPROSS',
                    'otro' => 'Otro',
                ];
            @endphp

            <div class="mb-4">
                <span class="mb-1 block text-sm font-medium text-gray-700">Cobertura y cobro</span>
                <p class="text-xs text-gray-400">
                    La cobertura es lo que tiene el paciente. Quién termina poniendo la plata de cada sesión se decide después, sobre cada cobro.
                </p>
            </div>

            @if ($financiadores->isEmpty())
                <p class="mb-4 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-700">
                    Todavía no cargaste financiadores.
                    <a href="{{ route('financiadores.crear') }}" class="font-medium underline">Cargá el primero</a> para poder asignar una cobertura.
                </p>
            @endif

            <div class="mb-4 grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div>
                    <label for="cobertura_financiador_id" class="mb-1 block text-sm font-medium text-gray-700">Cobertura <span class="text-gray-400">(opcional)</span></label>
                    <select id="cobertura_financiador_id" wire:model="cobertura_financiador_id"
                        class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-500">
                        <option value="">Sin cobertura (particular)</option>
                        @foreach ($financiadores as $financiador)
                            <option value="{{ $financiador->id }}">{{ $financiador->nombre }} · {{ $tipoLabel[$financiador->tipo] ?? $financiador->tipo }}</option>
                        @endforeach
                    </select>
                    @error('cobertura_financiador_id') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label for="frecuencia_atencion" class="mb-1 block text-sm font-medium text-gray-700">Frecuencia de atención <span class="text-gray-400">(opcional)</span></label>
                    <select id="frecuencia_atencion" wire:model="frecuencia_atencion"
                        class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-500">
                        <option value="">Sin definir</option>
                        <option value="semanal">1 × semana</option>
                        <option value="dos_semanales">2 × semana</option>
                        <option value="quincenal">1 × quincena</option>
                        <option value="mensual">1 × mes</option>
                    </select>
                    <p class="mt-1 text-xs text-gray-400">Referencia; la cadencia real la define cada sesión.</p>
                    @error('frecuencia_atencion') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                </div>
            </div>

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div>
                    <label for="estado" class="mb-1 block text-sm font-medium text-gray-700">Estado</label>
                    <select id="estado" wire:model="estado"
                        class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-500">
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
                        class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-500">
                        <option value="">—</option>
                        <option value="transferencia">Transferencia</option>
                        <option value="efectivo">Efectivo</option>
                    </select>
                    @error('forma_pago') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label for="arancel" class="mb-1 block text-sm font-medium text-gray-700">Arancel por sesión <span class="text-gray-400">(opcional)</span></label>
                    <div class="relative">
                        <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-sm text-gray-400">$</span>
                        <input type="number" id="arancel" wire:model="arancel" min="0" step="1000" inputmode="numeric"
                            class="w-full rounded-lg border border-gray-300 bg-white py-2 pl-7 pr-3 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-500">
                    </div>
                    <p class="mt-1 text-xs text-gray-400">Es el valor vigente: se congela en cada sesión al realizarse. Vacío = se ingresa a mano en cada alta.</p>
                    @error('arancel') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label for="copago" class="mb-1 block text-sm font-medium text-gray-700">Copago <span class="text-gray-400">(prepaga)</span></label>
                    <div class="relative">
                        <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-sm text-gray-400">$</span>
                        <input type="number" id="copago" wire:model="copago" min="0" step="1000" inputmode="numeric"
                            class="w-full rounded-lg border border-gray-300 bg-white py-2 pl-7 pr-3 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-500">
                    </div>
                    <p class="mt-1 text-xs text-gray-400">La parte fija que paga el paciente en prepaga. Dato de referencia.</p>
                    @error('copago') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label for="fecha_alta" class="mb-1 block text-sm font-medium text-gray-700">Fecha de alta <span class="text-gray-400">(opcional)</span></label>
                    <input type="date" id="fecha_alta" wire:model="fecha_alta"
                        class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-500">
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
                    class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-500"></textarea>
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
