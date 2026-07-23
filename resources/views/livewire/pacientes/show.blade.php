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
    @endphp

    <div class="mb-6 flex items-center gap-3">
        <a href="{{ route('pacientes.index') }}" class="text-sm text-gray-500 hover:text-gray-900">← Volver al listado</a>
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
            @php
                $tipoLabel = [
                    'obra_social' => 'Obra social',
                    'prepaga' => 'Prepaga',
                    'ipross' => 'IPROSS',
                    'otro' => 'Otro',
                ];
            @endphp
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
                    Paga:
                    {{ $paciente->pagadorFinanciador?->nombre ?? 'Particular' }}
                </span>
            </div>
        </div>
        <a
            href="{{ route('pacientes.editar', $paciente) }}"
            class="rounded-lg border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 transition hover:bg-gray-50"
        >
            Editar paciente
        </a>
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

    <div class="mb-8">
        <div class="rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
            <h2 class="mb-4 text-base font-semibold text-gray-900">Registrar pago</h2>
            <form wire:submit="guardarPago" class="space-y-4">
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label for="monto_pago" class="mb-1 block text-sm font-medium text-gray-700">Monto</label>
                        <input type="number" id="monto_pago" wire:model="monto_pago"
                            @if ($sesion_id_pago === '' && $ultimoMontoPagado !== null) placeholder="{{ $ultimoMontoPagado }}" @endif
                            class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-500">
                        @error('monto_pago') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="fecha_pago" class="mb-1 block text-sm font-medium text-gray-700">Fecha</label>
                        <input type="date" id="fecha_pago" wire:model="fecha_pago"
                            class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-500">
                        @error('fecha_pago') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                    </div>
                </div>

                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label for="medio_pago" class="mb-1 block text-sm font-medium text-gray-700">Medio de pago</label>
                        <select id="medio_pago" wire:model="medio_pago"
                            class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-500">
                            <option value="efectivo">Efectivo</option>
                            <option value="transferencia">Transferencia</option>
                        </select>
                        @error('medio_pago') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="sesion_id_pago" class="mb-1 block text-sm font-medium text-gray-700">Sesión</label>
                        <select id="sesion_id_pago" wire:model="sesion_id_pago"
                            class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-500">
                            <option value="">Sin asociar (anticipo)</option>
                            @foreach ($sesiones as $s)
                                <option value="{{ $s->id }}">{{ $s->fecha_hora->format('d/m/Y') }} — ${{ number_format((int) $s->valorPrevisto(), 0, ',', '.') }}</option>
                            @endforeach
                        </select>
                        @error('sesion_id_pago') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                    </div>
                </div>

                <div>
                    <label for="observaciones_pago" class="mb-1 block text-sm font-medium text-gray-700">Observaciones <span class="text-gray-400">(opcional)</span></label>
                    <textarea id="observaciones_pago" wire:model="observaciones_pago" rows="2"
                        class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-500"></textarea>
                    @error('observaciones_pago') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                </div>

                <button
                    type="submit"
                    wire:loading.attr="disabled"
                    wire:target="guardarPago"
                    class="rounded-lg bg-gray-900 px-4 py-2 text-sm font-medium text-white transition hover:bg-gray-800 disabled:cursor-not-allowed disabled:opacity-70"
                >
                    Guardar pago
                </button>
            </form>
        </div>
    </div>

    <div class="mb-8">
        <h2 class="mb-3 text-base font-semibold text-gray-900">Sesiones</h2>

        <div class="mb-4 rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
            <h3 class="mb-4 text-sm font-semibold text-gray-700">Nueva sesión</h3>
            <form wire:submit="guardarSesion" class="space-y-4">
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label for="fecha_hora_sesion" class="mb-1 block text-sm font-medium text-gray-700">Fecha y hora</label>
                        <input type="datetime-local" id="fecha_hora_sesion" wire:model="fecha_hora_sesion"
                            class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-500">
                        @error('fecha_hora_sesion') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="estado_sesion" class="mb-1 block text-sm font-medium text-gray-700">Estado</label>
                        <select id="estado_sesion" wire:model="estado_sesion"
                            class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-500">
                            <option value="programada">Programada</option>
                            <option value="realizada">Realizada</option>
                            <option value="recuperada">Recuperada</option>
                            <option value="cancelada">Cancelada</option>
                            <option value="reprogramada">Reprogramada</option>
                            <option value="ausente">Ausente</option>
                        </select>
                        @error('estado_sesion') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                    </div>
                </div>

                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label for="valor_snapshot" class="mb-1 block text-sm font-medium text-gray-700">Valor</label>
                        <input type="number" id="valor_snapshot" wire:model="valor_snapshot"
                            class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-500">
                        @error('valor_snapshot') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="duracion_sesion" class="mb-1 block text-sm font-medium text-gray-700">Duración (min)</label>
                        <input type="number" id="duracion_sesion" wire:model="duracion_sesion" min="5" max="600"
                            class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-500">
                        @error('duracion_sesion') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                    </div>
                </div>

                <div>
                    <label for="observaciones_sesion" class="mb-1 block text-sm font-medium text-gray-700">Observaciones <span class="text-gray-400">(opcional)</span></label>
                    <textarea id="observaciones_sesion" wire:model="observaciones_sesion" rows="2"
                        class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-500"></textarea>
                    @error('observaciones_sesion') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                </div>

                <button
                    type="submit"
                    wire:loading.attr="disabled"
                    wire:target="guardarSesion"
                    class="rounded-lg bg-gray-900 px-4 py-2 text-sm font-medium text-white transition hover:bg-gray-800 disabled:cursor-not-allowed disabled:opacity-70"
                >
                    Guardar sesión
                </button>
            </form>
        </div>

        <div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50 text-left text-xs font-medium uppercase tracking-wide text-gray-500">
                    <tr>
                        <th class="px-4 py-3">Fecha</th>
                        <th class="px-4 py-3">Estado</th>
                        <th class="px-4 py-3">Valor</th>
                        <th class="px-4 py-3">Pagado</th>
                        <th class="px-4 py-3">Pendiente</th>
                        <th class="px-4 py-3">Observaciones</th>
                        <th class="px-4 py-3"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse ($sesiones as $s)
                        <tr wire:key="sesion-{{ $s->id }}">
                            <td class="px-4 py-3 whitespace-nowrap text-gray-900">{{ $s->fecha_hora->format('d/m/Y H:i') }}</td>

                            <td class="px-4 py-3 text-gray-600">
                                <div class="flex items-center gap-1">
                                    <select
                                        wire:model="estadoSeleccionado.{{ $s->id }}"
                                        class="rounded-lg border border-gray-300 px-2 py-1 text-xs focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-500"
                                    >
                                        <option value="programada">Programada</option>
                                        <option value="realizada">Realizada</option>
                                        <option value="recuperada">Recuperada</option>
                                        <option value="cancelada">Cancelada</option>
                                        <option value="reprogramada">Reprogramada</option>
                                        <option value="ausente">Ausente</option>
                                    </select>
                                    <button
                                        type="button"
                                        wire:click="cambiarEstadoSesion({{ $s->id }})"
                                        wire:loading.attr="disabled"
                                        wire:target="cambiarEstadoSesion({{ $s->id }})"
                                        @if ($s->generaSaldo()) wire:confirm="Esta sesión ya generó saldo. ¿Confirmás el cambio de estado?" @endif
                                        class="rounded-lg border border-gray-300 px-2 py-1 text-xs font-medium text-gray-700 transition hover:bg-gray-50 disabled:cursor-not-allowed disabled:opacity-70"
                                    >
                                        Aplicar
                                    </button>
                                </div>
                                @error('estadoSeleccionado.'.$s->id) <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                            </td>

                            <td class="px-4 py-3 text-gray-600">
                                @if ($sesionEditandoValor === $s->id)
                                    <div class="flex items-center gap-1">
                                        <input type="number" wire:model="valorEditado"
                                            class="w-24 rounded-lg border border-gray-300 px-2 py-1 text-xs focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-500">
                                        <button
                                            type="button"
                                            wire:click="guardarValorSesion({{ $s->id }})"
                                            wire:loading.attr="disabled"
                                            wire:target="guardarValorSesion({{ $s->id }})"
                                            class="text-xs font-medium text-green-700 hover:text-green-900"
                                        >Guardar</button>
                                        <button type="button" wire:click="cancelarEdicionValorSesion" class="text-xs text-gray-400 hover:text-gray-900">Cancelar</button>
                                    </div>
                                    @error('valorEditado') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                                @else
                                    {{-- El valor se muestra siempre (D-019). Solido = numero propio
                                         de la sesion (congelado al realizarse o fijado a mano);
                                         gris = previsto derivado del arancel vigente del paciente,
                                         todavia no congelado. --}}
                                    <div class="flex items-center gap-2">
                                        @if ($s->valor_snapshot !== null)
                                            <span>${{ number_format((int) $s->valor_snapshot, 0, ',', '.') }}</span>
                                        @elseif ($s->valorPrevisto() !== null)
                                            <span class="text-gray-400" title="Previsto según el arancel del paciente">${{ number_format($s->valorPrevisto(), 0, ',', '.') }}</span>
                                        @else
                                            <a href="{{ route('pacientes.editar', $paciente) }}" class="text-xs font-medium text-amber-600 hover:text-amber-800">Sin arancel — definilo</a>
                                        @endif
                                        <button type="button" wire:click="editarValorSesion({{ $s->id }})" class="text-xs text-gray-400 hover:text-gray-900">Editar</button>
                                    </div>
                                @endif
                            </td>

                            <td class="px-4 py-3 text-gray-600">
                                {{ $s->generaSaldo() ? '$'.number_format($pagadoPorSesion[$s->id] ?? 0, 0, ',', '.') : '—' }}
                            </td>

                            {{-- Un turno que todavia no cobra no debe nada, tenga o no un numero
                                 cargado: el pendiente sigue el estado, no la presencia del valor. --}}
                            <td class="px-4 py-3 {{ ($pendientePorSesion[$s->id] ?? 0) > 0 ? 'font-medium text-red-600' : 'text-gray-600' }}">
                                @if ($s->generaSaldo())
                                    ${{ number_format($pendientePorSesion[$s->id] ?? 0, 0, ',', '.') }}
                                @else
                                    <span class="text-gray-400">—</span>
                                @endif
                            </td>

                            <td class="px-4 py-3 text-gray-500">{{ $s->observaciones ?: '—' }}</td>

                            <td class="px-4 py-3 text-right">
                                <button
                                    type="button"
                                    wire:click="borrarSesion({{ $s->id }})"
                                    wire:confirm="¿Seguro que querés borrar esta sesión?"
                                    wire:loading.attr="disabled"
                                    wire:target="borrarSesion({{ $s->id }})"
                                    class="text-xs font-medium text-red-600 hover:text-red-800 disabled:cursor-not-allowed disabled:opacity-70"
                                >
                                    Borrar
                                </button>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-4 py-8 text-center text-gray-500">Sin sesiones registradas.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div>
        <h2 class="mb-3 text-base font-semibold text-gray-900">Pagos</h2>
        <div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50 text-left text-xs font-medium uppercase tracking-wide text-gray-500">
                    <tr>
                        <th class="px-4 py-3">Fecha</th>
                        <th class="px-4 py-3">Monto</th>
                        <th class="px-4 py-3">Medio</th>
                        <th class="px-4 py-3">Sesión</th>
                        <th class="px-4 py-3">Observaciones</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse ($pagos as $p)
                        <tr wire:key="pago-{{ $p->id }}">
                            <td class="px-4 py-3 text-gray-900">{{ $p->fecha->format('d/m/Y') }}</td>
                            <td class="px-4 py-3 text-gray-900">${{ number_format((int) $p->monto, 0, ',', '.') }}</td>
                            <td class="px-4 py-3 text-gray-600">{{ ucfirst($p->medio_pago) }}</td>
                            <td class="px-4 py-3 text-gray-600">
                                @if ($p->sesion)
                                    {{ $p->sesion->fecha_hora->format('d/m/Y') }}
                                @else
                                    <div class="flex items-center gap-2">
                                        <span class="text-gray-500">Anticipo</span>
                                        <select wire:model="sesionParaAnticipo.{{ $p->id }}"
                                            class="rounded-lg border border-gray-300 px-2 py-1 text-xs focus:border-gray-500 focus:outline-none focus:ring-1 focus:ring-gray-500">
                                            <option value="">Asociar a sesión…</option>
                                            @foreach ($sesiones as $s)
                                                <option value="{{ $s->id }}">{{ $s->fecha_hora->format('d/m/Y') }} — ${{ number_format((int) $s->valorPrevisto(), 0, ',', '.') }}</option>
                                            @endforeach
                                        </select>
                                        <button
                                            type="button"
                                            wire:click="asociarAnticipo({{ $p->id }})"
                                            wire:loading.attr="disabled"
                                            wire:target="asociarAnticipo({{ $p->id }})"
                                            class="rounded-lg border border-gray-300 px-2 py-1 text-xs font-medium text-gray-700 transition hover:bg-gray-50 disabled:cursor-not-allowed disabled:opacity-70"
                                        >
                                            Asociar
                                        </button>
                                    </div>
                                    @error('sesionParaAnticipo.'.$p->id) <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                                @endif
                            </td>
                            <td class="px-4 py-3 text-gray-500">{{ $p->observaciones ?: '—' }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-4 py-8 text-center text-gray-500">Sin pagos registrados.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
