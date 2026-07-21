<x-layouts.app :title="'Dashboard'">
    <div class="flex min-h-screen flex-col items-center justify-center gap-6 px-4">
        <h1 class="text-2xl font-semibold text-gray-900">Hola, {{ explode(' ', auth()->user()->name)[0] }}</h1>

        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button
                type="submit"
                class="rounded-lg border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 transition hover:bg-gray-100"
            >
                Cerrar sesión
            </button>
        </form>
    </div>
</x-layouts.app>
