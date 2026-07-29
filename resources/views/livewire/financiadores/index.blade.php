<div>
    @php
        $tipoLabel = [
            'obra_social' => 'Obra social',
            'prepaga' => 'Prepaga',
            'ipross' => 'IPROSS',
            'otro' => 'Otro',
        ];
        $tipoBadge = [
            'obra_social' => 'bg-indigo-50 text-indigo-700 ring-indigo-600/20',
            'prepaga' => 'bg-teal-50 text-teal-700 ring-teal-600/20',
            'ipross' => 'bg-amber-50 text-amber-700 ring-amber-600/20',
            'otro' => 'bg-gray-100 text-gray-600 ring-gray-500/20',
        ];
    @endphp

    <div class="mb-6 flex items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl font-semibold text-gray-900">Financiadores</h1>
            <p class="mt-1 text-sm text-gray-500">Obras sociales, prepagas e IPROSS con los que trabajás.</p>
        </div>
        <a
            href="{{ route('financiadores.crear') }}"
            class="rounded-lg bg-gray-900 px-4 py-2 text-sm font-medium text-white transition hover:bg-gray-800"
        >
            Nuevo financiador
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
            placeholder="Buscar por nombre…"
            class="w-full max-w-sm rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-500"
        >
    </div>

    <div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
        <table class="min-w-full divide-y divide-gray-200 text-sm">
            <thead class="border-b border-gray-200 bg-gray-50 text-left text-xs font-medium uppercase tracking-wide text-gray-600">
                <tr>
                    <th class="px-4 py-3">Financiador</th>
                    <th class="px-4 py-3">Tipo</th>
                    <th class="px-4 py-3">Estado</th>
                    <th class="px-4 py-3 text-right">Acciones</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                @forelse ($financiadores as $financiador)
                    <tr wire:key="financiador-{{ $financiador->id }}" class="hover:bg-gray-50/60 {{ $financiador->activo ? '' : 'opacity-60' }}">
                        <td class="px-4 py-3">
                            <div class="font-medium text-gray-900">{{ $financiador->nombre }}</div>
                            @if ($financiador->observaciones)
                                <div class="text-xs text-gray-400">{{ \Illuminate\Support\Str::limit($financiador->observaciones, 60) }}</div>
                            @endif
                        </td>
                        <td class="px-4 py-3">
                            <span class="inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium ring-1 ring-inset {{ $tipoBadge[$financiador->tipo] ?? $tipoBadge['otro'] }}">
                                {{ $tipoLabel[$financiador->tipo] ?? $financiador->tipo }}
                            </span>
                        </td>
                        <td class="px-4 py-3">
                            @if ($financiador->activo)
                                <span class="text-gray-500">Activo</span>
                            @else
                                <span class="text-gray-400">Archivado</span>
                            @endif
                        </td>
                        <td class="px-4 py-3">
                            <div class="flex items-center justify-end gap-3">
                                <a
                                    href="{{ route('financiadores.editar', $financiador) }}"
                                    class="font-medium text-gray-700 hover:text-gray-900 hover:underline"
                                >
                                    Editar
                                </a>
                                @if ($financiador->activo)
                                    <button
                                        type="button"
                                        wire:click="archivar({{ $financiador->id }})"
                                        wire:confirm="¿Archivar «{{ $financiador->nombre }}»? Queda inactivo, no se borra."
                                        class="text-gray-500 hover:text-gray-900 hover:underline"
                                    >
                                        Archivar
                                    </button>
                                @else
                                    <button
                                        type="button"
                                        wire:click="activar({{ $financiador->id }})"
                                        class="text-gray-500 hover:text-gray-900 hover:underline"
                                    >
                                        Activar
                                    </button>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="4" class="px-4 py-12 text-center text-gray-500">
                            @if ($buscar !== '')
                                No hay financiadores que coincidan con «{{ $buscar }}».
                            @else
                                Todavía no cargaste ningún financiador.
                                <a href="{{ route('financiadores.crear') }}" class="font-medium text-gray-900 underline">Cargá el primero.</a>
                            @endif
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if ($financiadores->hasPages())
        <div class="mt-4">
            {{ $financiadores->links() }}
        </div>
    @endif
</div>
