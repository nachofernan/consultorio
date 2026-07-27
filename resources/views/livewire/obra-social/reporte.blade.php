<div>
    <div class="mb-6">
        <h1 class="text-2xl font-semibold text-gray-900">Pendiente por obra social</h1>
        <p class="mt-1 text-sm text-gray-500">
            Lo que te deben las instituciones y en qué parte del circuito está cada presentación
            @if ($totalPendiente > 0)
                · <span class="font-medium text-amber-600">${{ number_format($totalPendiente, 0, ',', '.') }}</span> pendiente
            @endif
        </p>
    </div>

    @php
        // Cuánto suma cada balde de alerta, para el número grande de la tarjeta.
        $sumaFueraFecha = $alertas['porPresentarFueraDeFecha']->sum('pendiente');
        $sumaPorCobrar = $alertas['porCobrar']->sum('pendiente');
        $sumaVencidas = $alertas['vencidas']->sum('pendiente');

        // Cómo se ve cada situación en la tabla por institución.
        $badges = [
            'por_presentar' => ['Por presentar', 'bg-gray-100 text-gray-700'],
            'por_cobrar' => ['Por cobrar', 'bg-blue-100 text-blue-700'],
            'vencida' => ['Vencida', 'bg-red-100 text-red-700'],
            'rechazada' => ['Rechazada', 'bg-orange-100 text-orange-700'],
        ];
    @endphp

    {{-- Las tres alertas del roadmap (D-025 2d) --}}
    <div class="mb-8 grid grid-cols-1 gap-4 sm:grid-cols-3">
        <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
            <div class="text-xs font-medium uppercase tracking-wide text-gray-500">Por presentar fuera de fecha</div>
            @if ($alertas['porPresentarFueraDeFecha']->isNotEmpty())
                <div class="mt-1 text-2xl font-semibold text-red-600">{{ $alertas['porPresentarFueraDeFecha']->count() }}</div>
                <p class="mt-1 text-xs text-gray-400">${{ number_format($sumaFueraFecha, 0, ',', '.') }} · pasó el día límite</p>
            @else
                <div class="mt-1 text-2xl font-semibold text-gray-500">—</div>
                <p class="mt-1 text-xs text-gray-400">Todo presentado en fecha</p>
            @endif
        </div>

        <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
            <div class="text-xs font-medium uppercase tracking-wide text-gray-500">Por cobrar</div>
            @if ($alertas['porCobrar']->isNotEmpty())
                <div class="mt-1 text-2xl font-semibold text-blue-600">${{ number_format($sumaPorCobrar, 0, ',', '.') }}</div>
                <p class="mt-1 text-xs text-gray-400">{{ $alertas['porCobrar']->count() }} presentada{{ $alertas['porCobrar']->count() === 1 ? '' : 's' }}, en plazo</p>
            @else
                <div class="mt-1 text-2xl font-semibold text-gray-500">—</div>
                <p class="mt-1 text-xs text-gray-400">Nada esperando cobro</p>
            @endif
        </div>

        <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm">
            <div class="text-xs font-medium uppercase tracking-wide text-gray-500">Vencidas sin cobrar</div>
            @if ($alertas['vencidas']->isNotEmpty())
                <div class="mt-1 text-2xl font-semibold text-red-600">${{ number_format($sumaVencidas, 0, ',', '.') }}</div>
                <p class="mt-1 text-xs text-gray-400">{{ $alertas['vencidas']->count() }} pasó su fecha estimada</p>
            @else
                <div class="mt-1 text-2xl font-semibold text-gray-500">—</div>
                <p class="mt-1 text-xs text-gray-400">Nada vencido</p>
            @endif
        </div>
    </div>

    {{-- El detalle por institución (README §11) --}}
    @forelse ($porInstitucion as $grupo)
        <div class="mb-6">
            <div class="mb-3 flex items-center justify-between">
                <h2 class="text-base font-semibold text-gray-900">{{ $grupo['financiador']->nombre }}</h2>
                <span class="text-sm text-gray-500">${{ number_format($grupo['pendiente'], 0, ',', '.') }} pendiente</span>
            </div>

            <div class="overflow-x-auto rounded-xl border border-gray-200 bg-white shadow-sm">
                <table class="min-w-full divide-y divide-gray-200 text-sm">
                    <thead class="bg-gray-50 text-left text-xs font-medium uppercase tracking-wide text-gray-500">
                        <tr>
                            <th class="px-4 py-3">Paciente</th>
                            <th class="px-4 py-3">Período</th>
                            <th class="px-4 py-3">Factura</th>
                            <th class="px-4 py-3 text-right">Monto</th>
                            <th class="px-4 py-3 text-right">Pendiente</th>
                            <th class="px-4 py-3">Cobro estimado</th>
                            <th class="px-4 py-3">Situación</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach ($grupo['filas'] as $fila)
                            @php [$badgeTexto, $badgeClase] = $badges[$fila['situacion']]; @endphp
                            <tr>
                                <td class="px-4 py-3">
                                    <a href="{{ route('pacientes.ficha', $fila['paciente']) }}" class="text-gray-900 hover:underline">
                                        {{ $fila['paciente']->apellido }}, {{ $fila['paciente']->nombre }}
                                    </a>
                                </td>
                                <td class="px-4 py-3 text-gray-600">{{ ucfirst($fila['periodo']->translatedFormat('M Y')) }}</td>
                                <td class="px-4 py-3 text-gray-600">{{ $fila['presentacion']->nro_factura ?? '—' }}</td>
                                <td class="px-4 py-3 text-right text-gray-900">${{ number_format($fila['monto'], 0, ',', '.') }}</td>
                                <td class="px-4 py-3 text-right font-medium text-amber-600">${{ number_format($fila['pendiente'], 0, ',', '.') }}</td>
                                <td class="px-4 py-3 text-gray-600">
                                    @if ($fila['fechaCobroEstimada'])
                                        {{ $fila['fechaCobroEstimada']->translatedFormat('d/m/Y') }}
                                    @else
                                        <span class="text-gray-400">—</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3">
                                    <span class="inline-flex rounded-full px-2 py-0.5 text-xs font-medium {{ $badgeClase }}">{{ $badgeTexto }}</span>
                                    @if ($fila['fueraDeFecha'])
                                        <span class="ml-1 inline-flex rounded-full bg-red-100 px-2 py-0.5 text-xs font-medium text-red-700">Fuera de fecha</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @empty
        <div class="rounded-xl border border-dashed border-gray-300 bg-white p-10 text-center">
            <p class="text-sm text-gray-500">No hay nada pendiente de obras sociales.</p>
            <p class="mt-1 text-xs text-gray-400">Las presentaciones cobradas por completo salen de este reporte.</p>
        </div>
    @endforelse
</div>
