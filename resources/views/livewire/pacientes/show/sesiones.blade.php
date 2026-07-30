{{-- ================= SESIONES ================= --}}
{{-- La tabla central de la ficha: cada sesión con su estado, valor, pendiente y cobrado, la
     edición inline de celda (lápiz), el cobro rápido y "Ver más" en Acciones, y el sub-row
     desplegable con los COBROS (bloques de imputación, D-029) — donde se cobra, condona o
     revierte cada bloque. Recibe $sesiones, $paciente, los mapas de estado de sesión y los
     arrays $pendientePorSesion / $cobradoPorSesion. --}}
<div class="mb-8">
    <div class="mb-4 flex items-center justify-between border-b border-gray-200 pb-2.5">
        <h2 class="flex items-center gap-2.5 text-base font-semibold text-gray-900 before:block before:h-4 before:w-1 before:rounded-full before:bg-terracota-600 before:content-['']">Sesiones</h2>
        <button
            type="button"
            wire:click="abrirNuevaSesion"
            class="inline-flex items-center gap-1.5 rounded-lg bg-gray-900 px-3 py-2 text-sm font-medium text-white transition hover:bg-gray-800"
        >
            <x-icono name="mas" class="h-4 w-4" /> Nueva sesión
        </button>
    </div>

    @php
        $cobroBadge = [
            'pendiente' => 'bg-amber-50 text-amber-700 ring-amber-600/20',
            'cobrado' => 'bg-emerald-50 text-emerald-700 ring-emerald-600/20',
            'condonado' => 'bg-gray-100 text-gray-500 ring-gray-500/20',
        ];
        $cobroLabel = ['pendiente' => 'Pendiente', 'cobrado' => 'Cobrado', 'condonado' => 'Condonado'];
    @endphp

    <div class="overflow-x-auto rounded-xl border border-gray-200 bg-white shadow-sm">
        <table class="min-w-full divide-y divide-gray-200 text-sm">
            <thead class="border-b border-gray-200 bg-gray-50 text-left text-xs font-medium uppercase tracking-wide text-gray-600">
                <tr>
                    {{-- Encabezados ordenables. El orden vive en la URL, así que el link
                         queda compartible y sobrevive al refresh. --}}
                    @foreach (['fecha' => 'Fecha', 'estado' => 'Estado', 'valor' => 'Valor', 'pendiente' => 'Pendiente', 'cobrado' => 'Cobrado'] as $campo => $titulo)
                        <th class="px-4 py-3">
                            <button type="button" wire:click="ordenarPor('{{ $campo }}')" class="inline-flex items-center gap-1 uppercase transition hover:text-gray-900">
                                {{ $titulo }}
                                @if ($orden === $campo)
                                    <x-icono name="flecha-{{ $dir === 'asc' ? 'arriba' : 'abajo' }}" class="h-3 w-3" />
                                @endif
                            </button>
                        </th>
                    @endforeach
                    <th class="px-4 py-3 text-right">Acciones</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse ($sesiones as $s)
                    @php
                        // Una sola regla visual para toda la fila: gris = todavía no es
                        // plata. No distingue previsto-derivado de previsto-fijado — eso
                        // se ve en el modal, que es donde importa.
                        $esPlata = $s->generaSaldo();
                        $tono = $esPlata ? 'text-gray-900' : 'text-gray-400';
                        $pendiente = $pendientePorSesion[$s->id] ?? 0;
                        $cobrado = $cobradoPorSesion[$s->id] ?? 0;
                        $tieneCobros = $s->cobros->isNotEmpty();
                    @endphp
                    <tr wire:key="sesion-{{ $s->id }}" class="hover:bg-gray-50/60">
                        <td class="whitespace-nowrap px-4 py-3 {{ $tono }}">{{ $s->fecha_hora->format('d/m/Y H:i') }}</td>

                        {{-- Estado: badge + lápiz. Al editar, select + guardar/cancelar. --}}
                        <td class="px-4 py-3">
                            @if ($filaEditando === $s->id && $campoEditando === 'estado')
                                <div class="flex items-center gap-1">
                                    <select wire:model="valorInline" class="rounded-lg border border-gray-300 bg-white px-2 py-1 text-xs focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-500">
                                        @foreach (\App\Models\Sesion::ESTADOS as $e)
                                            <option value="{{ $e }}">{{ $estadoSesionLabel[$e] }}</option>
                                        @endforeach
                                    </select>
                                    <button type="button" wire:click="guardarCelda" title="Guardar" class="rounded p-1 text-emerald-600 transition hover:bg-emerald-50">
                                        <x-icono name="check" />
                                    </button>
                                    <button type="button" wire:click="cancelarCelda" title="Cancelar" class="rounded p-1 text-gray-400 transition hover:bg-gray-100 hover:text-gray-700">
                                        <x-icono name="equis" />
                                    </button>
                                </div>
                                @error('valorInline') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                            @else
                                <div class="flex items-center gap-1.5">
                                    <span class="inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium ring-1 ring-inset {{ $estadoSesionBadge[$s->estado] ?? $estadoSesionBadge['programada'] }}">
                                        {{ $estadoSesionLabel[$s->estado] ?? $s->estado }}
                                    </span>
                                    <button type="button" wire:click="editarCelda({{ $s->id }}, 'estado')" title="Cambiar estado"
                                        class="rounded p-1 text-gray-400 transition hover:bg-gray-100 hover:text-gray-900">
                                        <x-icono name="lapiz" class="h-3.5 w-3.5" />
                                    </button>
                                </div>
                            @endif
                        </td>

                        {{-- Valor: número + lápiz. Al editar, input + guardar/cancelar. --}}
                        <td class="px-4 py-3">
                            @if ($filaEditando === $s->id && $campoEditando === 'valor')
                                <div class="flex items-center gap-1">
                                    <input type="number" wire:model="valorInline" class="w-24 rounded-lg border border-gray-300 bg-white px-2 py-1 text-xs focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-500">
                                    <button type="button" wire:click="guardarCelda" title="Guardar" class="rounded p-1 text-emerald-600 transition hover:bg-emerald-50">
                                        <x-icono name="check" />
                                    </button>
                                    <button type="button" wire:click="cancelarCelda" title="Cancelar" class="rounded p-1 text-gray-400 transition hover:bg-gray-100 hover:text-gray-700">
                                        <x-icono name="equis" />
                                    </button>
                                </div>
                                @error('valorInline') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                            @else
                                <div class="flex items-center gap-1.5">
                                    @if ($s->valorPrevisto() !== null)
                                        <span class="{{ $tono }}">${{ number_format($s->valorPrevisto(), 0, ',', '.') }}</span>
                                    @else
                                        <a href="{{ route('pacientes.editar', ['paciente' => $paciente, 'volver' => 'ficha']) }}" class="text-xs font-medium text-amber-600 hover:text-amber-800" wire:navigate>Sin arancel</a>
                                    @endif
                                    <button type="button" wire:click="editarCelda({{ $s->id }}, 'valor')" title="Corregir valor"
                                        class="rounded p-1 text-gray-400 transition hover:bg-gray-100 hover:text-gray-900">
                                        <x-icono name="lapiz" class="h-3.5 w-3.5" />
                                    </button>
                                </div>
                            @endif
                        </td>

                        {{-- Un turno que todavía no cobra no debe nada, tenga o no un número
                             cargado: el pendiente sigue el estado, no la presencia del valor. --}}
                        <td class="px-4 py-3">
                            @if (! $esPlata)
                                <span class="text-gray-400">—</span>
                            @elseif ($pendiente > 0)
                                <span class="font-medium text-red-600">${{ number_format($pendiente, 0, ',', '.') }}</span>
                            @else
                                <span class="text-gray-500">$0</span>
                            @endif
                        </td>

                        {{-- Cobrado: si la sesión tiene bloques, un chevron los despliega en el
                             sub-row para operarlos. Muestra lo ya cobrado (Σ bloques cobrado). --}}
                        <td class="px-4 py-3 {{ $tono }}">
                            @if ($esPlata && $tieneCobros)
                                <button type="button" wire:click="toggleCobros({{ $s->id }})"
                                    class="inline-flex items-center gap-1 rounded px-1 py-0.5 font-medium transition hover:bg-gray-100">
                                    <x-icono name="{{ $sesionCobrosAbierta === $s->id ? 'flecha-abajo' : 'chevron-derecha' }}" class="h-3.5 w-3.5 text-gray-400" />
                                    ${{ number_format($cobrado, 0, ',', '.') }}
                                </button>
                            @else
                                {{ $esPlata ? '$0' : '—' }}
                            @endif
                        </td>

                        {{-- Acciones al final de la fila: "+ Agregar cobro" (alta manual de un
                             bloque sobre la deuda de la sesión, D-034) —solo si la sesión es plata,
                             ocupa el lugar donde estaba el "$" de cobro rápido— y "Ver más", que
                             abre el modal con todos los detalles. Los bloques ya creados se cobran
                             desde el sub-row (chevron de "Cobrado"). --}}
                        <td class="px-4 py-3">
                            <div class="flex items-center justify-end gap-3">
                                @if ($esPlata)
                                    <button
                                        type="button"
                                        wire:click="abrirNuevoCobro({{ $s->id }})"
                                        title="Agregar un cobro a esta sesión"
                                        class="inline-flex items-center gap-1 rounded-lg px-1.5 py-1 text-xs font-medium text-emerald-700 transition hover:bg-emerald-50"
                                    >
                                        <x-icono name="mas" class="h-3.5 w-3.5" /> Agregar cobro
                                    </button>
                                @endif
                                <button
                                    type="button"
                                    wire:click="abrirDetalleSesion({{ $s->id }})"
                                    title="Ver todos los detalles de la sesión"
                                    class="text-xs font-medium text-gray-500 transition hover:text-gray-900 hover:underline"
                                >
                                    Ver más
                                </button>
                            </div>
                        </td>
                    </tr>

                    {{-- Sub-row de cobros (D-029): el chevron de "Cobrado" lo abre. Aquí viven
                         los bloques de esta sesión — quién, monto, estado, medio/fecha si entró —
                         con los botones para cobrar / condonar un bloque pendiente y revertir uno
                         ya asentado. --}}
                    @if ($sesionCobrosAbierta === $s->id)
                        <tr wire:key="cobros-{{ $s->id }}" class="bg-gray-50/60">
                            <td colspan="6" class="px-6 py-3">
                                <table class="min-w-full text-xs">
                                    <tbody class="divide-y divide-gray-200">
                                        @foreach ($s->cobros as $c)
                                            @php $quien = $c->financiador?->nombre ?? 'Paciente'; @endphp
                                            <tr wire:key="cobro-{{ $c->id }}">
                                                <td class="py-1.5 pr-3 text-gray-600">{{ $quien }}</td>
                                                <td class="py-1.5 pr-3 font-medium text-gray-900">${{ number_format((int) $c->monto, 0, ',', '.') }}</td>
                                                <td class="py-1.5 pr-3">
                                                    <span class="inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium ring-1 ring-inset {{ $cobroBadge[$c->estado] ?? $cobroBadge['pendiente'] }}">
                                                        {{ $cobroLabel[$c->estado] ?? $c->estado }}
                                                    </span>
                                                </td>
                                                <td class="py-1.5 pr-3 text-gray-500">
                                                    @if ($c->estado === 'cobrado')
                                                        {{ ucfirst($c->medio_pago) }} · {{ $c->fecha_cobro?->format('d/m/Y') }}
                                                    @endif
                                                </td>
                                                <td class="py-1.5 text-right">
                                                    <div class="flex items-center justify-end gap-2">
                                                        @if ($c->estado === 'pendiente')
                                                            <button type="button" wire:click="abrirCobro({{ $c->id }})"
                                                                class="rounded-md px-2 py-1 text-xs font-medium text-emerald-700 transition hover:bg-emerald-50">
                                                                Cobrar
                                                            </button>
                                                            <button type="button" wire:click="condonarCobro({{ $c->id }})"
                                                                wire:confirm="¿Condonar este bloque de ${{ number_format((int) $c->monto, 0, ',', '.') }}? Baja de la deuda sin que entre plata."
                                                                class="rounded-md px-2 py-1 text-xs font-medium text-gray-500 transition hover:bg-gray-100 hover:text-gray-800">
                                                                Condonar
                                                            </button>
                                                        @else
                                                            <button type="button" wire:click="revertirCobro({{ $c->id }})"
                                                                wire:confirm="¿Revertir este bloque a pendiente? Vuelve a sumar al saldo."
                                                                class="rounded-md px-2 py-1 text-xs font-medium text-gray-500 transition hover:bg-gray-100 hover:text-gray-800">
                                                                Revertir
                                                            </button>
                                                        @endif
                                                    </div>
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </td>
                        </tr>
                    @endif
                @empty
                    <tr>
                        <td colspan="6" class="px-4 py-8 text-center text-gray-500">Sin sesiones registradas.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
