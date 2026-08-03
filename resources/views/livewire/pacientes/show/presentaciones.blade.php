{{-- ================= PRESENTACIONES ================= --}}
{{-- Los lotes que el paciente le presenta a sus obras sociales / prestadores. Cada
     presentación es una fila con su total y, debajo, el listado de sesiones que agrupa con
     cuánto se cobra de cada una. Los estados (creada → presentada → cobrada / rechazada) son
     etiquetas: el botón cambia el estado, todavía no mueve plata. Recibe $presentaciones,
     $financiadoresPresentacion (para habilitar el armado) y los datos del modal. --}}
<div class="mb-8">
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
        // Estado del cobro de cada sesión: mismo lenguaje visual que la tabla de sesiones.
        $cobroText = [
            'pendiente' => 'text-amber-700',
            'cobrado' => 'text-emerald-700',
            'condonado' => 'text-gray-500',
        ];
        $cobroLabel = ['pendiente' => 'Pendiente', 'cobrado' => 'Cobrado', 'condonado' => 'Condonado'];
    @endphp

    <div class="mb-4 flex items-center justify-between border-b border-gray-200 pb-2.5">
        <h2 class="flex items-center gap-2.5 text-base font-semibold text-gray-900 before:block before:h-4 before:w-1 before:rounded-full before:bg-terracota-600 before:content-['']">Presentaciones</h2>
        @if ($financiadoresPresentacion->isNotEmpty())
            <button
                type="button"
                wire:click="abrirPresentacion"
                class="inline-flex items-center gap-1.5 rounded-lg border border-gray-300 px-3 py-2 text-sm font-medium text-gray-700 transition hover:bg-gray-50"
            >
                <x-icono name="mas" class="h-4 w-4" /> Armar presentación
            </button>
        @endif
    </div>

    @if ($financiadoresPresentacion->isEmpty())
        <p class="mb-3 text-sm text-gray-400">Este paciente no tiene financiador para presentar.</p>
    @endif

    @forelse ($presentaciones as $p)
        <div class="mb-3 overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm" wire:key="presentacion-{{ $p->id }}">
            {{-- Cabecera de la presentación: período y prestadora en texto, el estado como pill. El
                 estado se cambia solo desde el modal de edición (el lápiz), no con acciones rápidas. --}}
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-100 px-4 py-3">
                <div class="flex items-center gap-2 text-sm">
                    <span class="font-medium text-gray-900">
                        {{ $p->periodo !== null ? ucfirst($p->periodo->translatedFormat('M Y')) : 'Sin período' }}
                    </span>
                    <span class="text-gray-300">·</span>
                    <span class="text-gray-600">{{ $p->financiador->nombre }}</span>
                    <span class="inline-flex rounded-full px-2 py-0.5 text-xs font-medium ring-1 ring-inset {{ $estadoBadge[$p->estado] }}">
                        {{ $estadoLabel[$p->estado] }}
                    </span>
                </div>

                <div class="flex items-center gap-2">
                    <span class="text-sm font-semibold text-gray-900">${{ number_format($p->cobros->sum('monto'), 0, ',', '.') }}</span>

                    @if ($p->factura !== null)
                        {{-- El lote ya se facturó (0 o 1 factura): misma silueta que el botón "Facturar"
                             al que reemplaza —es una acción, abre el detalle del comprobante—, no una
                             pill de estado. El check y la etiqueta cuentan que ya está hecho. --}}
                        <button type="button" wire:click="abrirVerFactura({{ $p->factura->id }})"
                            title="Factura {{ $p->factura->numero ?? 'sin número' }} · ${{ number_format($p->factura->monto, 0, ',', '.') }}"
                            class="inline-flex items-center gap-1 rounded-md border border-gray-300 px-2 py-1 text-xs font-medium text-gray-500 transition hover:bg-gray-50 hover:text-gray-900">
                            <x-icono name="check" class="h-3 w-3" /> Facturada
                        </button>
                    @else
                        <button type="button" wire:click="abrirFacturarPresentacion({{ $p->id }})"
                            class="rounded-md border border-gray-300 px-2 py-1 text-xs font-medium text-gray-700 transition hover:bg-gray-50">
                            Facturar
                        </button>
                    @endif

                    <button type="button" wire:click="abrirEditarPresentacion({{ $p->id }})" title="Editar presentación"
                        class="rounded p-1.5 text-gray-400 transition hover:bg-gray-100 hover:text-gray-900">
                        <x-icono name="lapiz" class="h-3.5 w-3.5" />
                    </button>
                </div>
            </div>

            {{-- Sesiones que agrupa: fecha, monto, estado del cobro y —si entró— la forma. Compacto,
                 alineado al sub-row de la tabla de sesiones. --}}
            <table class="min-w-full text-xs">
                <tbody class="divide-y divide-gray-50">
                    @forelse ($p->cobros->sortBy(fn ($c) => optional($c->sesion)->fecha_hora) as $c)
                        <tr>
                            <td class="px-4 py-1.5 text-gray-600 w-2/10">
                                {{ $c->sesion !== null ? $c->sesion->fecha_hora->format('d/m/Y') : 'Sesión —' }}
                            </td>
                            <td class="px-4 py-1.5 font-medium text-gray-900 w-2/10">${{ number_format((int) $c->monto, 0, ',', '.') }}</td>
                            <td class="px-4 py-1.5 w-2/10">
                                <span class="font-medium {{ $cobroText[$c->estado] ?? $cobroText['pendiente'] }}">
                                    {{ $cobroLabel[$c->estado] ?? $c->estado }}
                                </span>
                            </td>
                            <td class="px-4 py-1.5 text-gray-500 w-4/10">
                                @if ($c->estado === 'cobrado')
                                    {{ ucfirst($c->medio_pago) }} · {{ $c->fecha_cobro?->format('d/m/Y') }}
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td class="px-4 py-2 text-gray-400">Sin sesiones en esta presentación.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    @empty
        <div class="rounded-xl border border-gray-200 bg-white px-4 py-8 text-center text-sm text-gray-500 shadow-sm">
            Sin presentaciones armadas.
        </div>
    @endforelse
</div>
