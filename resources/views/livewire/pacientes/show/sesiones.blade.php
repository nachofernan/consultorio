{{-- ================= SESIONES ================= --}}
{{-- La tabla central de la ficha: cada sesión (fila cremita, separada por un borde de 2px) con su
     estado, valor, pendiente y cobrado. La acción rápida del row es cambiar el estado (lápiz); el
     valor se corrige desde "Ver más". Debajo de cada sesión, en blanco y siempre a la vista, primero
     la línea "Sin asignar" (D-036 — la plata de la sesión que no cayó en ningún bloque, con el botón
     "Asignar cobro") y luego sus COBROS (bloques de imputación, D-029), alineados a las mismas
     columnas. Cada cobro se edita entero desde "Editar". Recibe $sesiones, $paciente, los mapas de
     estado de sesión y los arrays $pendientePorSesion / $cobradoPorSesion. --}}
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
        // Estado del cobro: solo texto con color (D-036), no un pill relleno.
        $cobroText = [
            'pendiente' => 'text-amber-700',
            'cobrado' => 'text-emerald-700',
            'condonado' => 'text-gray-500',
        ];
        $cobroLabel = ['pendiente' => 'Pendiente', 'cobrado' => 'Cobrado', 'condonado' => 'Condonado'];
    @endphp

    <div class="overflow-x-auto rounded-xl border border-gray-200 bg-white shadow-sm">
        <table class="min-w-full text-sm">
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
            <tbody>
                @forelse ($sesiones as $s)
                    @php
                        // Una sola regla visual para toda la fila: gris = todavía no es
                        // plata. No distingue previsto-derivado de previsto-fijado — eso
                        // se ve en el modal, que es donde importa.
                        $esPlata = $s->generaSaldo();
                        $tono = $esPlata ? 'text-gray-900' : 'text-gray-400';
                        $pendiente = $pendientePorSesion[$s->id] ?? 0;
                        $cobrado = $cobradoPorSesion[$s->id] ?? 0;
                        // Sin asignar (D-036): valor_snapshot − Σ montos de sus cobros. La plata de
                        // la sesión que no cayó en ningún bloque, pero que se debe igual.
                        $sinAsignar = $esPlata ? ((int) $s->valor_snapshot - (int) $s->cobros->sum('monto')) : 0;
                        // Pendiente real de la sesión = lo pendiente en bloques + lo sin asignar.
                        // Que una parte no esté imputada no la hace desaparecer: se sigue debiendo.
                        $pendienteReal = $pendiente + $sinAsignar;
                    @endphp
                    <tr wire:key="sesion-{{ $s->id }}" class="border-t-2 border-b-1 border-gray-200 bg-amber-50">
                        <td class="whitespace-nowrap px-4 py-3 {{ $tono }}">{{ $s->fecha_hora->format('d/m/Y H:i') }}</td>

                        {{-- Estado: badge + lápiz (única acción rápida del row). Al editar,
                             select + guardar/cancelar. --}}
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

                        {{-- Valor: solo lectura en el row. Corregirlo vive en "Ver más" (D-036). --}}
                        <td class="px-4 py-3">
                            @if ($s->valorPrevisto() !== null)
                                <span class="{{ $tono }}">${{ number_format($s->valorPrevisto(), 0, ',', '.') }}</span>
                            @else
                                <a href="{{ route('pacientes.editar', ['paciente' => $paciente, 'volver' => 'ficha']) }}" class="text-xs font-medium text-amber-600 hover:text-amber-800" wire:navigate>Sin arancel</a>
                            @endif
                        </td>

                        {{-- Pendiente real: lo que todavía se debe de la sesión = pendiente en
                             bloques + sin asignar. Un turno que no cobra no debe nada. --}}
                        <td class="px-4 py-3">
                            @if (! $esPlata)
                                <span class="text-gray-400">—</span>
                            @elseif ($pendienteReal > 0)
                                <span class="font-medium text-red-600">${{ number_format($pendienteReal, 0, ',', '.') }}</span>
                            @elseif ($pendienteReal < 0)
                                <span class="font-medium text-emerald-600">${{ number_format($pendienteReal, 0, ',', '.') }}</span>
                            @else
                                <span class="text-gray-500">$0</span>
                            @endif
                        </td>

                        {{-- Cobrado: Σ bloques 'cobrado' de la sesión. Los bloques van siempre
                             desplegados debajo (D-036), sin chevron. --}}
                        <td class="px-4 py-3 {{ $tono }}">
                            {{ $esPlata ? '$'.number_format($cobrado, 0, ',', '.') : '—' }}
                        </td>

                        {{-- Acciones del row: "Ver más" (modal con todos los detalles). Asignar y
                             editar cada bloque vive en sus propias líneas, abajo. --}}
                        <td class="px-4 py-3 text-right">
                            <button
                                type="button"
                                wire:click="abrirDetalleSesion({{ $s->id }})"
                                title="Ver todos los detalles de la sesión"
                                class="text-xs font-medium text-gray-500 transition hover:text-gray-900 hover:underline"
                            >
                                Ver más
                            </button>
                        </td>
                    </tr>

                    {{-- Sin asignar (D-036): primera línea del desglose, siempre a la vista mientras
                         la sesión genere saldo. Muestra la plata sin imputar y ofrece "Asignar cobro"
                         (alta manual de un bloque sobre esa deuda, D-034). Fondo blanco. --}}
                    @if ($esPlata)
                        <tr wire:key="sinasignar-{{ $s->id }}" class="bg-white border-b-1 border-gray-200 text-xs">
                            <td class="px-4 py-1.5"></td>
                            <td class="px-4 py-1.5 italic text-gray-400">Sin asignar</td>
                            <td class="px-4 py-1.5 font-medium {{ $sinAsignar > 0 ? 'text-gray-700' : 'text-gray-400' }}">${{ number_format($sinAsignar, 0, ',', '.') }}</td>
                            <td class="px-4 py-1.5"></td>
                            <td class="px-4 py-1.5"></td>
                            <td class="px-4 py-1.5 text-right">
                                <button type="button" wire:click="abrirNuevoCobro({{ $s->id }})" title="Asignar un cobro a esta sesión"
                                    class="inline-flex items-center gap-1 text-xs font-medium text-emerald-700 transition hover:text-emerald-900 hover:underline">
                                    Asignar cobro
                                </button>
                            </td>
                        </tr>
                    @endif

                    {{-- Cobros de la sesión (D-029/D-036): un row por bloque, en blanco, alineados a
                         las columnas de arriba. Estado como texto de color, monto bajo Valor,
                         financiador tras el monto, y —si entró plata— modo y fecha bajo Cobrado.
                         "Editar" abre el modal que edita todo (y donde se cobra/condona/elimina). --}}
                    @foreach ($s->cobros as $c)
                        @php $quien = $c->financiador?->nombre ?? 'Paciente'; @endphp
                        <tr wire:key="cobro-{{ $c->id }}" class="bg-white text-xs hover:bg-amber-50">
                            <td class="px-4 py-1.5"></td>
                            <td class="px-4 py-1.5 text-gray-600">{{ $quien }}</td>
                            <td class="px-4 py-1.5 font-medium text-gray-900">${{ number_format((int) $c->monto, 0, ',', '.') }}</td>
                            <td class="px-4 py-1.5">
                                <span class="text-xs font-medium {{ $cobroText[$c->estado] ?? $cobroText['pendiente'] }}">
                                    {{ $cobroLabel[$c->estado] ?? $c->estado }}
                                </span>
                            </td>
                            <td class="px-4 py-1.5 text-gray-500">
                                @if ($c->estado === 'cobrado')
                                    {{ ucfirst($c->medio_pago) }} · {{ $c->fecha_cobro?->format('d/m/Y') }}
                                @endif
                            </td>
                            <td class="px-4 py-1.5 text-right">
                                <button type="button" wire:click="abrirEditarCobro({{ $c->id }})"
                                    class="text-xs font-medium text-gray-500 transition hover:text-gray-900 hover:underline">
                                    <x-icono name="lapiz" class="h-3 w-3" />
                                </button>
                            </td>
                        </tr>
                    @endforeach
                @empty
                    <tr>
                        <td colspan="6" class="px-4 py-8 text-center text-gray-500">Sin sesiones registradas.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
