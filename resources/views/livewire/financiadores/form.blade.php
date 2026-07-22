<div>
    @php $editando = $financiador !== null; @endphp

    <div class="mb-6 flex items-center gap-3">
        <a href="{{ route('financiadores.index') }}" class="text-sm text-gray-500 hover:text-gray-900">← Financiadores</a>
    </div>

    <h1 class="mb-6 text-2xl font-semibold text-gray-900">
        {{ $editando ? 'Editar financiador' : 'Nuevo financiador' }}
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
                    <label for="tipo" class="mb-1 block text-sm font-medium text-gray-700">Tipo</label>
                    <select id="tipo" wire:model="tipo"
                        class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-500">
                        <option value="obra_social">Obra social</option>
                        <option value="prepaga">Prepaga</option>
                        <option value="ipross">IPROSS</option>
                        <option value="otro">Otro</option>
                    </select>
                    @error('tipo') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                </div>
            </div>

            <div class="mt-4">
                <label for="observaciones" class="mb-1 block text-sm font-medium text-gray-700">Observaciones <span class="text-gray-400">(opcional)</span></label>
                <textarea id="observaciones" wire:model="observaciones" rows="3"
                    class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-500"></textarea>
                @error('observaciones') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
            </div>

            @if ($editando)
                <div class="mt-4">
                    <label class="flex items-center gap-2 text-sm text-gray-700">
                        <input type="checkbox" wire:model="activo" class="rounded border-gray-300">
                        Activo
                    </label>
                </div>
            @endif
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
                <span>{{ $editando ? 'Guardar cambios' : 'Crear financiador' }}</span>
            </button>
            <a href="{{ route('financiadores.index') }}" class="text-sm text-gray-500 hover:text-gray-900">Cancelar</a>
        </div>
    </form>
</div>
