<div>
    @php
        $estadoBadge = [
            'activo' => 'bg-green-50 text-green-700 ring-green-600/20',
            'pausado' => 'bg-amber-50 text-amber-700 ring-amber-600/20',
            'en_alta' => 'bg-blue-50 text-blue-700 ring-blue-600/20',
            'inactivo' => 'bg-gray-100 text-gray-500 ring-gray-500/20',
        ];
        $estadoLabel = [
            'activo' => 'Activo',
            'pausado' => 'Pausado',
            'en_alta' => 'En alta',
            'inactivo' => 'Inactivo',
        ];
        $tipoLabel = [
            'obra_social' => 'Obra social',
            'prepaga' => 'Prepaga',
            'ipross' => 'IPROSS',
            'otro' => 'Otro',
        ];
        // Los estados de la SESION son otro eje que los del paciente de arriba (D-020):
        // contestan "¿pasó y cobra?", no en qué momento del tratamiento está la persona.
        $estadoSesionLabel = [
            'programada' => 'Programada',
            'realizada' => 'Realizada',
            'cancelada' => 'Cancelada',
            'ausente' => 'Ausente',
        ];
        $estadoSesionBadge = [
            'programada' => 'bg-blue-50 text-blue-700 ring-blue-600/20',
            'realizada' => 'bg-emerald-50 text-emerald-700 ring-emerald-600/20',
            'cancelada' => 'bg-gray-100 text-gray-400 ring-gray-500/20',
            'ausente' => 'bg-rose-50 text-rose-700 ring-rose-600/20',
        ];
        $inputBase = 'w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-500';
        $labelBase = 'mb-1 block text-xs font-medium text-gray-600';
    @endphp

    <div class="mb-6 flex items-center gap-3">
        <a href="{{ route('pacientes.index') }}" class="text-sm text-gray-500 hover:text-gray-900" wire:navigate>← Volver al listado</a>
    </div>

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

    @if (session('ok'))
        <div class="mb-4 rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-800">{{ session('ok') }}</div>
    @endif

    @if (session('error'))
        <div class="mb-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">{{ session('error') }}</div>
    @endif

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

    {{-- ================= SESIONES ================= --}}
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

    {{-- ================= PAGOS ================= --}}
    <div>
        <div class="mb-3 flex items-center justify-between">
            {{-- Solo los anticipos: los pagos de una sesión viven en su sub-row (D-022). Un
                 anticipo no tiene fila donde vivir hasta que se asocia, así que su casa es acá. --}}
            <h2 class="text-base font-semibold text-gray-900">Pagos sin asociar</h2>
            <button
                type="button"
                wire:click="abrirAnticipo"
                class="inline-flex items-center gap-1.5 rounded-lg border border-gray-300 px-3 py-2 text-sm font-medium text-gray-700 transition hover:bg-gray-50"
            >
                <x-icono name="mas" class="h-4 w-4" /> Pago sin asociar
            </button>
        </div>

        <div class="overflow-x-auto rounded-xl border border-gray-200 bg-white shadow-sm">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50 text-left text-xs font-medium uppercase tracking-wide text-gray-500">
                    <tr>
                        <th class="px-4 py-3">Fecha</th>
                        <th class="px-4 py-3">Monto</th>
                        <th class="px-4 py-3">Medio</th>
                        <th class="px-4 py-3">Asociar a sesión</th>
                        <th class="px-4 py-3">Observaciones</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse ($anticipos as $p)
                        <tr wire:key="pago-{{ $p->id }}">
                            <td class="whitespace-nowrap px-4 py-3 text-gray-900">{{ $p->fecha->format('d/m/Y') }}</td>
                            <td class="px-4 py-3 font-medium text-gray-900">${{ number_format((int) $p->monto, 0, ',', '.') }}</td>
                            <td class="px-4 py-3 text-gray-600">{{ ucfirst($p->medio_pago) }}</td>
                            <td class="px-4 py-3 text-gray-600">
                                <div class="flex items-center gap-2">
                                    <select wire:model="sesionParaAnticipo.{{ $p->id }}" class="rounded-lg border border-gray-300 px-2 py-1 text-xs focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-500">
                                        <option value="">Asociar a sesión…</option>
                                        @foreach ($sesiones as $s)
                                            <option value="{{ $s->id }}">{{ $s->fecha_hora->format('d/m/Y') }} — ${{ number_format((int) $s->valorPrevisto(), 0, ',', '.') }}</option>
                                        @endforeach
                                    </select>
                                    <button type="button" wire:click="asociarAnticipo({{ $p->id }})" title="Asociar" class="rounded p-1 text-emerald-600 transition hover:bg-emerald-50">
                                        <x-icono name="check" />
                                    </button>
                                </div>
                                @error('sesionParaAnticipo.'.$p->id) <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                            </td>
                            <td class="px-4 py-3 text-gray-500">{{ $p->observaciones ?: '—' }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-4 py-8 text-center text-gray-500">Sin pagos sin asociar.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- ================= MODAL DE SESIÓN ================= --}}
    @if ($mostrarSesion)
        <div class="fixed inset-0 z-40 flex items-start justify-center overflow-y-auto bg-gray-900/40 p-4 pt-16">
            <div class="w-full max-w-md rounded-xl border border-gray-200 bg-white shadow-lg" wire:key="modal-sesion">
                <div class="flex items-center justify-between border-b border-gray-100 px-5 py-3">
                    <h2 class="text-sm font-semibold text-gray-900">{{ $sesionModalId ? 'Editar sesión' : 'Nueva sesión' }}</h2>
                    <button type="button" wire:click="cerrarSesion" class="rounded p-1 text-gray-400 transition hover:bg-gray-100 hover:text-gray-900">
                        <x-icono name="equis" />
                    </button>
                </div>

                <form wire:submit="guardarSesion" class="space-y-4 px-5 py-4">
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="{{ $labelBase }}">Fecha y hora</label>
                            <input type="datetime-local" wire:model="fecha_hora_sesion" class="{{ $inputBase }}">
                            @error('fecha_hora_sesion') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label class="{{ $labelBase }}">Estado</label>
                            <select wire:model="estado_sesion" class="{{ $inputBase }}">
                                @foreach (\App\Models\Sesion::ESTADOS as $e)
                                    <option value="{{ $e }}">{{ $estadoSesionLabel[$e] }}</option>
                                @endforeach
                            </select>
                            @error('estado_sesion') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="{{ $labelBase }}">Duración (min)</label>
                            <input type="number" min="5" max="600" wire:model="duracion_sesion" class="{{ $inputBase }}">
                            @error('duracion_sesion') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label class="{{ $labelBase }}">Valor</label>
                            <input type="number" min="0" wire:model="valor_sesion" class="{{ $inputBase }}">
                            @error('valor_sesion') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                            <p class="mt-1 text-xs text-gray-400">
                                @if ($paciente->valorVigente() !== null)
                                    Arancel del paciente: ${{ number_format($paciente->valorVigente(), 0, ',', '.') }}. Dejalo igual y el turno lo sigue si cambia.
                                @else
                                    El paciente no tiene arancel cargado.
                                @endif
                            </p>
                        </div>
                    </div>

                    <div>
                        <label class="{{ $labelBase }}">Observaciones <span class="text-gray-400">(opcional)</span></label>
                        <textarea wire:model="observaciones_sesion" rows="2" class="{{ $inputBase }}"></textarea>
                        @error('observaciones_sesion') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>

                    <div class="flex items-center justify-between gap-3 border-t border-gray-100 pt-4">
                        <div>
                            @if ($sesionModalId)
                                <button
                                    type="button"
                                    wire:click="borrarSesion"
                                    wire:confirm="¿Seguro que querés borrar esta sesión?"
                                    class="inline-flex items-center gap-1.5 rounded-lg px-2 py-1.5 text-sm font-medium text-red-600 transition hover:bg-red-50"
                                >
                                    <x-icono name="tacho" /> Borrar
                                </button>
                            @endif
                        </div>
                        <div class="flex items-center gap-3">
                            <button type="button" wire:click="cerrarSesion" class="text-sm text-gray-500 hover:text-gray-900">Cancelar</button>
                            <button type="submit" wire:loading.attr="disabled" wire:target="guardarSesion"
                                class="rounded-lg bg-gray-900 px-4 py-2 text-sm font-medium text-white transition hover:bg-gray-800 disabled:cursor-not-allowed disabled:opacity-70">
                                Guardar
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    @endif

    {{-- ================= MODAL DE PAGO ================= --}}
    @if ($mostrarPago)
        @php $sesionCobrada = $pagoSesionId ? $sesiones->firstWhere('id', $pagoSesionId) : null; @endphp
        <div class="fixed inset-0 z-40 flex items-start justify-center overflow-y-auto bg-gray-900/40 p-4 pt-16">
            <div class="w-full max-w-md rounded-xl border border-gray-200 bg-white shadow-lg" wire:key="modal-pago">
                <div class="flex items-center justify-between border-b border-gray-100 px-5 py-3">
                    <div>
                        <h2 class="text-sm font-semibold text-gray-900">{{ $sesionCobrada ? 'Cobrar sesión' : 'Pago sin asociar' }}</h2>
                        @if ($sesionCobrada)
                            <p class="text-xs text-gray-500">
                                {{ $sesionCobrada->fecha_hora->format('d/m/Y H:i') }} · pendiente ${{ number_format($pendientePorSesion[$sesionCobrada->id] ?? 0, 0, ',', '.') }}
                            </p>
                        @else
                            <p class="text-xs text-gray-500">Queda como anticipo hasta que lo asocies a una sesión.</p>
                        @endif
                    </div>
                    <button type="button" wire:click="cerrarPago" class="rounded p-1 text-gray-400 transition hover:bg-gray-100 hover:text-gray-900">
                        <x-icono name="equis" />
                    </button>
                </div>

                <form wire:submit="guardarPago" class="space-y-4 px-5 py-4">
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="{{ $labelBase }}">Monto</label>
                            <input type="number" min="1" wire:model="monto_pago" class="{{ $inputBase }}">
                            @error('monto_pago') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label class="{{ $labelBase }}">Fecha</label>
                            <input type="date" wire:model="fecha_pago" class="{{ $inputBase }}">
                            @error('fecha_pago') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                        </div>
                    </div>

                    <div>
                        <label class="{{ $labelBase }}">Medio de pago</label>
                        <select wire:model="medio_pago" class="{{ $inputBase }}">
                            <option value="efectivo">Efectivo</option>
                            <option value="transferencia">Transferencia</option>
                        </select>
                        @error('medio_pago') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label class="{{ $labelBase }}">Observaciones <span class="text-gray-400">(opcional)</span></label>
                        <textarea wire:model="observaciones_pago" rows="2" class="{{ $inputBase }}"></textarea>
                        @error('observaciones_pago') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>

                    <div class="flex items-center justify-end gap-3 border-t border-gray-100 pt-4">
                        <button type="button" wire:click="cerrarPago" class="text-sm text-gray-500 hover:text-gray-900">Cancelar</button>
                        <button type="submit" wire:loading.attr="disabled" wire:target="guardarPago"
                            class="rounded-lg bg-gray-900 px-4 py-2 text-sm font-medium text-white transition hover:bg-gray-800 disabled:cursor-not-allowed disabled:opacity-70">
                            Registrar pago
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif
</div>
