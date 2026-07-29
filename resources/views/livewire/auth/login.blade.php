<div class="flex min-h-screen items-center justify-center px-4">
    <div class="w-full max-w-sm rounded-xl border border-gray-200 bg-white p-8 shadow-sm">
        <h1 class="mb-1 text-xl font-semibold text-gray-900">Consultorio</h1>
        <p class="mb-6 text-sm text-gray-500">Ingresá para continuar.</p>

        <form wire:submit="autenticar" class="space-y-4">
            <div>
                <label for="email" class="mb-1 block text-sm font-medium text-gray-700">Email</label>
                <input
                    type="email"
                    id="email"
                    wire:model="email"
                    wire:loading.attr="disabled"
                    wire:target="autenticar"
                    class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-500 disabled:bg-gray-50 disabled:opacity-60"
                    autofocus
                >
                @error('email')
                    <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="password" class="mb-1 block text-sm font-medium text-gray-700">Contraseña</label>
                <input
                    type="password"
                    id="password"
                    wire:model="password"
                    wire:loading.attr="disabled"
                    wire:target="autenticar"
                    class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-500 disabled:bg-gray-50 disabled:opacity-60"
                >
                @error('password')
                    <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                @enderror
            </div>

            <label class="flex items-center gap-2 text-sm text-gray-600">
                <input
                    type="checkbox"
                    wire:model="remember"
                    wire:loading.attr="disabled"
                    wire:target="autenticar"
                    class="rounded border-gray-300"
                >
                Recordarme
            </label>

            <button
                type="submit"
                wire:loading.attr="disabled"
                wire:target="autenticar"
                class="flex w-full items-center justify-center gap-2 rounded-lg bg-gray-900 px-4 py-2 text-sm font-medium text-white transition hover:bg-gray-800 disabled:cursor-not-allowed disabled:opacity-70"
            >
                <svg
                    wire:loading
                    wire:target="autenticar"
                    class="h-4 w-4 animate-spin"
                    xmlns="http://www.w3.org/2000/svg"
                    fill="none"
                    viewBox="0 0 24 24"
                >
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
                </svg>
                <span wire:loading.remove wire:target="autenticar">Ingresar</span>
                <span wire:loading wire:target="autenticar">Ingresando…</span>
            </button>
        </form>
    </div>
</div>
