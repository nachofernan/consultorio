<x-layouts.panel :title="'Inicio'">
    <h1 class="text-2xl font-semibold text-gray-900">Hola, {{ explode(' ', auth()->user()->name)[0] }}</h1>
    <p class="mt-1 text-sm text-gray-500">El tablero de cobros va a vivir acá. Por ahora, la ficha de pacientes.</p>

    <div class="mt-6 grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
        <a
            href="{{ route('pacientes.index') }}"
            class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm transition hover:border-gray-300 hover:shadow"
        >
            <div class="text-sm font-medium text-gray-900">Pacientes</div>
            <p class="mt-1 text-sm text-gray-500">Ver y cargar la ficha de cada paciente.</p>
        </a>
    </div>
</x-layouts.panel>
