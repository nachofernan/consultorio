{{-- ================= MODAL VER / EDITAR FACTURA DEL PACIENTE ================= --}}
{{-- Abre desde la fila de la tabla de facturas. Deja corregir los campos fiscales (número,
     fecha, tipo, monto, observaciones, estado) y re-elegir qué sesiones agrupa. El monto es
     libre (D-028 revisado): se precarga con la Σ de las sesiones tildadas y avisa (blando) si se
     despega. Mover el estado (creada/presentada/cobrada) es solo etiqueta: cobrar de verdad los
     bloques pendientes es el checkbox opcional de abajo, nunca automático. Se puede eliminar (sus
     sesiones vuelven a estar facturables). Recibe $facturaEditando, $sesionesFacturaEditables y
     $montoFacturableEditPorSesion. --}}
@if ($facturaEditando !== null)
    @php
        $sumaSelEdit = collect($sesionesFacturaEdit)->sum(fn ($id) => $montoFacturableEditPorSesion[(int) $id] ?? 0);
        $estadoLabelFactura = ['creada' => 'Creada', 'presentada' => 'Presentada', 'cobrada' => 'Cobrada'];
        // Cuántos cobros pendientes tiene hoy la factura: el número que ofrece saldar el checkbox.
        $pendientesDeLaFactura = $facturaEditando->cobros->where('estado', 'pendiente')->count();
    @endphp
    <div class="fixed inset-0 z-40 flex items-start justify-center overflow-y-auto bg-gray-900/40 p-4 pt-16">
        <div class="w-full max-w-lg rounded-xl border border-gray-200 bg-white shadow-lg" wire:key="modal-editar-factura">
            <div class="flex items-center justify-between border-b border-gray-100 px-5 py-3">
                <div>
                    <h2 class="text-sm font-semibold text-gray-900">Ver / editar factura</h2>
                    <p class="text-xs text-gray-500">Comprobante emitido al paciente. Podés corregir sus datos o qué sesiones cubre.</p>
                </div>
                <button type="button" wire:click="cerrarEditarFactura" class="rounded p-1 text-gray-400 transition hover:bg-gray-100 hover:text-gray-900">
                    <x-icono name="equis" />
                </button>
            </div>

            <form wire:submit="guardarEditarFactura" class="px-5 py-4">
                <div class="mb-4 grid grid-cols-3 gap-3">
                    <div class="col-span-2">
                        <label class="mb-1 block text-xs font-medium text-gray-600">Número</label>
                        <input type="text" wire:model="numeroFacturaEdit" placeholder="B-0001-00000001"
                            class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm focus:border-gray-500 focus:ring-gray-500">
                        @error('numeroFacturaEdit') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-medium text-gray-600">Fecha</label>
                        <input type="date" wire:model="fechaFacturaEdit"
                            class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm focus:border-gray-500 focus:ring-gray-500">
                        @error('fechaFacturaEdit') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                </div>

                <div class="mb-4 grid grid-cols-3 gap-3">
                    <div>
                        <label class="mb-1 block text-xs font-medium text-gray-600">Monto</label>
                        <div class="relative">
                            <span class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-sm text-gray-400">$</span>
                            <input type="number" min="1" wire:model.blur="montoFacturaEdit"
                                class="w-full rounded-lg border border-gray-300 bg-white py-2 pl-6 pr-3 text-sm focus:border-gray-500 focus:ring-gray-500">
                        </div>
                        @error('montoFacturaEdit') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                        @if ($sumaSelEdit > 0 && (int) $montoFacturaEdit !== $sumaSelEdit)
                            <p class="mt-1 text-xs text-amber-600">Distinto del total de las sesiones tildadas (${{ number_format($sumaSelEdit, 0, ',', '.') }}).</p>
                        @endif
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-medium text-gray-600">Estado</label>
                        <select wire:model.live="estadoFacturaEdit"
                            class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm focus:border-gray-500 focus:ring-gray-500">
                            @foreach (\App\Models\Factura::ESTADOS as $e)
                                <option value="{{ $e }}">{{ $estadoLabelFactura[$e] ?? $e }}</option>
                            @endforeach
                        </select>
                        @error('estadoFacturaEdit') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-medium text-gray-600">Tipo <span class="text-gray-400">(opcional)</span></label>
                        <input type="text" wire:model="tipoFacturaEdit" placeholder="A / B / C"
                            class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm focus:border-gray-500 focus:ring-gray-500">
                        @error('tipoFacturaEdit') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                    </div>
                </div>

                <div class="mb-4">
                    <label class="mb-1 block text-xs font-medium text-gray-600">Observaciones <span class="text-gray-400">(opcional)</span></label>
                    <textarea wire:model="observacionesFacturaEdit" rows="2" placeholder="Nota interna del comprobante…"
                        class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm focus:border-gray-500 focus:ring-gray-500"></textarea>
                    @error('observacionesFacturaEdit') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                </div>

                <p class="mb-1 text-xs font-medium text-gray-600">Sesiones que cubre</p>
                @error('sesionesFacturaEdit') <p class="mb-2 text-xs text-red-600">{{ $message }}</p> @enderror

                @if ($sesionesFacturaEditables->isEmpty())
                    <p class="py-6 text-center text-sm text-gray-500">No hay sesiones facturables para esta factura.</p>
                @else
                    <div class="max-h-72 space-y-1 overflow-y-auto">
                        @foreach ($sesionesFacturaEditables as $s)
                            <label class="flex items-center justify-between gap-3 rounded-lg px-2 py-2 text-sm hover:bg-gray-50">
                                <span class="flex items-center gap-2">
                                    <input type="checkbox" wire:model.live="sesionesFacturaEdit" value="{{ $s->id }}" class="rounded border-gray-300 text-gray-900 focus:ring-gray-500">
                                    {{ $s->fecha_hora->format('d/m/Y') }}
                                </span>
                                <span class="text-gray-500">
                                    paciente ${{ number_format($montoFacturableEditPorSesion[$s->id] ?? 0, 0, ',', '.') }}
                                </span>
                            </label>
                        @endforeach
                    </div>
                @endif

                {{-- Cascada OPCIONAL: al pasar la factura a 'cobrada', ofrecer saldar sus cobros
                     pendientes. Nunca obligatorio: sin el tilde, 'cobrada' es solo la etiqueta. --}}
                @if ($estadoFacturaEdit === 'cobrada' && $pendientesDeLaFactura > 0)
                    <div class="mt-4 rounded-lg border border-emerald-200 bg-emerald-50/60 px-3 py-3">
                        <label class="flex items-start gap-2.5 text-sm text-gray-700">
                            <input type="checkbox" wire:model.live="saldarFacturaEdit" class="mt-0.5 rounded border-gray-300 text-emerald-600 focus:ring-emerald-500">
                            <span>
                                Marcar también como cobrados los
                                <span class="font-semibold">{{ $pendientesDeLaFactura }}</span>
                                cobro{{ $pendientesDeLaFactura === 1 ? '' : 's' }} pendiente{{ $pendientesDeLaFactura === 1 ? '' : 's' }} de esta factura.
                            </span>
                        </label>

                        @if ($saldarFacturaEdit)
                            <div class="mt-3 grid grid-cols-2 gap-3 pl-7">
                                <div>
                                    <label class="mb-1 block text-xs font-medium text-gray-600">Fecha de cobro</label>
                                    <input type="date" wire:model="saldarFacturaEditFecha"
                                        class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm focus:border-gray-500 focus:ring-gray-500">
                                    @error('saldarFacturaEditFecha') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                                </div>
                                <div>
                                    <label class="mb-1 block text-xs font-medium text-gray-600">Medio</label>
                                    <select wire:model="saldarFacturaEditMedio"
                                        class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm focus:border-gray-500 focus:ring-gray-500">
                                        <option value="transferencia">Transferencia</option>
                                        <option value="efectivo">Efectivo</option>
                                    </select>
                                    @error('saldarFacturaEditMedio') <p class="mt-1 text-xs text-red-600">{{ $message }}</p> @enderror
                                </div>
                            </div>
                        @endif
                    </div>
                @endif

                <div class="mt-4 flex items-center justify-between gap-3 border-t border-gray-100 pt-4">
                    <button type="button" wire:click="eliminarFactura" wire:confirm="¿Eliminar esta factura? Sus sesiones vuelven a estar facturables."
                        class="text-sm text-red-600 hover:text-red-800">Eliminar</button>
                    <div class="flex items-center gap-3">
                        <button type="button" wire:click="cerrarEditarFactura" class="text-sm text-gray-500 hover:text-gray-900">Cancelar</button>
                        <button type="submit" wire:loading.attr="disabled" wire:target="guardarEditarFactura"
                            class="rounded-lg bg-gray-900 px-4 py-2 text-sm font-medium text-white transition hover:bg-gray-800 disabled:cursor-not-allowed disabled:opacity-70">
                            Guardar
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>
@endif
