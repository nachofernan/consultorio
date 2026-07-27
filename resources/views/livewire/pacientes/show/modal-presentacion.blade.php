{{-- ================= MODAL ARMAR PRESENTACIÓN ================= --}}
{{-- Arma un lote nuevo (D-025) con las sesiones realizadas del paciente que todavía no
     están agrupadas y tienen parte institucional. El período se deriva de la sesión más
     antigua tildada; el financiador es el institucional del paciente (pagador o, si no
     tiene, cobertura). Recibe $sesionesElegibles y $financiadorInstitucional. --}}
@if ($mostrarPresentacion)
    <div class="fixed inset-0 z-40 flex items-start justify-center overflow-y-auto bg-gray-900/40 p-4 pt-16">
        <div class="w-full max-w-lg rounded-xl border border-gray-200 bg-white shadow-lg" wire:key="modal-presentacion">
            <div class="flex items-center justify-between border-b border-gray-100 px-5 py-3">
                <div>
                    <h2 class="text-sm font-semibold text-gray-900">Armar presentación</h2>
                    <p class="text-xs text-gray-500">
                        Se factura a {{ $financiadorInstitucional?->nombre }}. El período toma el mes de la sesión más antigua tildada.
                    </p>
                </div>
                <button type="button" wire:click="cerrarPresentacion" class="rounded p-1 text-gray-400 transition hover:bg-gray-100 hover:text-gray-900">
                    <x-icono name="equis" />
                </button>
            </div>

            <form wire:submit="armarPresentacion" class="px-5 py-4">
                @error('sesionesParaPresentacion') <p class="mb-3 text-xs text-red-600">{{ $message }}</p> @enderror

                @if ($sesionesElegibles->isEmpty())
                    <p class="py-6 text-center text-sm text-gray-500">No hay sesiones sueltas para agrupar: todas las realizadas ya están en un lote, o no tienen parte institucional.</p>
                @else
                    <div class="max-h-80 space-y-1 overflow-y-auto">
                        @foreach ($sesionesElegibles as $s)
                            <label class="flex items-center justify-between gap-3 rounded-lg px-2 py-2 text-sm hover:bg-gray-50">
                                <span class="flex items-center gap-2">
                                    <input type="checkbox" wire:model="sesionesParaPresentacion" value="{{ $s->id }}" class="rounded border-gray-300 text-gray-900 focus:ring-gray-500">
                                    {{ $s->fecha_hora->format('d/m/Y') }}
                                </span>
                                <span class="text-gray-500">
                                    valor ${{ number_format((int) $s->valor_snapshot, 0, ',', '.') }} · institución ${{ number_format($s->parteInstitucion(), 0, ',', '.') }}
                                </span>
                            </label>
                        @endforeach
                    </div>
                @endif

                <div class="mt-4 flex items-center justify-end gap-3 border-t border-gray-100 pt-4">
                    <button type="button" wire:click="cerrarPresentacion" class="text-sm text-gray-500 hover:text-gray-900">Cancelar</button>
                    @if ($sesionesElegibles->isNotEmpty())
                        <button type="submit" wire:loading.attr="disabled" wire:target="armarPresentacion"
                            class="rounded-lg bg-gray-900 px-4 py-2 text-sm font-medium text-white transition hover:bg-gray-800 disabled:cursor-not-allowed disabled:opacity-70">
                            Armar presentación
                        </button>
                    @endif
                </div>
            </form>
        </div>
    </div>
@endif
