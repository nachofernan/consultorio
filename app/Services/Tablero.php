<?php

namespace App\Services;

use App\Models\Paciente;
use App\Models\Pago;
use App\Models\Sesion;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Arma la vista agregada de la plata del profesional: la pregunta que define el
 * producto —"¿quién me debe, cuánto cobré este mes, cuánto me falta?"— pero mirando
 * TODOS los pacientes a la vez, no uno (README, axioma 1).
 *
 * Vive en app/Services (axioma 3): es agregación de dominio, testeable sin HTTP ni
 * Livewire. Y no reimplementa la fórmula de saldo: se apoya en
 * {@see CuentaCorriente::saldo()}, que ya es la fuente de verdad testeada (axioma 2).
 * Así el total del tablero no puede divergir del saldo que muestra la ficha: los dos
 * salen del mismo cálculo.
 *
 * "Pendiente de obras sociales" queda deliberadamente afuera: no existe hasta que
 * haya financiadores (Fase 1, D-014). Meter un cero fijo mentiría.
 */
class Tablero
{
    public function __construct(private CuentaCorriente $cuentaCorriente) {}

    /**
     * Plata efectivamente cobrada en el mes: Σ monto de los pagos con fecha dentro
     * del mes de $mes. Cuenta el pago tenga o no sesión imputada (un anticipo es
     * plata que entró igual, D-014).
     *
     * Cubierto por: 'cobrado del mes suma solo los pagos de ese mes'
     * (tests/Feature/Services/TableroTest.php).
     */
    public function cobradoEnMes(CarbonInterface $mes): int
    {
        $inicio = $mes->copy()->startOfMonth();
        $fin = $mes->copy()->endOfMonth();

        return (int) Pago::query()
            ->whereBetween('fecha', [$inicio->toDateString(), $fin->toDateString()])
            ->sum('monto');
    }

    /**
     * Plata producida en el mes: Σ valor_snapshot de las sesiones que generan saldo
     * (realizada/recuperada, axioma 6) con fecha_hora dentro del mes. Es lo que se
     * facturó, haya sido cobrado o no —por eso mira sesiones, no pagos.
     *
     * Cubierto por: 'facturado del mes suma solo las sesiones con saldo de ese mes'
     * (tests/Feature/Services/TableroTest.php).
     */
    public function facturadoEnMes(CarbonInterface $mes): int
    {
        $inicio = $mes->copy()->startOfMonth();
        $fin = $mes->copy()->endOfMonth();

        return (int) Sesion::query()
            ->generanSaldo()
            ->whereBetween('fecha_hora', [$inicio, $fin])
            ->sum('valor_snapshot');
    }

    /**
     * El panorama financiero del mes en una sola pasada: los dos flujos del mes
     * (cobrado/facturado), los dos acumulados de cuenta corriente (lo que le deben y
     * lo que tiene a favor) y la lista de deudores ordenada de mayor a menor.
     *
     * Todo lo que es cuenta corriente se deriva del saldo por paciente de
     * {@see CuentaCorriente::saldo()}: los totales son la suma de esos saldos, no un
     * cálculo paralelo (axioma 2). Un saldo a favor (negativo) NO descuenta de la
     * deuda ajena —son dos números distintos: lo que me deben y lo que ya cobré de
     * más—, por eso se separan.
     *
     * No se cachea: con ~32 pacientes el recálculo on-the-fly sobra y la estrategia
     * de cache sigue abierta (README §15), igual que en CuentaCorriente::saldo(). Si
     * algún día se cachea, este es el punto que consume el cache, no otro cálculo.
     *
     * Cubierto por: 'me deben suma solo los saldos deudores', 'a favor suma los
     * saldos negativos', 'un saldo a favor no descuenta de la deuda total', 'los
     * deudores salen ordenados de mayor a menor' y 'el panorama no cuenta pacientes
     * de otro profesional' (tests/Feature/Services/TableroTest.php).
     *
     * @return array{
     *     mes: CarbonInterface,
     *     cobradoMes: int,
     *     facturadoMes: int,
     *     deudaTotal: int,
     *     aFavorTotal: int,
     *     deudores: Collection<int, array{paciente: Paciente, saldo: int}>,
     * }
     */
    public function panorama(CarbonInterface $mes): array
    {
        $saldos = Paciente::query()->get()->map(fn (Paciente $paciente): array => [
            'paciente' => $paciente,
            'saldo' => $this->cuentaCorriente->saldo($paciente),
        ]);

        $deudores = $saldos
            ->filter(fn (array $fila): bool => $fila['saldo'] > 0)
            ->sortByDesc('saldo')
            ->values();

        $deudaTotal = (int) $deudores->sum('saldo');

        $aFavorTotal = (int) $saldos
            ->filter(fn (array $fila): bool => $fila['saldo'] < 0)
            ->sum(fn (array $fila): int => abs($fila['saldo']));

        return [
            'mes' => $mes,
            'cobradoMes' => $this->cobradoEnMes($mes),
            'facturadoMes' => $this->facturadoEnMes($mes),
            'deudaTotal' => $deudaTotal,
            'aFavorTotal' => $aFavorTotal,
            'deudores' => $deudores,
        ];
    }
}
