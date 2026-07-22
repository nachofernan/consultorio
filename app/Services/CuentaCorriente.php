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
     * (realizada/recuperada, axioma 6) − Σ monto de todos sus pagos (con o sin sesion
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
}
