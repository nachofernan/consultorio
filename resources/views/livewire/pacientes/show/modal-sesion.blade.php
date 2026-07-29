{{-- ================= MODAL DE SESIÓN ================= --}}
{{-- Un modal, dos modos (D-021): DETALLE (solo lectura, con los cobros de la sesión) y EDICIÓN
     (inputs). "Ver más" abre en detalle; el botón "Editar" de adentro pasa a inputs sin recargar
     (pasarAEdicionSesion); el alta abre directo en edición. Recibe $paciente, $sesionDetalle (la
     sesión que se ve, con sus cobros), los mapas $estadoSesionLabel/$estadoSesionBadge, los arrays
     $pendientePorSesion/$cobradoPorSesion y los estilos $inputBase/$labelBase. --}}
@if ($mostrarSesion)
    <div class="fixed inset-0 z-40 flex items-start justify-center overflow-y-auto bg-gray-900/40 p-4 pt-16">
        <div class="w-full {{ $sesionModalEdit ? 'max-w-md' : 'max-w-lg' }} rounded-xl border border-gray-200 bg-white shadow-lg" wire:key="modal-sesion">

            @if (! $sesionModalEdit && $sesionDetalle)
                {{-- ---------- MODO DETALLE (solo lectura) ---------- --}}
                @php
                    $s = $sesionDetalle;
                    $pendiente = $pendientePorSesion[$s->id] ?? 0;
                    $parteInstitucion = $s->parteInstitucion();
                    $cobroBadge = [
                        'pendiente' => 'bg-amber-50 text-amber-700 ring-amber-600/20',
                        'cobrado' => 'bg-emerald-50 text-emerald-700 ring-emerald-600/20',
                        'condonado' => 'bg-gray-100 text-gray-500 ring-gray-500/20',
                    ];
                    $cobroLabel = ['pendiente' => 'Pendiente', 'cobrado' => 'Cobrado', 'condonado' => 'Condonado'];
                @endphp

                <div class="flex items-center justify-between border-b border-gray-100 px-5 py-3">
                    <div class="flex items-center gap-2">
                        <h2 class="text-sm font-semibold text-gray-900">Detalle de la sesión</h2>
                        <span class="inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium ring-1 ring-inset {{ $estadoSesionBadge[$s->estado] ?? $estadoSesionBadge['programada'] }}">
                            {{ $estadoSesionLabel[$s->estado] ?? $s->estado }}
                        </span>
                    </div>
                    <button type="button" wire:click="cerrarSesion" class="rounded p-1 text-gray-400 transition hover:bg-gray-100 hover:text-gray-900">
                        <x-icono name="equis" />
                    </button>
                </div>

                <div class="space-y-4 px-5 py-4">
                    <dl class="grid grid-cols-2 gap-x-4 gap-y-3 text-sm">
                        <div>
                            <dt class="text-xs font-medium text-gray-500">Fecha y hora</dt>
                            <dd class="text-gray-900">{{ $s->fecha_hora->format('d/m/Y H:i') }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium text-gray-500">Duración</dt>
                            <dd class="text-gray-900">{{ $s->duracion_minutos }} min</dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium text-gray-500">Valor</dt>
                            <dd class="text-gray-900">
                                @if ($s->valorPrevisto() !== null)
                                    ${{ number_format($s->valorPrevisto(), 0, ',', '.') }}
                                @else
                                    <span class="text-amber-600">Sin arancel</span>
                                @endif
                            </dd>
                        </div>
                        <div>
                            <dt class="text-xs font-medium text-gray-500">Pendiente</dt>
                            <dd>
                                @if (! $s->generaSaldo())
                                    <span class="text-gray-400">No cobra</span>
                                @elseif ($pendiente > 0)
                                    <span class="font-medium text-red-600">${{ number_format($pendiente, 0, ',', '.') }}</span>
                                @else
                                    <span class="text-gray-500">$0</span>
                                @endif
                            </dd>
                        </div>

                        {{-- El split del valor (D-023) sólo cuando una institución pone parte: para un
                             particular es todo del paciente y la línea no aporta. --}}
                        @if ($parteInstitucion > 0)
                            <div>
                                <dt class="text-xs font-medium text-gray-500">A cargo del paciente</dt>
                                <dd class="text-gray-900">${{ number_format((int) $s->partePaciente(), 0, ',', '.') }}</dd>
                            </div>
                            <div>
                                <dt class="text-xs font-medium text-gray-500">A cargo de la institución</dt>
                                <dd class="text-gray-900">${{ number_format($parteInstitucion, 0, ',', '.') }}</dd>
                            </div>
                        @endif
                    </dl>

                    <div>
                        <dt class="text-xs font-medium text-gray-500">Observaciones</dt>
                        <dd class="whitespace-pre-line text-sm text-gray-700">{{ $s->observaciones ?: '—' }}</dd>
                    </div>

                    {{-- Los cobros (bloques, D-029) de esta sesión: quién, monto, estado y —si
                         entró— medio y fecha. Acá sólo se ven; se operan desde su sub-row en la tabla. --}}
                    <div>
                        <h3 class="mb-2 text-xs font-semibold uppercase tracking-wide text-gray-500">Cobros</h3>
                        @if ($s->cobros->isEmpty())
                            <p class="text-sm text-gray-400">Sin cobros registrados.</p>
                        @else
                            <table class="min-w-full text-xs">
                                <tbody class="divide-y divide-gray-100">
                                    @foreach ($s->cobros as $c)
                                        @php $quien = $c->financiador?->nombre ?? 'Paciente'; @endphp
                                        <tr wire:key="detalle-cobro-{{ $c->id }}">
                                            <td class="py-1.5 pr-3 text-gray-600">{{ $quien }}</td>
                                            <td class="py-1.5 pr-3 font-medium text-gray-900">${{ number_format((int) $c->monto, 0, ',', '.') }}</td>
                                            <td class="py-1.5 pr-3">
                                                <span class="inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium ring-1 ring-inset {{ $cobroBadge[$c->estado] ?? $cobroBadge['pendiente'] }}">
                                                    {{ $cobroLabel[$c->estado] ?? $c->estado }}
                                                </span>
                                            </td>
                                            <td class="py-1.5 text-right text-gray-500">
                                                @if ($c->estado === 'cobrado')
                                                    {{ ucfirst($c->medio_pago) }} · {{ $c->fecha_cobro?->format('d/m/Y') }}
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        @endif
                    </div>
                </div>

                <div class="flex items-center justify-end gap-3 border-t border-gray-100 px-5 py-4">
                    <button type="button" wire:click="cerrarSesion" class="text-sm text-gray-500 hover:text-gray-900">Cerrar</button>
                    <button type="button" wire:click="pasarAEdicionSesion"
                        class="inline-flex items-center gap-1.5 rounded-lg bg-gray-900 px-4 py-2 text-sm font-medium text-white transition hover:bg-gray-800">
                        <x-icono name="lapiz" class="h-4 w-4" /> Editar
                    </button>
                </div>
            @else
                {{-- ---------- MODO EDICIÓN (inputs) ---------- --}}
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
            @endif
        </div>
    </div>
@endif
