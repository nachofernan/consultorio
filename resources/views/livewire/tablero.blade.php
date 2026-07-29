<div>
    <div class="mb-6">
        <h1 class="text-2xl font-semibold text-gray-900">Hola, {{ explode(' ', auth()->user()->name)[0] }}</h1>
        <p class="mt-1 text-sm text-gray-500">Tu cobranza de un vistazo · {{ ucfirst($mes->translatedFormat('F Y')) }}</p>
    </div>

    <div class="mb-8 grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
            <div class="text-xs font-medium uppercase tracking-wide text-gray-500">Cobrado este mes</div>
            <div class="mt-1 text-2xl font-semibold text-green-600">${{ number_format($cobradoMes, 0, ',', '.') }}</div>
        </div>

        <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
            <div class="text-xs font-medium uppercase tracking-wide text-gray-500">Facturado este mes</div>
            <div class="mt-1 text-2xl font-semibold text-gray-900">${{ number_format($facturadoMes, 0, ',', '.') }}</div>
            @if ($facturadoMes > 0)
                <p class="mt-1 text-xs text-gray-400">Cobrado {{ round($cobradoMes / $facturadoMes * 100) }}% de lo facturado</p>
            @endif
        </div>

        <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
            <div class="text-xs font-medium uppercase tracking-wide text-gray-500">Me deben los pacientes</div>
            @if ($deudaTotal > 0)
                <div class="mt-1 text-2xl font-semibold text-red-600">${{ number_format($deudaTotal, 0, ',', '.') }}</div>
                <p class="mt-1 text-xs text-gray-400">{{ $deudores->count() }} {{ $deudores->count() === 1 ? 'paciente' : 'pacientes' }}</p>
            @else
                <div class="mt-1 text-2xl font-semibold text-gray-500">Al día</div>
                <p class="mt-1 text-xs text-gray-400">Nadie debe</p>
            @endif
            @if ($aFavorTotal > 0)
                <p class="mt-1 text-xs text-blue-600">${{ number_format($aFavorTotal, 0, ',', '.') }} a favor (anticipos)</p>
            @endif
        </div>

        <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
            <div class="text-xs font-medium uppercase tracking-wide text-gray-500">Pendiente de instituciones</div>
            @if ($pendienteInstituciones > 0)
                <div class="mt-1 text-2xl font-semibold text-amber-600">${{ number_format($pendienteInstituciones, 0, ',', '.') }}</div>
                <p class="mt-1 text-xs text-gray-400">Obras sociales y prepagas</p>
            @else
                <div class="mt-1 text-2xl font-semibold text-gray-500">—</div>
                <p class="mt-1 text-xs text-gray-400">Nada pendiente de OS/prepaga</p>
            @endif
        </div>
    </div>

    <div class="mb-8">
        <div class="mb-3 flex items-center justify-between">
            <h2 class="text-base font-semibold text-gray-900">Quién me debe</h2>
            <a href="{{ route('pacientes.index') }}" class="text-sm text-gray-500 hover:text-gray-900">Ver todos los pacientes →</a>
        </div>
        <div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="border-b border-gray-200 bg-gray-50 text-left text-xs font-medium uppercase tracking-wide text-gray-600">
                    <tr>
                        <th class="px-4 py-3">Paciente</th>
                        <th class="px-4 py-3 text-right">Debe</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse ($deudores as $fila)
                        <tr wire:key="deudor-{{ $fila['paciente']->id }}">
                            <td class="px-4 py-3">
                                <a href="{{ route('pacientes.ficha', $fila['paciente']) }}" class="font-medium text-gray-900 hover:underline">
                                    {{ $fila['paciente']->apellido }}, {{ $fila['paciente']->nombre }}
                                </a>
                            </td>
                            <td class="px-4 py-3 text-right font-semibold text-red-600">
                                ${{ number_format($fila['saldo'], 0, ',', '.') }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="2" class="px-4 py-8 text-center text-gray-500">Nadie te debe. Todo al día.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

</div>
