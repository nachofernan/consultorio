<?php

namespace App\Services;

use App\Models\Cobro;
use App\Models\Paciente;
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
 * "Me deben" se abre en dos (D-023): lo que deben los propios pacientes y lo pendiente de
 * sus instituciones, derivado de {@see CuentaCorriente::deudaPaciente()} y
 * {@see CuentaCorriente::pendienteInstitucion()}.
 */
class Tablero
{
    public function __construct(private CuentaCorriente $cuentaCorriente) {}

    /**
     * Plata efectivamente cobrada en el mes (Etapa 3 de D-029): Σ monto de los COBROS
     * 'cobrado' con fecha_cobro dentro del mes de $mes. Antes sumaba los pagos; ahora la
     * plata que entró son los bloques dados vuelta a 'cobrado' —del paciente o de una
     * institución, da igual: entró igual—. Los 'condonado' no cuentan (bajaron la deuda sin
     * plata).
     *
     * Cubierto por: 'cobrado del mes suma solo los cobros de ese mes'
     * (tests/Feature/Services/TableroTest.php).
     */
    public function cobradoEnMes(CarbonInterface $mes): int
    {
        $inicio = $mes->copy()->startOfMonth();
        $fin = $mes->copy()->endOfMonth();

        return (int) Cobro::query()
            ->where('estado', 'cobrado')
            ->whereBetween('fecha_cobro', [$inicio->toDateString(), $fin->toDateString()])
            ->sum('monto');
    }

    /**
     * Plata producida en el mes: Σ valor_snapshot de las sesiones que generan saldo
     * (realizada, axioma 6) con fecha_hora dentro del mes. Es lo que se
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
     * (cobrado/facturado), los acumulados de cuenta corriente (lo que le deben los
     * pacientes, lo pendiente de las instituciones y lo que tienen a favor) y la lista
     * de deudores ordenada de mayor a menor.
     *
     * Todo lo que es cuenta corriente se deriva del split por paciente de
     * {@see CuentaCorriente::deudaPaciente()} y {@see CuentaCorriente::pendienteInstitucion()}
     * (D-023): no un cálculo paralelo (axioma 2). "Me deben" son los pacientes; lo pendiente
     * de las instituciones se cuenta aparte —son plata que espera de distinto lado—. Un saldo
     * a favor (el paciente pagó de más) NO descuenta de la deuda ajena: se separa.
     *
     * No se cachea: con ~32 pacientes el recálculo on-the-fly sobra y la estrategia
     * de cache sigue abierta (README §15). Si algún día se cachea, este es el punto que
     * consume el cache, no otro cálculo.
     *
     * Cubierto por: 'me deben suma solo los saldos deudores', 'a favor suma los
     * saldos negativos', 'un saldo a favor no descuenta de la deuda total', 'los
     * deudores salen ordenados de mayor a menor', 'el pendiente de instituciones suma la
     * parte institucional' y 'el panorama no cuenta pacientes de otro profesional'
     * (tests/Feature/Services/TableroTest.php).
     *
     * @return array{
     *     mes: CarbonInterface,
     *     cobradoMes: int,
     *     facturadoMes: int,
     *     deudaTotal: int,
     *     aFavorTotal: int,
     *     pendienteInstituciones: int,
     *     deudores: Collection<int, array{paciente: Paciente, saldo: int}>,
     * }
     */
    public function panorama(CarbonInterface $mes): array
    {
        $filas = Paciente::query()->get()->map(fn (Paciente $paciente): array => [
            'paciente' => $paciente,
            'deudaPaciente' => $this->cuentaCorriente->deudaPaciente($paciente),
            'pendienteInstitucion' => $this->cuentaCorriente->pendienteInstitucion($paciente),
        ]);

        $deudores = $filas
            ->filter(fn (array $fila): bool => $fila['deudaPaciente'] > 0)
            ->sortByDesc('deudaPaciente')
            ->map(fn (array $fila): array => [
                'paciente' => $fila['paciente'],
                'saldo' => $fila['deudaPaciente'],
            ])
            ->values();

        $deudaTotal = (int) $deudores->sum('saldo');

        $aFavorTotal = (int) $filas
            ->filter(fn (array $fila): bool => $fila['deudaPaciente'] < 0)
            ->sum(fn (array $fila): int => abs($fila['deudaPaciente']));

        $pendienteInstituciones = (int) $filas
            ->filter(fn (array $fila): bool => $fila['pendienteInstitucion'] > 0)
            ->sum('pendienteInstitucion');

        return [
            'mes' => $mes,
            'cobradoMes' => $this->cobradoEnMes($mes),
            'facturadoMes' => $this->facturadoEnMes($mes),
            'deudaTotal' => $deudaTotal,
            'aFavorTotal' => $aFavorTotal,
            'pendienteInstituciones' => $pendienteInstituciones,
            'deudores' => $deudores,
        ];
    }
}
