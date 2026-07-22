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
    @endphp

    <div class="mb-6 flex items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl font-semibold text-gray-900">Pacientes</h1>
            <p class="mt-1 text-sm text-gray-500">Ficha y estado de cada paciente.</p>
        </div>
        <a
            href="{{ route('pacientes.crear') }}"
            class="rounded-lg bg-gray-900 px-4 py-2 text-sm font-medium text-white transition hover:bg-gray-800"
        >
            Nuevo paciente
        </a>
    </div>

    @if (session('ok'))
        <div class="mb-4 rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-800">
            {{ session('ok') }}
        </div>
    @endif

    <div class="mb-4">
        <input
            type="search"
            wire:model.live.debounce.300ms="buscar"
            placeholder="Buscar por nombre o apellido…"
            class="w-full max-w-sm rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-500"
        >
    </div>

    <div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
        <table class="min-w-full divide-y divide-gray-200 text-sm">
            <thead class="bg-gray-50 text-left text-xs font-medium uppercase tracking-wide text-gray-500">
                <tr>
                    <th class="px-4 py-3">Paciente</th>
                    <th class="px-4 py-3">Contacto</th>
                    <th class="px-4 py-3">Cobertura</th>
                    <th class="px-4 py-3">Forma de pago</th>
                    <th class="px-4 py-3">Saldo</th>
                    <th class="px-4 py-3">Estado</th>
                    <th class="px-4 py-3 text-right">Acciones</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse ($pacientes as $paciente)
                    <tr wire:key="paciente-{{ $paciente->id }}" class="hover:bg-gray-50">
                        <td class="px-4 py-3">
                            <div class="font-medium text-gray-900">{{ $paciente->apellido }}, {{ $paciente->nombre }}</div>
                            @if ($paciente->solicita_factura)
                                <div class="text-xs text-gray-400">Solicita factura</div>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-gray-600">
                            @if ($paciente->telefono || $paciente->email)
                                <div>{{ $paciente->telefono }}</div>
                                <div class="text-xs text-gray-400">{{ $paciente->email }}</div>
                            @else
                                <span class="text-gray-300">—</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-gray-600">
                            @if ($paciente->coberturaFinanciador)
                                <div>{{ $paciente->coberturaFinanciador->nombre }}</div>
                                <div class="text-xs text-gray-400">{{ $tipoLabel[$paciente->coberturaFinanciador->tipo] ?? $paciente->coberturaFinanciador->tipo }}</div>
                            @else
                                <span class="text-gray-400">Particular</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-gray-600">
                            {{ $paciente->forma_pago ? ucfirst($paciente->forma_pago) : '—' }}
                        </td>
                        <td class="px-4 py-3">
                            @php $saldo = $saldos[$paciente->id]; @endphp
                            @if ($saldo > 0)
                                <span class="font-medium text-red-600">Debe ${{ number_format($saldo, 0, ',', '.') }}</span>
                            @elseif ($saldo < 0)
                                <span class="font-medium text-green-600">A favor ${{ number_format(abs($saldo), 0, ',', '.') }}</span>
                            @else
                                <span class="text-gray-500">Al día</span>
                            @endif
                        </td>
                        <td class="px-4 py-3">
                            <span class="inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium ring-1 ring-inset {{ $estadoBadge[$paciente->estado] ?? $estadoBadge['inactivo'] }}">
                                {{ $estadoLabel[$paciente->estado] ?? $paciente->estado }}
                            </span>
                        </td>
                        <td class="px-4 py-3">
                            <div class="flex items-center justify-end gap-3">
                                <a
                                    href="{{ route('pacientes.ficha', $paciente) }}"
                                    class="font-medium text-gray-700 hover:text-gray-900"
                                >
                                    Ver ficha
                                </a>
                                <a
                                    href="{{ route('pacientes.editar', $paciente) }}"
                                    class="font-medium text-gray-700 hover:text-gray-900"
                                >
                                    Editar
                                </a>
                                @if ($paciente->estado === 'inactivo')
                                    <button
                                        type="button"
                                        wire:click="activar({{ $paciente->id }})"
                                        class="text-gray-500 hover:text-gray-900"
                                    >
                                        Activar
                                    </button>
                                @else
                                    <button
                                        type="button"
                                        wire:click="archivar({{ $paciente->id }})"
                                        wire:confirm="¿Archivar a {{ $paciente->apellido }}, {{ $paciente->nombre }}? Queda inactivo, no se borra."
                                        class="text-gray-500 hover:text-gray-900"
                                    >
                                        Archivar
                                    </button>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="px-4 py-12 text-center text-gray-500">
                            @if ($buscar !== '')
                                No hay pacientes que coincidan con «{{ $buscar }}».
                            @else
                                Todavía no cargaste ningún paciente.
                                <a href="{{ route('pacientes.crear') }}" class="font-medium text-gray-900 underline">Cargá el primero.</a>
                            @endif
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if ($pacientes->hasPages())
        <div class="mt-4">
            {{ $pacientes->links() }}
        </div>
    @endif
</div>
