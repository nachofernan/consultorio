{{-- ================= SESIONES ================= --}}
{{-- La tabla central de la ficha: cada sesión con su estado, valor y pendiente, la
     edición inline de celda (lápiz), la flecha de cobro y el sub-row desplegable de
     pagos (D-021/D-022). Recibe $sesiones, $paciente, los mapas de estado de sesión y
     los arrays $pendientePorSesion / $pagadoPorSesion / $excedentePorSesion. --}}
<div class="mb-8">
    <div class="mb-3 flex items-center justify-between">
        <h2 class="text-base font-semibold text-gray-900">Sesiones</h2>
        <button
            type="button"
            wire:click="abrirNuevaSesion"
            class="inline-flex items-center gap-1.5 rounded-lg bg-gray-900 px-3 py-2 text-sm font-medium text-white transition hover:bg-gray-800"
        >
            <x-icono name="mas" class="h-4 w-4" /> Nueva sesión
        </button>
    </div>

    <div class="overflow-x-auto rounded-xl border border-gray-200 bg-white shadow-sm">
        <table class="min-w-full divide-y divide-gray-200 text-sm">
            <thead class="bg-gray-50 text-left text-xs font-medium uppercase tracking-wide text-gray-500">
                <tr>
                    {{-- Encabezados ordenables. El orden vive en la URL, así que el link
                         queda compartible y sobrevive al refresh. --}}
                    @foreach (['fecha' => 'Fecha', 'estado' => 'Estado', 'valor' => 'Valor', 'pendiente' => 'Pendiente'] as $campo => $titulo)
                        <th class="px-4 py-3">
                            <button type="button" wire:click="ordenarPor('{{ $campo }}')" class="inline-flex items-center gap-1 uppercase transition hover:text-gray-900">
                                {{ $titulo }}
                                @if ($orden === $campo)
                                    <x-icono name="flecha-{{ $dir === 'asc' ? 'arriba' : 'abajo' }}" class="h-3 w-3" />
                                @endif
                            </button>
                        </th>
                    @endforeach
                    {{-- Columna del cobro: la flecha que pasa la plata del debe al haber. --}}
                    <th class="w-10 px-1 py-3"></th>
                    <th class="px-4 py-3">
                        <button type="button" wire:click="ordenarPor('pagado')" class="inline-flex items-center gap-1 uppercase transition hover:text-gray-900">
                            Pagado
                            @if ($orden === 'pagado')
                                <x-icono name="flecha-{{ $dir === 'asc' ? 'arriba' : 'abajo' }}" class="h-3 w-3" />
                            @endif
                        </button>
                    </th>
                    <th class="px-4 py-3">Observaciones</th>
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
                    @endphp
                    <tr wire:key="sesion-{{ $s->id }}" class="hover:bg-gray-50/60">
                        <td class="whitespace-nowrap px-4 py-3 {{ $tono }}">{{ $s->fecha_hora->format('d/m/Y H:i') }}</td>

                        {{-- Estado: badge + lápiz. Al editar, select + guardar/cancelar. --}}
                        <td class="px-4 py-3">
                            @if ($filaEditando === $s->id && $campoEditando === 'estado')
                                <div class="flex items-center gap-1">
                                    <select wire:model="valorInline" class="rounded-lg border border-gray-300 px-2 py-1 text-xs focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-500">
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
                                    <input type="number" wire:model="valorInline" class="w-24 rounded-lg border border-gray-300 px-2 py-1 text-xs focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-500">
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

                        {{-- El cobro, entre las dos columnas que conecta: la flecha pasa la
                             plata del debe al haber. Solo aparece si hay algo que pasar. --}}
                        <td class="w-10 px-1 py-3 text-center">
                            @if ($pendiente > 0)
                                <button
                                    type="button"
                                    wire:click="abrirCobro({{ $s->id }})"
                                    title="Cobrar ${{ number_format($pendiente, 0, ',', '.') }} de esta sesión"
                                    class="rounded-lg p-1.5 text-emerald-600 transition hover:bg-emerald-50"
                                >
                                    <x-icono name="flecha-derecha" />
                                </button>
                            @endif
                        </td>

                        {{-- Pagado: si hay pagos, un chevron los despliega en el sub-row.
                             El excedente (cobrado de más) sale en rojo al lado: avisa, no
                             bloquea — un pago de más es deliberado y queda a favor. --}}
                        <td class="px-4 py-3 {{ $tono }}">
                            @php $pagado = $pagadoPorSesion[$s->id] ?? 0; $excedente = $excedentePorSesion[$s->id] ?? 0; @endphp
                            @if ($esPlata && $pagado > 0)
                                <div class="flex items-center gap-1.5">
                                    <button type="button" wire:click="togglePagos({{ $s->id }})"
                                        class="inline-flex items-center gap-1 rounded px-1 py-0.5 font-medium transition hover:bg-gray-100">
                                        <x-icono name="{{ $sesionPagosAbierta === $s->id ? 'flecha-abajo' : 'chevron-derecha' }}" class="h-3.5 w-3.5 text-gray-400" />
                                        ${{ number_format($pagado, 0, ',', '.') }}
                                    </button>
                                    @if ($excedente > 0)
                                        <span class="rounded-full bg-red-50 px-1.5 py-0.5 text-xs font-medium text-red-600 ring-1 ring-inset ring-red-600/20"
                                            title="Se cobró ${{ number_format($excedente, 0, ',', '.') }} de más">
                                            +${{ number_format($excedente, 0, ',', '.') }}
                                        </span>
                                    @endif
                                </div>
                            @else
                                {{ $esPlata ? '$0' : '—' }}
                            @endif
                        </td>

                        <td class="max-w-xs truncate px-4 py-3 text-gray-500" title="{{ $s->observaciones }}">{{ $s->observaciones ?: '—' }}</td>

                        <td class="px-4 py-3">
                            <div class="flex items-center justify-end">
                                <button
                                    type="button"
                                    wire:click="abrirEdicionSesion({{ $s->id }})"
                                    title="Editar la sesión completa"
                                    class="rounded-lg p-1.5 text-gray-400 transition hover:bg-gray-100 hover:text-gray-900"
                                >
                                    <x-icono name="ajustes" />
                                </button>
                            </div>
                        </td>
                    </tr>

                    {{-- Sub-row de pagos (D-021/D-022): el chevron de "Pagado" lo abre. Aquí
                         viven los pagos de esta sesión, editables inline y borrables. Corregir
                         un cero de más se hace sobre la línea, no sobre el total derivado. --}}
                    @if ($sesionPagosAbierta === $s->id)
                        <tr wire:key="pagos-{{ $s->id }}" class="bg-gray-50/60">
                            <td colspan="8" class="px-6 py-3">
                                @if (($excedentePorSesion[$s->id] ?? 0) > 0)
                                    <p class="mb-2 text-xs font-medium text-red-600">
                                        Cobrado ${{ number_format($excedentePorSesion[$s->id], 0, ',', '.') }} por encima del valor de la sesión (${{ number_format((int) $s->valor_snapshot, 0, ',', '.') }}). Queda a favor del paciente.
                                    </p>
                                @endif
                                <table class="min-w-full text-xs">
                                    <tbody class="divide-y divide-gray-200">
                                        @foreach ($s->pagos->sortByDesc('fecha') as $p)
                                            <tr wire:key="subpago-{{ $p->id }}">
                                                @if ($pagoEditando === $p->id)
                                                    <td class="py-1.5 pr-3">
                                                        <input type="number" min="1" wire:model="monto_pago_edit" class="w-28 rounded-lg border border-gray-300 px-2 py-1 text-xs focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-500">
                                                        @error('monto_pago_edit') <p class="mt-1 text-red-600">{{ $message }}</p> @enderror
                                                    </td>
                                                    <td class="py-1.5 pr-3">
                                                        <input type="date" wire:model="fecha_pago_edit" class="rounded-lg border border-gray-300 px-2 py-1 text-xs focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-500">
                                                        @error('fecha_pago_edit') <p class="mt-1 text-red-600">{{ $message }}</p> @enderror
                                                    </td>
                                                    <td class="py-1.5 pr-3">
                                                        <select wire:model="medio_pago_edit" class="rounded-lg border border-gray-300 px-2 py-1 text-xs focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-500">
                                                            <option value="efectivo">Efectivo</option>
                                                            <option value="transferencia">Transferencia</option>
                                                        </select>
                                                    </td>
                                                    <td class="py-1.5 pr-3">
                                                        <input type="text" wire:model="observaciones_pago_edit" placeholder="Observaciones" class="w-full rounded-lg border border-gray-300 px-2 py-1 text-xs focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-500">
                                                    </td>
                                                    <td class="py-1.5 text-right">
                                                        <div class="flex items-center justify-end gap-1">
                                                            <button type="button" wire:click="guardarPagoEdit" title="Guardar" class="rounded p-1 text-emerald-600 transition hover:bg-emerald-50">
                                                                <x-icono name="check" class="h-4 w-4" />
                                                            </button>
                                                            <button type="button" wire:click="cancelarPagoEdit" title="Cancelar" class="rounded p-1 text-gray-400 transition hover:bg-gray-100 hover:text-gray-700">
                                                                <x-icono name="equis" class="h-4 w-4" />
                                                            </button>
                                                        </div>
                                                    </td>
                                                @else
                                                    <td class="py-1.5 pr-3 font-medium text-gray-900">${{ number_format((int) $p->monto, 0, ',', '.') }}</td>
                                                    <td class="py-1.5 pr-3 text-gray-600">{{ $p->fecha->format('d/m/Y') }}</td>
                                                    <td class="py-1.5 pr-3 text-gray-600">{{ ucfirst($p->medio_pago) }}</td>
                                                    <td class="py-1.5 pr-3 text-gray-500">{{ $p->observaciones ?: '—' }}</td>
                                                    <td class="py-1.5 text-right">
                                                        <div class="flex items-center justify-end gap-1">
                                                            <button type="button" wire:click="editarPago({{ $p->id }})" title="Corregir pago" class="rounded p-1 text-gray-400 transition hover:bg-gray-100 hover:text-gray-900">
                                                                <x-icono name="lapiz" class="h-3.5 w-3.5" />
                                                            </button>
                                                            <button type="button" wire:click="borrarPago({{ $p->id }})"
                                                                wire:confirm="¿Eliminar este pago de ${{ number_format((int) $p->monto, 0, ',', '.') }}?"
                                                                title="Eliminar pago" class="rounded p-1 text-gray-400 transition hover:bg-red-50 hover:text-red-600">
                                                                <x-icono name="tacho" class="h-3.5 w-3.5" />
                                                            </button>
                                                        </div>
                                                    </td>
                                                @endif
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </td>
                        </tr>
                    @endif
                @empty
                    <tr>
                        <td colspan="8" class="px-4 py-8 text-center text-gray-500">Sin sesiones registradas.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
