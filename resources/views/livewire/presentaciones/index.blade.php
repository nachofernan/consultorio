<div class="mx-auto max-w-5xl px-4 py-8">
    @php
        $estadoLabel = [
            'creada' => 'Creada',
            'presentada' => 'Presentada',
            'cobrada' => 'Cobrada',
            'rechazada' => 'Rechazada',
        ];
        $estadoBadge = [
            'creada' => 'bg-gray-100 text-gray-600 ring-gray-500/20',
            'presentada' => 'bg-indigo-50 text-indigo-700 ring-indigo-600/20',
            'cobrada' => 'bg-emerald-50 text-emerald-700 ring-emerald-600/20',
            'rechazada' => 'bg-red-50 text-red-700 ring-red-600/20',
        ];
        $cobroText = [
            'pendiente' => 'text-amber-700',
            'cobrado' => 'text-emerald-700',
            'condonado' => 'text-gray-500',
        ];
        $cobroLabel = ['pendiente' => 'Pendiente', 'cobrado' => 'Cobrado', 'condonado' => 'Condonado'];
    @endphp

    <div class="mb-6">
        <h1 class="text-2xl font-semibold text-gray-900">Presentaciones</h1>
        <p class="mt-1 text-sm text-gray-500">
            Todos los lotes presentados a las obras sociales y prestadores. Armar, editar y mover
            el estado se hace desde la ficha del paciente.
        </p>
    </div>

    {{-- ================= BUSCADOR + FILTROS ================= --}}
    <div class="mb-4 flex flex-wrap items-center gap-3">
        <div class="relative flex-1 min-w-56">
            <input type="text" wire:model.live.debounce.300ms="busqueda"
                placeholder="Buscar por paciente o financiador…"
                class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-500">
        </div>
        <select wire:model.live="estado"
            class="rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-500">
            <option value="">Todos los estados</option>
            @foreach (\App\Models\Presentacion::ESTADOS as $e)
                <option value="{{ $e }}">{{ $estadoLabel[$e] ?? $e }}</option>
            @endforeach
        </select>
    </div>

    {{-- ================= LISTADO ================= --}}
    <div class="overflow-x-auto rounded-xl border border-gray-200 bg-white shadow-sm">
        <table class="min-w-full divide-y divide-gray-200 text-sm">
            <thead class="border-b border-gray-200 bg-gray-50 text-left text-xs font-medium uppercase tracking-wide text-gray-600">
                @php
                    $flecha = fn ($campo) => $orden === $campo ? ($dir === 'asc' ? '↑' : '↓') : '';
                @endphp
                <tr>
                    @foreach (['created_at' => 'Creación', 'periodo' => 'Período', 'paciente' => 'Paciente', 'financiador' => 'Financiador', 'estado' => 'Estado'] as $campo => $titulo)
                        <th class="px-4 py-3">
                            <button type="button" wire:click="ordenarPor('{{ $campo }}')"
                                class="inline-flex items-center gap-1 uppercase tracking-wide transition hover:text-gray-900">
                                {{ $titulo }}
                                <span class="text-gray-400">{{ $flecha($campo) }}</span>
                            </button>
                        </th>
                    @endforeach
                    <th class="px-4 py-3 text-right">
                        <button type="button" wire:click="ordenarPor('monto')"
                            class="inline-flex items-center gap-1 uppercase tracking-wide transition hover:text-gray-900">
                            <span class="text-gray-400">{{ $flecha('monto') }}</span>
                            Monto
                        </button>
                    </th>
                    <th class="px-4 py-3"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse ($presentaciones as $p)
                    <tr wire:key="presentacion-{{ $p->id }}" class="transition hover:bg-gray-50/70">
                        <td class="whitespace-nowrap px-4 py-3 text-gray-600">{{ $p->created_at->format('d/m/Y') }}</td>
                        <td class="whitespace-nowrap px-4 py-3 text-gray-600">
                            {{ $p->periodo !== null ? ucfirst($p->periodo->translatedFormat('M Y')) : 'Sin período' }}
                        </td>
                        <td class="px-4 py-3">
                            @if ($p->paciente !== null)
                                <a href="{{ route('pacientes.ficha', $p->paciente) }}" wire:navigate
                                    class="text-gray-900 hover:text-terracota-700 hover:underline">
                                    {{ $p->paciente->apellido }}, {{ $p->paciente->nombre }}
                                </a>
                            @else
                                <span class="text-gray-400">—</span>
                            @endif
                        </td>
                        {{-- El lote facturado se cuenta acá abajo: es el simétrico del paciente que el
                             listado de facturas muestra bajo el receptor. Responde "¿esto ya se
                             facturó?" sin una columna más. --}}
                        <td class="px-4 py-3">
                            <div class="text-gray-900">{{ $p->financiador?->nombre ?? '—' }}</div>
                            <div class="mt-0.5 text-xs text-gray-500">
                                @if ($p->factura !== null)
                                    Facturada · {{ $p->factura->numero ?? 'sin número' }}
                                @else
                                    Sin facturar
                                @endif
                            </div>
                        </td>
                        <td class="px-4 py-3">
                            <span class="inline-flex rounded-full px-2 py-0.5 text-xs font-medium ring-1 ring-inset {{ $estadoBadge[$p->estado] ?? '' }}">
                                {{ $estadoLabel[$p->estado] ?? $p->estado }}
                            </span>
                        </td>
                        <td class="whitespace-nowrap px-4 py-3 text-right font-medium text-gray-900 tabular-nums">
                            ${{ number_format((int) $p->cobros_sum_monto, 0, ',', '.') }}
                        </td>
                        <td class="whitespace-nowrap px-4 py-3 text-right">
                            <button type="button" wire:click="verDetalle({{ $p->id }})"
                                class="text-sm font-medium text-gray-500 transition hover:text-terracota-700 hover:underline">
                                Ver más
                            </button>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="px-4 py-10 text-center text-gray-500">
                            @if ($busqueda !== '' || $estado !== '')
                                No hay presentaciones que coincidan con el filtro.
                            @else
                                Todavía no se armó ninguna presentación.
                            @endif
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{-- ================= MODAL "VER MÁS" ================= --}}
    {{-- Solo lectura: muestra las sesiones que agrupa la presentación con cuánto se cobra de
         cada una y el estado del cobro. Mismo lenguaje visual que el sub-row de la ficha. --}}
    @if ($detalle !== null)
        <div class="fixed inset-0 z-40 flex items-start justify-center overflow-y-auto bg-gray-900/40 p-4 pt-16">
            <div class="w-full max-w-lg rounded-xl border border-gray-200 bg-white shadow-lg" wire:key="modal-detalle-{{ $detalle->id }}">
                <div class="flex items-start justify-between border-b border-gray-100 px-5 py-3">
                    <div>
                        <h2 class="text-sm font-semibold text-gray-900">{{ $detalle->financiador?->nombre ?? '—' }}</h2>
                        <p class="text-xs text-gray-500">
                            {{ $detalle->paciente !== null ? $detalle->paciente->apellido.', '.$detalle->paciente->nombre : '—' }}
                            ·
                            {{ $detalle->periodo !== null ? ucfirst($detalle->periodo->translatedFormat('M Y')) : 'Sin período' }}
                            <span class="ml-1 inline-flex rounded-full px-2 py-0.5 text-xs font-medium ring-1 ring-inset {{ $estadoBadge[$detalle->estado] ?? '' }}">
                                {{ $estadoLabel[$detalle->estado] ?? $detalle->estado }}
                            </span>
                        </p>
                    </div>
                    <button type="button" wire:click="cerrarDetalle" class="rounded p-1 text-gray-400 transition hover:bg-gray-100 hover:text-gray-900">
                        <x-icono name="equis" />
                    </button>
                </div>

                <div class="px-5 py-4">
                    <table class="min-w-full text-xs">
                        <tbody class="divide-y divide-gray-50">
                            @forelse ($detalle->cobros->sortBy(fn ($c) => optional($c->sesion)->fecha_hora) as $c)
                                <tr>
                                    <td class="py-1.5 pr-3 text-gray-600">
                                        {{ $c->sesion !== null ? $c->sesion->fecha_hora->format('d/m/Y') : 'Sesión —' }}
                                    </td>
                                    <td class="py-1.5 pr-3 font-medium text-gray-900">${{ number_format((int) $c->monto, 0, ',', '.') }}</td>
                                    <td class="py-1.5 pr-3">
                                        <span class="font-medium {{ $cobroText[$c->estado] ?? $cobroText['pendiente'] }}">
                                            {{ $cobroLabel[$c->estado] ?? $c->estado }}
                                        </span>
                                    </td>
                                    <td class="py-1.5 text-gray-500">
                                        @if ($c->estado === 'cobrado')
                                            {{ ucfirst($c->medio_pago) }} · {{ $c->fecha_cobro?->format('d/m/Y') }}
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td class="py-2 text-gray-400">Sin sesiones en esta presentación.</td></tr>
                            @endforelse
                        </tbody>
                        @if ($detalle->cobros->isNotEmpty())
                            <tfoot class="border-t border-gray-200">
                                <tr>
                                    <td class="py-2 text-xs font-semibold uppercase tracking-wide text-gray-500">Total</td>
                                    <td class="py-2 font-semibold text-gray-900">${{ number_format((int) $detalle->cobros->sum('monto'), 0, ',', '.') }}</td>
                                    <td colspan="2"></td>
                                </tr>
                            </tfoot>
                        @endif
                    </table>
                </div>

                <div class="flex items-center justify-end border-t border-gray-100 px-5 py-3">
                    <button type="button" wire:click="cerrarDetalle" class="text-sm text-gray-500 hover:text-gray-900">Cerrar</button>
                </div>
            </div>
        </div>
    @endif
</div>
