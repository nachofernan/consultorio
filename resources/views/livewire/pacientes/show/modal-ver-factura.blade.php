{{-- ================= MODAL "VER FACTURA" (SOLO LECTURA) ================= --}}
{{-- El detalle completo de una factura del paciente, particular o institucional: sus datos
     fiscales y el listado de sesiones que factura (de sus cobros si es particular, o de los
     cobros de su presentación si es institucional — esas no etiquetan cobros propios, cuelgan
     del lote entero via presentacion_id). Mismo lenguaje visual que el modal de detalle de
     presentaciones. Recibe $facturaViendo. --}}
@if ($facturaViendo !== null)
    @php
        $esInstitucionalVer = $facturaViendo->presentacion_id !== null;
        $cobrosFacturaVer = $esInstitucionalVer ? $facturaViendo->presentacion->cobros : $facturaViendo->cobros;
    @endphp
    <div class="fixed inset-0 z-40 flex items-start justify-center overflow-y-auto bg-gray-900/40 p-4 pt-16">
        <div class="w-full max-w-lg rounded-xl border border-gray-200 bg-white shadow-lg" wire:key="modal-ver-factura-{{ $facturaViendo->id }}">
            <div class="flex items-start justify-between border-b border-gray-100 px-5 py-3">
                <div>
                    <h2 class="text-sm font-semibold text-gray-900">Factura {{ $facturaViendo->numero ?? 'sin número' }}</h2>
                    <p class="text-xs text-gray-500">
                        {{ $esInstitucionalVer ? ($facturaViendo->financiador->nombre ?? '—') : 'Particular' }}
                        · {{ $facturaViendo->fecha_emision->format('d/m/Y') }}
                        @if ($facturaViendo->tipo) · Tipo {{ $facturaViendo->tipo }} @endif
                    </p>
                </div>
                <button type="button" wire:click="cerrarVerFactura" class="rounded p-1 text-gray-400 transition hover:bg-gray-100 hover:text-gray-900">
                    <x-icono name="equis" />
                </button>
            </div>

            <div class="px-5 py-4">
                @if ($facturaViendo->observaciones)
                    <p class="mb-3 text-xs text-gray-500">{{ $facturaViendo->observaciones }}</p>
                @endif

                <table class="min-w-full text-xs">
                    <tbody class="divide-y divide-gray-50">
                        @forelse ($cobrosFacturaVer->sortBy(fn ($c) => optional($c->sesion)->fecha_hora) as $c)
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
                            <td class="py-2 font-semibold text-gray-900">${{ number_format($facturaViendo->monto, 0, ',', '.') }}</td>
                        </tr>
                    </tfoot>
                </table>
            </div>

            <div class="flex items-center justify-end border-t border-gray-100 px-5 py-3">
                <button type="button" wire:click="cerrarVerFactura" class="text-sm text-gray-500 hover:text-gray-900">Cerrar</button>
            </div>
        </div>
    </div>
@endif
