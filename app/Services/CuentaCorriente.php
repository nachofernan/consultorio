<?php

namespace App\Services;

use App\Models\Cobro;
use App\Models\Paciente;
use App\Models\Sesion;

/**
 * Deriva el estado de cuenta de un paciente (axioma 2), sin una tabla Cargo ni un saldo
 * cacheado. El ancla es el PACIENTE: su saldo es la deuda entera de sus sesiones realizadas,
 * sin importar quién termine poniendo la plata (D-034).
 *
 * MODELO (D-034, revisa D-029/D-030): una sesión realizada es una deuda por su valor
 * congelado ({@see Sesion::valor_snapshot}, axioma 5). Esa deuda NO nace partida
 * en bloques: la sesión genera una NECESIDAD de imputar, no un bloque. Los {@see Cobro}
 * (bloques de imputación) son las DECISIONES que el usuario va tomando sobre tajadas de esa
 * deuda —"esto lo cobré", "esto lo cubre tal financiador", "esto lo condoné"—. La deuda que
 * todavía no tiene bloque (sin asignar) sigue siendo deuda: es el resto entre el valor y lo
 * que los bloques ya resolvieron.
 *
 *   saldo = Σ valor_snapshot de sesiones que generan saldo  −  Σ cobros 'cobrado'  −  Σ cobros 'condonado'
 *
 * 'cobrado' = plata que entró (ya no se debe); 'condonado' = deuda dada de baja sin plata
 * (tampoco se debe). Lo 'pendiente' y lo sin asignar NO se restan: son justamente lo que
 * todavía se debe.
 *
 * El corte por financiador es una LECTURA SECUNDARIA adentro de ese saldo, no otra verdad:
 * {@see pendienteInstitucion()} es lo imputado a una institución y aún no cobrado;
 * {@see deudaPaciente()} es todo el resto —lo del propio paciente MÁS lo sin asignar—. El
 * pagador final siempre es el paciente; que una tajada se derive a una obra social, coseguro
 * o IPROSS es una anotación sobre esa tajada, no le cambia el dueño de la deuda.
 *
 * Vive en app/Services (axioma 3): lógica pura de dominio, testeable sin HTTP ni Livewire.
 */
class CuentaCorriente
{
    /**
     * Saldo del paciente = deuda de sus sesiones realizadas menos lo ya resuelto (D-034).
     * La deuda es Σ valor_snapshot de las sesiones que generan saldo ({@see Sesion::scopeGeneranSaldo()},
     * axioma 6); de ahí se restan los cobros 'cobrado' (entró la plata) y 'condonado' (baja
     * sin plata). Lo que quede —bloques 'pendiente' MÁS la deuda sin asignar a ningún bloque—
     * es el saldo: la plata que todavía se debe.
     *
     * Es el punto clave de D-034: una sesión realizada sin ningún cobro debe su valor entero
     * (no arma bloques sola); el bloque nace cuando el usuario decide algo sobre una tajada.
     *
     * Pesos enteros (D-007); 0 = al día, > 0 debe. PUEDE ser negativo (D-035): imputar de más una
     * sesión —un cobro 'cobrado' por encima de su deuda— deja saldo a favor, y el alta no lo bloquea
     * (avisa, no impide). Lo que sigue diferido es la cabeza del adelanto puro (cobro sin sesión). No
     * se cachea (README §15): con ~32 pacientes el recálculo on-the-fly sobra; si se cachea, el cache
     * será una proyección de este cálculo, no al revés.
     *
     * Cubierto por: tests/Feature/Services/CuentaCorrienteTest.php ('una sesion realizada sin
     * cobros debe su valor entero', 'un cobro cobrado baja el saldo', 'un cobro condonado baja
     * el saldo sin plata', 'un cobro pendiente no baja el saldo', 'una sesion no realizada no
     * suma aunque tenga valor', 'imputar de mas una sesion deja el saldo negativo a favor').
     */
    public function saldo(Paciente $paciente): int
    {
        $deuda = (int) $paciente->sesiones()->generanSaldo()->sum('valor_snapshot');

        $resuelto = (int) $paciente->cobros()
            ->whereIn('cobros.estado', ['cobrado', 'condonado'])
            ->sum('cobros.monto');

        return $deuda - $resuelto;
    }

    /**
     * Lo que está pendiente de las INSTITUCIONES (D-034): Σ monto de los cobros 'pendiente'
     * con financiador_id NO-NULL (una tajada imputada a una obra social / prepaga / financiador,
     * sin importar cuál, y todavía no cobrada). Para un particular puro da 0.
     *
     * Es un corte del {@see saldo()}: la parte de la deuda que ya decidiste que la pone una
     * institución. Pesos enteros (D-007).
     *
     * Cubierto por: tests/Feature/Services/CuentaCorrienteTest.php ('un bloque pendiente a una
     * institucion cuenta como pendiente institucional', 'un bloque institucional cobrado deja
     * de estar pendiente').
     */
    public function pendienteInstitucion(Paciente $paciente): int
    {
        return (int) $paciente->cobros()
            ->where('cobros.estado', 'pendiente')
            ->whereNotNull('cobros.financiador_id')
            ->sum('cobros.monto');
    }

    /**
     * Lo que debe el PROPIO paciente (D-034): el saldo total menos lo pendiente de las
     * instituciones. Absorbe todo lo que no está imputado a una institución —los bloques
     * pendientes sin financiador Y la deuda sin asignar a ningún bloque—, porque el pagador
     * final es el paciente hasta que una tajada se derive a otro.
     *
     * Definido como resta del saldo para que la invariante `deudaPaciente + pendienteInstitucion
     * == saldo` valga por construcción (no dos cálculos que puedan divergir, axioma 2). Para un
     * particular es todo el saldo; para una obra social pura da 0. Pesos enteros (D-007).
     *
     * Cubierto por: tests/Feature/Services/CuentaCorrienteTest.php ('la deuda sin asignar cae
     * del lado del paciente', 'la deuda del paciente y el pendiente institucional suman el
     * saldo total').
     */
    public function deudaPaciente(Paciente $paciente): int
    {
        return $this->saldo($paciente) - $this->pendienteInstitucion($paciente);
    }
}
