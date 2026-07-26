{{-- Encabezado de la ficha: nombre, estado del paciente, contacto y los chips de
     cobertura / pagador / arancel. Datos de presentación; recibe $paciente y los mapas
     $estadoBadge, $estadoLabel, $tipoLabel del scope del padre. --}}
<div class="mb-6 flex items-start justify-between gap-4">
    <div>
        <div class="flex items-center gap-3">
            <h1 class="text-2xl font-semibold text-gray-900">{{ $paciente->apellido }}, {{ $paciente->nombre }}</h1>
            <span class="inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium ring-1 ring-inset {{ $estadoBadge[$paciente->estado] ?? $estadoBadge['inactivo'] }}">
                {{ $estadoLabel[$paciente->estado] ?? $paciente->estado }}
            </span>
        </div>
        <p class="mt-1 text-sm text-gray-500">
            {{ $paciente->telefono ?: '—' }} · {{ $paciente->email ?: '—' }}
        </p>
        <div class="mt-2 flex flex-wrap items-center gap-2 text-xs">
            <span class="inline-flex items-center gap-1 rounded-full bg-gray-100 px-2.5 py-0.5 font-medium text-gray-700 ring-1 ring-inset ring-gray-500/20">
                Cobertura:
                @if ($paciente->coberturaFinanciador)
                    {{ $paciente->coberturaFinanciador->nombre }} · {{ $tipoLabel[$paciente->coberturaFinanciador->tipo] ?? $paciente->coberturaFinanciador->tipo }}
                @else
                    Particular
                @endif
            </span>
            <span class="inline-flex items-center gap-1 rounded-full bg-gray-100 px-2.5 py-0.5 font-medium text-gray-700 ring-1 ring-inset ring-gray-500/20">
                Paga: {{ $paciente->pagadorFinanciador?->nombre ?? 'Particular' }}
            </span>
            <span class="inline-flex items-center gap-1 rounded-full bg-gray-100 px-2.5 py-0.5 font-medium text-gray-700 ring-1 ring-inset ring-gray-500/20">
                Arancel:
                @if ($paciente->valorVigente() !== null)
                    ${{ number_format($paciente->valorVigente(), 0, ',', '.') }}
                @else
                    <a href="{{ route('pacientes.editar', ['paciente' => $paciente, 'volver' => 'ficha']) }}" class="font-semibold text-amber-600 hover:text-amber-800" wire:navigate>definilo</a>
                @endif
            </span>
        </div>
    </div>
    <a
        href="{{ route('pacientes.editar', ['paciente' => $paciente, 'volver' => 'ficha']) }}"
        class="shrink-0 rounded-lg border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 transition hover:bg-gray-50"
        wire:navigate
    >
        Editar paciente
    </a>
</div>
