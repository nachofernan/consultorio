<div>
    @php
        // Color del turno segun su estado. La agenda muestra sobre todo 'programada'
        // (lo que viene); los demas aparecen cuando la semana ya paso o se gestiono el turno.
        $estadoBadge = [
            'programada' => 'bg-blue-50 text-blue-700 ring-blue-600/20',
            'realizada' => 'bg-emerald-50 text-emerald-700 ring-emerald-600/20',
            'recuperada' => 'bg-teal-50 text-teal-700 ring-teal-600/20',
            'cancelada' => 'bg-gray-100 text-gray-400 ring-gray-500/20 line-through',
            'reprogramada' => 'bg-amber-50 text-amber-700 ring-amber-600/20',
            'ausente' => 'bg-rose-50 text-rose-700 ring-rose-600/20',
        ];
        $diaSemana = ['Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb', 'Dom'];
    @endphp

    <div class="mb-6 flex flex-wrap items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl font-semibold text-gray-900">Agenda</h1>
            <p class="mt-1 text-sm text-gray-500">Semana del {{ \Carbon\Carbon::parse($inicioSemana)->format('d/m/Y') }}.</p>
        </div>
        <div class="flex items-center gap-2">
            <div class="flex items-center rounded-lg border border-gray-300 bg-white">
                <button type="button" wire:click="semanaAnterior" class="px-3 py-2 text-sm text-gray-600 hover:text-gray-900">←</button>
                <button type="button" wire:click="hoy" class="border-x border-gray-300 px-3 py-2 text-sm text-gray-600 hover:text-gray-900">Hoy</button>
                <button type="button" wire:click="semanaSiguiente" class="px-3 py-2 text-sm text-gray-600 hover:text-gray-900">→</button>
            </div>
            <button
                type="button"
                wire:click="abrirAlta"
                class="rounded-lg bg-gray-900 px-4 py-2 text-sm font-medium text-white transition hover:bg-gray-800"
            >
                Agendar turno
            </button>
        </div>
    </div>

    @if (session('ok'))
        <div class="mb-4 rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-800">
            {{ session('ok') }}
        </div>
    @endif

    @if (session('error'))
        <div class="mb-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
            {{ session('error') }}
        </div>
    @endif

    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-7">
        @foreach ($dias as $dia)
            @php $clave = $dia->format('Y-m-d'); @endphp
            <div class="rounded-xl border border-gray-200 bg-white {{ $dia->isToday() ? 'ring-2 ring-gray-900/10' : '' }}">
                <div class="flex items-center justify-between border-b border-gray-100 px-3 py-2">
                    <div class="text-xs font-medium uppercase tracking-wide {{ $dia->isToday() ? 'text-gray-900' : 'text-gray-500' }}">
                        {{ $diaSemana[$dia->dayOfWeekIso - 1] }} {{ $dia->format('d/m') }}
                    </div>
                    <button
                        type="button"
                        wire:click="abrirAlta('{{ $clave }}')"
                        class="text-gray-400 transition hover:text-gray-900"
                        title="Agendar en este día"
                    >+</button>
                </div>
                <div class="space-y-1.5 p-2">
                    @forelse ($sesionesPorDia[$clave] ?? [] as $sesion)
                        <button
                            type="button"
                            wire:click="abrirEdicion({{ $sesion->id }})"
                            wire:key="sesion-{{ $sesion->id }}"
                            class="block w-full rounded-lg px-2 py-1.5 text-left text-xs ring-1 ring-inset transition hover:opacity-80 {{ $estadoBadge[$sesion->estado] ?? $estadoBadge['programada'] }}"
                        >
                            <div class="font-medium">
                                {{ $sesion->fecha_hora->format('H:i') }}–{{ $sesion->finEstimado()->format('H:i') }}
                            </div>
                            <div class="truncate">{{ $sesion->paciente->nombre }} {{ $sesion->paciente->apellido }}</div>
                            {{-- Todo turno muestra su precio (D-019): el propio si lo tiene,
                                 o el previsto derivado del arancel del paciente. --}}
                            <div class="opacity-70">
                                @if ($sesion->valorPrevisto() !== null)
                                    ${{ number_format($sesion->valorPrevisto(), 0, ',', '.') }}
                                @else
                                    Sin arancel
                                @endif
                            </div>
                        </button>
                    @empty
                        <p class="px-1 py-2 text-center text-xs text-gray-300">—</p>
                    @endforelse
                </div>
            </div>
        @endforeach
    </div>

    {{-- Panel de alta de turno --}}
    @if ($mostrarAlta)
        <div class="fixed inset-0 z-40 flex items-start justify-center overflow-y-auto bg-gray-900/40 p-4 pt-16">
            <div class="w-full max-w-md rounded-xl border border-gray-200 bg-white shadow-lg" wire:key="alta-turno">
                <div class="flex items-center justify-between border-b border-gray-100 px-5 py-3">
                    <h2 class="text-sm font-semibold text-gray-900">Agendar turno</h2>
                    <button type="button" wire:click="cerrarAlta" class="text-gray-400 hover:text-gray-900">✕</button>
                </div>

                <form wire:submit="guardar" class="space-y-4 px-5 py-4">
                    <div>
                        <label class="mb-1 block text-xs font-medium text-gray-600">Paciente</label>
                        <select
                            wire:model.live="paciente_id"
                            class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-500"
                        >
                            <option value="">Elegí un paciente…</option>
                            @foreach ($pacientes as $paciente)
                                <option value="{{ $paciente->id }}">{{ $paciente->nombre }} {{ $paciente->apellido }}</option>
                            @endforeach
                        </select>
                        @error('paciente_id') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="mb-1 block text-xs font-medium text-gray-600">Fecha</label>
                            <input type="date" wire:model="fecha" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-500">
                            @error('fecha') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-medium text-gray-600">Hora</label>
                            <input type="time" wire:model="hora" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-500">
                            @error('hora') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                        </div>
                    </div>

                    @php $arancelElegido = $pacientes->firstWhere('id', (int) $paciente_id)?->arancel; @endphp
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="mb-1 block text-xs font-medium text-gray-600">Duración (min)</label>
                            <input type="number" min="5" max="600" wire:model="duracion" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-500">
                            @error('duracion') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-medium text-gray-600">Valor</label>
                            {{-- Vacio = vale el arancel del paciente y lo sigue si cambia (D-019).
                                 Se completa solo cuando estos turnos valen otra cosa. --}}
                            <input type="number" min="0" wire:model="valor"
                                placeholder="{{ $arancelElegido !== null ? number_format($arancelElegido, 0, ',', '.') : 'Sin arancel' }}"
                                class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-500">
                            @error('valor') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                            <p class="mt-1 text-xs text-gray-400">Vacío = arancel del paciente.</p>
                        </div>
                    </div>

                    <div class="rounded-lg bg-gray-50 p-3">
                        <label class="flex items-center gap-2 text-sm text-gray-700">
                            <input type="checkbox" wire:model.live="repetir" class="rounded border-gray-300">
                            Repetir en serie
                        </label>

                        @if ($repetir)
                            <div class="mt-3 grid grid-cols-2 gap-3">
                                <div>
                                    <label class="mb-1 block text-xs font-medium text-gray-600">Frecuencia</label>
                                    <select wire:model="frecuencia" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-500">
                                        @foreach ($frecuencias as $f)
                                            <option value="{{ $f }}">{{ ucfirst($f) }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div>
                                    <label class="mb-1 block text-xs font-medium text-gray-600">Cantidad</label>
                                    <input type="number" min="1" max="52" wire:model="cantidad" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-500">
                                    @error('cantidad') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                                </div>
                            </div>
                            <p class="mt-2 text-xs text-gray-400">Para 2 veces por semana, cargá dos series (ej. martes y jueves).</p>
                        @endif
                    </div>

                    <div class="flex items-center justify-end gap-3 border-t border-gray-100 pt-4">
                        <button type="button" wire:click="cerrarAlta" class="text-sm text-gray-500 hover:text-gray-900">Cancelar</button>
                        <button type="submit" class="rounded-lg bg-gray-900 px-4 py-2 text-sm font-medium text-white transition hover:bg-gray-800">
                            {{ $repetir ? 'Agendar serie' : 'Agendar' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    @endif

    {{-- Panel de edicion de turno --}}
    @if ($mostrarEdicion)
        @php
            $sesionEditando = \App\Models\Sesion::find($sesionEditandoId);
        @endphp
        <div class="fixed inset-0 z-40 flex items-start justify-center overflow-y-auto bg-gray-900/40 p-4 pt-16">
            <div class="w-full max-w-md rounded-xl border border-gray-200 bg-white shadow-lg" wire:key="edicion-turno">
                <div class="flex items-center justify-between border-b border-gray-100 px-5 py-3">
                    <div>
                        <h2 class="text-sm font-semibold text-gray-900">Editar turno</h2>
                        @if ($sesionEditando)
                            <a href="{{ route('pacientes.ficha', $sesionEditando->paciente_id) }}" class="text-xs text-gray-500 hover:text-gray-900">
                                {{ $sesionEditando->paciente->nombre }} {{ $sesionEditando->paciente->apellido }} — ver ficha →
                            </a>
                        @endif
                    </div>
                    <button type="button" wire:click="cerrarEdicion" class="text-gray-400 hover:text-gray-900">✕</button>
                </div>

                <form wire:submit="guardarEdicion" class="space-y-4 px-5 py-4">
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="mb-1 block text-xs font-medium text-gray-600">Fecha</label>
                            <input type="date" wire:model="fecha_edicion" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-500">
                            @error('fecha_edicion') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-medium text-gray-600">Hora</label>
                            <input type="time" wire:model="hora_edicion" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-500">
                            @error('hora_edicion') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="mb-1 block text-xs font-medium text-gray-600">Duración (min)</label>
                            <input type="number" min="5" max="600" wire:model="duracion_edicion" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-500">
                            @error('duracion_edicion') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-medium text-gray-600">Valor</label>
                            <input type="number" min="0" wire:model="valor_edicion" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-500">
                            @error('valor_edicion') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                            <p class="mt-1 text-xs text-gray-400">
                                {{ $sesionEditando?->valor_snapshot !== null ? 'Fijado en este turno.' : 'Previsto según el arancel.' }}
                            </p>
                        </div>
                    </div>

                    <div class="flex items-center justify-end gap-3 border-t border-gray-100 pt-4">
                        <button type="button" wire:click="cerrarEdicion" class="text-sm text-gray-500 hover:text-gray-900">Cancelar</button>
                        <button type="submit" class="rounded-lg bg-gray-900 px-4 py-2 text-sm font-medium text-white transition hover:bg-gray-800">
                            Guardar
                        </button>
                    </div>
                </form>

                <div class="border-t border-gray-100 px-5 py-4">
                    <label class="mb-1 block text-xs font-medium text-gray-600">Cambiar estado</label>
                    <div class="flex items-center gap-2">
                        <select wire:model="estado_edicion" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-500">
                            <option value="programada">Programada</option>
                            <option value="realizada">Realizada</option>
                            <option value="recuperada">Recuperada</option>
                            <option value="cancelada">Cancelada</option>
                            <option value="reprogramada">Reprogramada</option>
                            <option value="ausente">Ausente</option>
                        </select>
                        <button
                            type="button"
                            wire:click="cambiarEstadoEdicion"
                            @if ($sesionEditando && $sesionEditando->generaSaldo()) wire:confirm="Este turno ya generó saldo. ¿Confirmás el cambio de estado?" @endif
                            class="whitespace-nowrap rounded-lg border border-gray-300 px-3 py-2 text-sm font-medium text-gray-700 transition hover:bg-gray-50"
                        >
                            Aplicar
                        </button>
                    </div>
                </div>

                <div class="flex items-center justify-between border-t border-gray-100 px-5 py-4">
                    <button
                        type="button"
                        wire:click="borrarEdicion"
                        wire:confirm="¿Seguro que querés borrar este turno?"
                        class="text-sm font-medium text-red-600 hover:text-red-800"
                    >
                        Borrar turno
                    </button>
                </div>
            </div>
        </div>
    @endif
</div>
