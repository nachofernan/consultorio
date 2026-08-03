<div class="mx-auto max-w-5xl px-4 py-8">
    @php
        $estadoLabelFacturasIndex = ['creada' => 'Creada', 'presentada' => 'Presentada', 'cobrada' => 'Cobrada'];
        $estadoBadgeFacturasIndex = [
            'creada' => 'bg-gray-100 text-gray-600 ring-gray-500/20',
            'presentada' => 'bg-indigo-50 text-indigo-700 ring-indigo-600/20',
            'cobrada' => 'bg-emerald-50 text-emerald-700 ring-emerald-600/20',
        ];
    @endphp

    <div class="mb-6">
        <h1 class="text-2xl font-semibold text-gray-900">Facturas</h1>
        <p class="mt-1 text-sm text-gray-500">
            El registro de comprobantes emitidos, a particular y a obra social. Emitir y editar
            se hacen desde la ficha del paciente.
        </p>
    </div>

    {{-- ================= BANDEJA "POR FACTURAR" ================= --}}
    {{-- Pacientes que piden factura y tienen sesiones facturables sueltas: el recordatorio
         de emitir para que puedan pedir el reintegro. --}}
    @if ($porFacturar->isNotEmpty())
        <div class="mb-8 rounded-xl border border-amber-200 bg-amber-50 p-4">
            <h2 class="mb-3 text-sm font-semibold text-amber-800">Por facturar</h2>
            <div class="space-y-2">
                @foreach ($porFacturar as $fila)
                    <a href="{{ route('pacientes.ficha', $fila['paciente']) }}" wire:navigate
                        class="flex items-center justify-between gap-3 rounded-lg bg-white px-3 py-2 text-sm shadow-sm ring-1 ring-amber-100 transition hover:ring-amber-300">
                        <span class="font-medium text-gray-900">{{ $fila['paciente']->apellido }}, {{ $fila['paciente']->nombre }}</span>
                        <span class="text-gray-500">
                            {{ $fila['cantidad'] }} {{ $fila['cantidad'] === 1 ? 'sesión' : 'sesiones' }} · ${{ number_format($fila['total'], 0, ',', '.') }}
                        </span>
                    </a>
                @endforeach
            </div>
        </div>
    @endif

    {{-- ================= BUSCADOR + FILTROS ================= --}}
    <div class="mb-4 flex flex-wrap items-center gap-3">
        <div class="relative flex-1 min-w-56">
            <input type="text" wire:model.live.debounce.300ms="busqueda"
                placeholder="Buscar por paciente, financiador o número…"
                class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-500">
        </div>
        <select wire:model.live="receptor"
            class="rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-500">
            <option value="">Todos los receptores</option>
            <option value="paciente">Paciente</option>
            <option value="financiador">Institución</option>
        </select>
        <select wire:model.live="estado"
            class="rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-500">
            <option value="">Todos los estados</option>
            @foreach (\App\Models\Factura::ESTADOS as $e)
                <option value="{{ $e }}">{{ $estadoLabelFacturasIndex[$e] ?? $e }}</option>
            @endforeach
        </select>
    </div>

    {{-- ================= LISTADO DE FACTURAS EMITIDAS ================= --}}
    <div class="overflow-x-auto rounded-xl border border-gray-200 bg-white shadow-sm">
        <table class="min-w-full divide-y divide-gray-200 text-sm">
            <thead class="border-b border-gray-200 bg-gray-50 text-left text-xs font-medium uppercase tracking-wide text-gray-600">
                @php
                    $flecha = fn ($campo) => $orden === $campo ? ($dir === 'asc' ? '↑' : '↓') : '';
                @endphp
                <tr>
                    @foreach (['fecha_emision' => 'Fecha', 'numero' => 'Comprobante', 'receptor' => 'Receptor', 'estado' => 'Estado'] as $campo => $titulo)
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
                @forelse ($facturas as $f)
                    @php
                        $esInstitucional = $f->financiador_id !== null;
                        $cantidadSesiones = $f->presentacion_id !== null
                            ? $f->presentacion->cobros->pluck('sesion_id')->unique()->count()
                            : $f->cobros->pluck('sesion_id')->unique()->count();
                    @endphp
                    <tr wire:key="factura-{{ $f->id }}" class="transition hover:bg-gray-50/70">
                        <td class="whitespace-nowrap px-4 py-3 text-gray-900">{{ $f->fecha_emision->format('d/m/Y') }}</td>
                        {{-- Comprobante: el número no se parte nunca (es un identificador), y el tipo
                             fiscal baja a la segunda línea en vez de ocupar una columna entera. --}}
                        <td class="whitespace-nowrap px-4 py-3">
                            <div class="text-gray-900 tabular-nums">{{ $f->numero ?? '—' }}</div>
                            <div class="mt-0.5 text-xs text-gray-400">{{ $f->tipo !== null ? 'Tipo '.$f->tipo : '—' }}</div>
                        </td>
                        {{-- Receptor: quién figura en el comprobante arriba, el contexto abajo. La
                             institucional cuelga del paciente de su presentación (paciente_id es null
                             por diseño); la particular dice "Particular". Sin badge: la segunda línea
                             ya distingue los dos casos y la pill queda libre para el estado. --}}
                        <td class="px-4 py-3">
                            @if ($f->paciente !== null)
                                <a href="{{ route('pacientes.ficha', $f->paciente) }}" wire:navigate
                                    class="text-gray-900 hover:text-terracota-700 hover:underline">
                                    {{ $f->paciente->apellido }}, {{ $f->paciente->nombre }}
                                </a>
                            @else
                                <span class="text-gray-900">{{ $f->receptorNombre() }}</span>
                            @endif
                            <div class="mt-0.5 text-xs text-gray-500">
                                @if ($esInstitucional && $f->presentacion?->paciente !== null)
                                    <a href="{{ route('pacientes.ficha', $f->presentacion->paciente) }}" wire:navigate class="hover:text-terracota-700 hover:underline">
                                        {{ $f->presentacion->paciente->apellido }}, {{ $f->presentacion->paciente->nombre }}
                                    </a>
                                @elseif ($esInstitucional)
                                    Institución
                                @else
                                    Particular
                                @endif
                            </div>
                        </td>
                        <td class="px-4 py-3">
                            <span class="inline-flex rounded-full px-2 py-0.5 text-xs font-medium ring-1 ring-inset {{ $estadoBadgeFacturasIndex[$f->estado] ?? '' }}">
                                {{ $estadoLabelFacturasIndex[$f->estado] ?? $f->estado }}
                            </span>
                        </td>
                        {{-- Monto con su conteo de sesiones debajo: el "1" suelto de una columna propia
                             no se leía; con la palabra al lado, sí. --}}
                        <td class="whitespace-nowrap px-4 py-3 text-right">
                            <div class="font-medium text-gray-900 tabular-nums">${{ number_format($f->monto, 0, ',', '.') }}</div>
                            <div class="mt-0.5 text-xs text-gray-500">
                                {{ $cantidadSesiones }} {{ $cantidadSesiones === 1 ? 'sesión' : 'sesiones' }}
                            </div>
                        </td>
                        <td class="whitespace-nowrap px-4 py-3 text-right">
                            <button type="button" wire:click="verDetalle({{ $f->id }})"
                                class="text-sm font-medium text-gray-500 transition hover:text-terracota-700 hover:underline">
                                Ver más
                            </button>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="px-4 py-10 text-center text-gray-500">
                            @if ($busqueda !== '' || $receptor !== '' || $estado !== '')
                                No hay facturas que coincidan con el filtro.
                            @else
                                Todavía no se emitió ninguna factura.
                            @endif
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{-- ================= MODAL "VER MÁS" ================= --}}
    {{-- Solo lectura: el detalle completo del comprobante y las sesiones que factura (de sus
         cobros si es particular, o de los cobros de su presentación si es institucional —esas
         no etiquetan cobros propios, cuelgan del lote entero). Emitir/editar/eliminar se hacen
         desde la ficha del paciente. --}}
    @if ($detalle !== null)
        @php
            $esInstitucionalDetalle = $detalle->presentacion_id !== null;
            $cobrosDetalle = $esInstitucionalDetalle ? $detalle->presentacion->cobros : $detalle->cobros;
        @endphp
        <div class="fixed inset-0 z-40 flex items-start justify-center overflow-y-auto bg-gray-900/40 p-4 pt-16">
            <div class="w-full max-w-lg rounded-xl border border-gray-200 bg-white shadow-lg" wire:key="modal-detalle-{{ $detalle->id }}">
                <div class="flex items-start justify-between border-b border-gray-100 px-5 py-3">
                    <div>
                        <h2 class="text-sm font-semibold text-gray-900">Factura {{ $detalle->numero ?? 'sin número' }}</h2>
                        <p class="text-xs text-gray-500">
                            {{ $detalle->receptorNombre() }}
                            · {{ $detalle->fecha_emision->format('d/m/Y') }}
                            @if ($detalle->tipo) · Tipo {{ $detalle->tipo }} @endif
                            @php $pacienteDetalle = $detalle->paciente ?? $detalle->presentacion?->paciente; @endphp
                            @if ($pacienteDetalle !== null)
                                ·
                                <a href="{{ route('pacientes.ficha', $pacienteDetalle) }}" wire:navigate class="text-terracota-700 hover:underline">
                                    {{ $pacienteDetalle->apellido }}, {{ $pacienteDetalle->nombre }}
                                </a>
                            @endif
                        </p>
                    </div>
                    <button type="button" wire:click="cerrarDetalle" class="rounded p-1 text-gray-400 transition hover:bg-gray-100 hover:text-gray-900">
                        <x-icono name="equis" />
                    </button>
                </div>

                <div class="px-5 py-4">
                    @if ($detalle->observaciones)
                        <p class="mb-3 text-xs text-gray-500">{{ $detalle->observaciones }}</p>
                    @endif

                    <table class="min-w-full text-xs">
                        <tbody class="divide-y divide-gray-50">
                            @forelse ($cobrosDetalle->sortBy(fn ($c) => optional($c->sesion)->fecha_hora) as $c)
                                <tr>
                                    <td class="py-1.5 pr-3 text-gray-600">
                                        {{ $c->sesion !== null ? $c->sesion->fecha_hora->format('d/m/Y') : 'Sesión —' }}
                                    </td>
                                    <td class="py-1.5 pr-3 font-medium text-gray-900">${{ number_format((int) $c->monto, 0, ',', '.') }}</td>
                                </tr>
                            @empty
                                <tr><td class="py-2 text-gray-400">Sin sesiones asociadas.</td></tr>
                            @endforelse
                        </tbody>
                        <tfoot class="border-t border-gray-200">
                            <tr>
                                <td class="py-2 text-xs font-semibold uppercase tracking-wide text-gray-500">Monto facturado</td>
                                <td class="py-2 font-semibold text-gray-900">${{ number_format($detalle->monto, 0, ',', '.') }}</td>
                            </tr>
                        </tfoot>
                    </table>
                </div>

                <div class="flex items-center justify-end border-t border-gray-100 px-5 py-3">
                    <button type="button" wire:click="cerrarDetalle" class="text-sm text-gray-500 hover:text-gray-900">Cerrar</button>
                </div>
            </div>
        </div>
    @endif
</div>
