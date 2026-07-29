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

    @if (session('ok'))
        <div class="mb-4 rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-800">{{ session('ok') }}</div>
    @endif

    @if (session('error'))
        <div class="mb-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">{{ session('error') }}</div>
    @endif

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
                    <thead class="border-b border-gray-200 bg-gray-50 text-left text-xs font-medium uppercase tracking-wide text-gray-600">
                        <tr>
                            <th class="px-4 py-3">Paciente</th>
                            <th class="px-4 py-3">Período</th>
                            <th class="px-4 py-3">Factura</th>
                            <th class="px-4 py-3 text-right">Monto</th>
                            <th class="px-4 py-3 text-right">Pendiente</th>
                            <th class="px-4 py-3">Cobro estimado</th>
                            <th class="px-4 py-3">Situación</th>
                            <th class="px-4 py-3">Acciones</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach ($grupo['filas'] as $fila)
                            @php
                                [$badgeTexto, $badgeClase] = $badges[$fila['situacion']];
                                $estadoGestion = $fila['presentacion']->estado_gestion;
                            @endphp
                            <tr>
                                <td class="px-4 py-3">
                                    <a href="{{ route('pacientes.ficha', $fila['paciente']) }}" class="text-gray-900 hover:underline">
                                        {{ $fila['paciente']->apellido }}, {{ $fila['paciente']->nombre }}
                                    </a>
                                </td>
                                <td class="px-4 py-3 text-gray-600">{{ ucfirst($fila['periodo']->translatedFormat('M Y')) }}</td>
                                <td class="px-4 py-3 text-gray-600">{{ $fila['presentacion']->factura?->numero ?? '—' }}</td>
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
                                <td class="px-4 py-3">
                                    <div class="flex items-center gap-3">
                                        @if ($estadoGestion === 'pendiente_facturacion')
                                            <button type="button" wire:click="abrirFacturar({{ $fila['presentacion']->id }})" class="text-xs font-medium text-gray-700 hover:text-gray-900 hover:underline">Facturar</button>
                                        @endif
                                        @if ($estadoGestion === 'facturado')
                                            <button type="button" wire:click="abrirPresentar({{ $fila['presentacion']->id }})" class="text-xs font-medium text-gray-700 hover:text-gray-900 hover:underline">Presentar</button>
                                            <button type="button" wire:click="abrirCobrar({{ $fila['presentacion']->id }})" class="text-xs font-medium text-emerald-700 hover:text-emerald-900 hover:underline">Cobrar</button>
                                        @endif
                                        @if ($estadoGestion === 'presentado')
                                            <button type="button" wire:click="abrirCobrar({{ $fila['presentacion']->id }})" class="text-xs font-medium text-emerald-700 hover:text-emerald-900 hover:underline">Cobrar</button>
                                        @endif
                                        @if (in_array($estadoGestion, ['pendiente_facturacion', 'facturado', 'presentado'], true))
                                            <button type="button" wire:click="abrirRechazar({{ $fila['presentacion']->id }})" class="text-xs font-medium text-red-600 hover:text-red-800 hover:underline">Rechazar</button>
                                        @endif
                                    </div>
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

    {{-- ================= MODAL DE GESTIÓN (facturar / presentar / cobrar / rechazar) =================
         Un solo modal que cambia de contenido segun $accionActiva, mismo patron que el modal de
         sesion de la ficha (D-021). Estado (cual presentacion, que accion) vive en el componente. --}}
    @if ($accionActiva && $presentacionActiva)
        @php
            $inputBase = 'w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-500';
            $labelBase = 'mb-1 block text-xs font-medium text-gray-600';
        @endphp
        <div class="fixed inset-0 z-40 flex items-start justify-center overflow-y-auto bg-gray-900/40 p-4 pt-16">
            <div class="w-full max-w-md rounded-xl border border-gray-200 bg-white shadow-lg" wire:key="modal-gestion">
                <div class="flex items-center justify-between border-b border-gray-100 px-5 py-3">
                    <div>
                        <h2 class="text-sm font-semibold text-gray-900">
                            @switch($accionActiva)
                                @case('facturar') Facturar presentación @break
                                @case('presentar') Presentar ante la obra social @break
                                @case('cobrar') Registrar cobro @break
                                @case('rechazar') Rechazar presentación @break
                            @endswitch
                        </h2>
                        <p class="text-xs text-gray-500">
                            {{ $presentacionActiva->paciente->apellido }}, {{ $presentacionActiva->paciente->nombre }}
                            · {{ $presentacionActiva->financiador->nombre }}
                            · {{ ucfirst($presentacionActiva->periodo->translatedFormat('M Y')) }}
                        </p>
                    </div>
                    <button type="button" wire:click="cerrarAccion" class="rounded p-1 text-gray-400 transition hover:bg-gray-100 hover:text-gray-900">
                        <x-icono name="equis" />
                    </button>
                </div>

                @if ($accionActiva === 'facturar')
                    <form wire:submit="facturar" class="space-y-4 px-5 py-4">
                        <div>
                            <label class="{{ $labelBase }}">Nº de factura</label>
                            <input type="text" wire:model="nro_factura" class="{{ $inputBase }}">
                            @error('nro_factura') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label class="{{ $labelBase }}">Fecha</label>
                            <input type="date" wire:model="fecha_facturacion" class="{{ $inputBase }}">
                            @error('fecha_facturacion') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                        </div>
                        <div class="flex items-center justify-end gap-3 border-t border-gray-100 pt-4">
                            <button type="button" wire:click="cerrarAccion" class="text-sm text-gray-500 hover:text-gray-900">Cancelar</button>
                            <button type="submit" wire:loading.attr="disabled" wire:target="facturar"
                                class="rounded-lg bg-gray-900 px-4 py-2 text-sm font-medium text-white transition hover:bg-gray-800 disabled:cursor-not-allowed disabled:opacity-70">
                                Facturar
                            </button>
                        </div>
                    </form>
                @elseif ($accionActiva === 'presentar')
                    <form wire:submit="presentar" class="space-y-4 px-5 py-4">
                        <div>
                            <label class="{{ $labelBase }}">Fecha de presentación</label>
                            <input type="date" wire:model="fecha_presentacion" class="{{ $inputBase }}">
                            @error('fecha_presentacion') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                        </div>
                        <div class="flex items-center justify-end gap-3 border-t border-gray-100 pt-4">
                            <button type="button" wire:click="cerrarAccion" class="text-sm text-gray-500 hover:text-gray-900">Cancelar</button>
                            <button type="submit" wire:loading.attr="disabled" wire:target="presentar"
                                class="rounded-lg bg-gray-900 px-4 py-2 text-sm font-medium text-white transition hover:bg-gray-800 disabled:cursor-not-allowed disabled:opacity-70">
                                Presentar
                            </button>
                        </div>
                    </form>
                @elseif ($accionActiva === 'cobrar')
                    <form wire:submit="cobrar" class="space-y-4 px-5 py-4">
                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label class="{{ $labelBase }}">Monto</label>
                                <input type="number" min="1" wire:model="monto_cobro" class="{{ $inputBase }}">
                                @error('monto_cobro') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                            </div>
                            <div>
                                <label class="{{ $labelBase }}">Fecha</label>
                                <input type="date" wire:model="fecha_cobro" class="{{ $inputBase }}">
                                @error('fecha_cobro') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                            </div>
                        </div>
                        <div>
                            <label class="{{ $labelBase }}">Medio de pago</label>
                            <select wire:model="medio_cobro" class="{{ $inputBase }}">
                                <option value="efectivo">Efectivo</option>
                                <option value="transferencia">Transferencia</option>
                            </select>
                            @error('medio_cobro') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                        </div>
                        <p class="text-xs text-gray-400">Facturado ${{ number_format($presentacionActiva->monto(), 0, ',', '.') }}. Si cobrás menos, el resto queda pendiente.</p>
                        <div class="flex items-center justify-end gap-3 border-t border-gray-100 pt-4">
                            <button type="button" wire:click="cerrarAccion" class="text-sm text-gray-500 hover:text-gray-900">Cancelar</button>
                            <button type="submit" wire:loading.attr="disabled" wire:target="cobrar"
                                class="rounded-lg bg-gray-900 px-4 py-2 text-sm font-medium text-white transition hover:bg-gray-800 disabled:cursor-not-allowed disabled:opacity-70">
                                Registrar cobro
                            </button>
                        </div>
                    </form>
                @elseif ($accionActiva === 'rechazar')
                    <form wire:submit="rechazar" class="space-y-4 px-5 py-4">
                        <div>
                            <label class="{{ $labelBase }}">Motivo <span class="text-gray-400">(opcional)</span></label>
                            <textarea wire:model="motivo_rechazo" rows="2" class="{{ $inputBase }}"></textarea>
                        </div>
                        <div class="flex items-center justify-end gap-3 border-t border-gray-100 pt-4">
                            <button type="button" wire:click="cerrarAccion" class="text-sm text-gray-500 hover:text-gray-900">Cancelar</button>
                            <button type="submit" wire:loading.attr="disabled" wire:target="rechazar"
                                class="rounded-lg bg-red-600 px-4 py-2 text-sm font-medium text-white transition hover:bg-red-700 disabled:cursor-not-allowed disabled:opacity-70">
                                Rechazar
                            </button>
                        </div>
                    </form>
                @endif
            </div>
        </div>
    @endif
</div>
