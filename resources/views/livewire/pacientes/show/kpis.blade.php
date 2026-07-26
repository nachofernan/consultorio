{{-- Las cuatro tarjetas de resumen: saldo, última sesión, frecuencia observada y
     variación de valor a 6 meses. Lecturas de presentación calculadas en render();
     recibe $saldo, $ultimaSesion, $frecuenciaObservada, $aumentos6Meses. --}}
<div class="mb-8 grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
    <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
        <div class="text-xs font-medium uppercase tracking-wide text-gray-500">Saldo</div>
        @if ($saldo > 0)
            <div class="mt-1 text-2xl font-semibold text-red-600">Debe ${{ number_format($saldo, 0, ',', '.') }}</div>
        @elseif ($saldo < 0)
            <div class="mt-1 text-2xl font-semibold text-green-600">A favor ${{ number_format(abs($saldo), 0, ',', '.') }}</div>
        @else
            <div class="mt-1 text-2xl font-semibold text-gray-500">Al día</div>
        @endif

        {{-- El split del saldo (D-023): sólo cuando hay algo de una institución de por medio.
             Para un particular el saldo ya es todo del paciente y esto no aporta. --}}
        @if ($pendienteInstitucion != 0)
            <div class="mt-2 space-y-0.5 border-t border-gray-100 pt-2 text-xs text-gray-500">
                <div class="flex justify-between gap-2">
                    <span>Del paciente</span>
                    <span class="font-medium text-gray-700">${{ number_format($deudaPaciente, 0, ',', '.') }}</span>
                </div>
                <div class="flex justify-between gap-2">
                    <span>Pendiente {{ $paciente->pagadorFinanciador?->nombre ?? 'institución' }}</span>
                    <span class="font-medium text-gray-700">${{ number_format($pendienteInstitucion, 0, ',', '.') }}</span>
                </div>
            </div>
        @endif
    </div>

    <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
        <div class="text-xs font-medium uppercase tracking-wide text-gray-500">Última sesión</div>
        @if ($ultimaSesion)
            <div class="mt-1 text-lg font-semibold text-gray-900">{{ $ultimaSesion->fecha_hora->format('d/m/Y') }}</div>
        @else
            <div class="mt-1 text-sm text-gray-400">Sin sesiones registradas</div>
        @endif
    </div>

    <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
        <div class="text-xs font-medium uppercase tracking-wide text-gray-500">Frecuencia observada</div>
        @if ($frecuenciaObservada !== null)
            <div class="mt-1 text-lg font-semibold text-gray-900">cada {{ number_format($frecuenciaObservada, 1) }} días</div>
        @else
            <div class="mt-1 text-sm text-gray-400">Sin datos suficientes</div>
        @endif
    </div>

    <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
        <div class="text-xs font-medium uppercase tracking-wide text-gray-500">Variación 6 meses</div>
        @if ($aumentos6Meses !== null)
            <div class="mt-1 text-lg font-semibold {{ $aumentos6Meses['monto'] > 0 ? 'text-amber-600' : 'text-gray-900' }}">
                {{ $aumentos6Meses['monto'] > 0 ? '+' : '' }}${{ number_format($aumentos6Meses['monto'], 0, ',', '.') }}
                <span class="text-sm font-normal text-gray-400">({{ number_format($aumentos6Meses['porcentaje'], 1) }}%)</span>
            </div>
        @else
            <div class="mt-1 text-sm text-gray-400">Sin cambios registrados</div>
        @endif
    </div>
</div>
