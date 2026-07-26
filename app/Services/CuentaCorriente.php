<?php

namespace App\Services;

use App\Models\Paciente;

/**
 * Deriva el estado de cuenta de un paciente a partir de la fuente de verdad —sus
 * sesiones y sus pagos— sin una tabla Cargo ni un saldo cacheado (axioma 2, D-014).
 *
 * En el circuito chico el unico deudor posible es el propio paciente, asi que el saldo
 * es simplemente lo que debio por sus sesiones que generan cargo menos lo que pago.
 * Vive en app/Services (axioma 3): logica pura de dominio, testeable sin HTTP ni
 * Livewire. Cuando aparezca un financiador, este calculo se extiende, no se reescribe
 * en una vista.
 */
class CuentaCorriente
{
    /**
     * Saldo del paciente = Σ valor_snapshot de sus sesiones que generan saldo
     * (realizada, axioma 6) − Σ monto de todos sus pagos (con o sin sesion
     * imputada: un anticipo resta igual).
     *
     * Devuelve pesos enteros (D-007). Positivo = el paciente debe; 0 = al dia;
     * negativo = saldo a favor (pago un anticipo que todavia no consumio).
     *
     * No se cachea todavia: con ~32 pacientes el recalculo on-the-fly sobra y la
     * estrategia de cache sigue abierta (README §15). Cuando se cachee, el cache sera
     * una proyeccion de este calculo, no al reves.
     *
     * Cubierto por: tests/Feature/Services/CuentaCorrienteTest.php.
     */
    public function saldo(Paciente $paciente): int
    {
        $debe = (int) $paciente->sesiones()->generanSaldo()->sum('valor_snapshot');
        $pago = (int) $paciente->pagos()->sum('monto');

        return $debe - $pago;
    }

    /**
     * Lo que me debe el PROPIO paciente (D-023): Σ de la parte a cargo del paciente de sus
     * sesiones que generan saldo (copago_snapshot, con fallback al valor total para las filas
     * previas al split, {@see Sesion::partePaciente()}) − Σ de los pagos con origen 'paciente'.
     *
     * Es un corte del {@see saldo()}, no otro cálculo: junto con {@see pendienteInstitucion()}
     * suman exacto el saldo total (invariante testeada). Positivo = el paciente debe; negativo =
     * pagó de más y quedó a favor. Pesos enteros (D-007).
     *
     * Cubierto por: tests/Feature/Services/CuentaCorrienteTest.php ('la deuda del paciente
     * cuenta solo su parte y sus pagos', 'la deuda y el pendiente suman el saldo total').
     */
    public function deudaPaciente(Paciente $paciente): int
    {
        $debe = (int) $paciente->sesiones()->generanSaldo()
            ->selectRaw('COALESCE(SUM(COALESCE(copago_snapshot, valor_snapshot)), 0) as total')
            ->value('total');

        $pago = (int) $paciente->pagos()->where('origen', 'paciente')->sum('monto');

        return $debe - $pago;
    }

    /**
     * Lo que está pendiente de las INSTITUCIONES (D-023): Σ de la parte a cargo de la
     * institución de las sesiones que generan saldo (`valor − copago`, {@see
     * Sesion::parteInstitucion()}) − Σ de los pagos con origen 'financiador'. Para un paciente
     * particular da 0 (nadie institucional debe nada); para prepaga es el resto tras el copago;
     * para obra social es el valor entero.
     *
     * Corte del {@see saldo()} complementario a {@see deudaPaciente()}: los dos suman el saldo
     * total. Pesos enteros (D-007).
     *
     * Cubierto por: tests/Feature/Services/CuentaCorrienteTest.php ('el pendiente de institución
     * cuenta el resto tras el copago', 'la deuda y el pendiente suman el saldo total').
     */
    public function pendienteInstitucion(Paciente $paciente): int
    {
        $debe = (int) $paciente->sesiones()->generanSaldo()
            ->selectRaw('COALESCE(SUM(valor_snapshot - COALESCE(copago_snapshot, valor_snapshot)), 0) as total')
            ->value('total');

        $pago = (int) $paciente->pagos()->where('origen', 'financiador')->sum('monto');

        return $debe - $pago;
    }
}
