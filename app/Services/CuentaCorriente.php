<?php

namespace App\Services;

use App\Models\Paciente;

/**
 * Deriva el estado de cuenta de un paciente a partir de la fuente de verdad —sus
 * COBROS (bloques de imputacion, D-029)— sin una tabla Cargo ni un saldo cacheado
 * (axioma 2).
 *
 * ETAPA 2 (D-029): el saldo dejo de salir de valor_snapshot/copago_snapshot menos los
 * pagos. Ahora una sesion realizada es una deuda partida en cobros {@see Cobro}, y cada
 * cobro dice cuanto, a quien (financiador_id null = el paciente; no-null = una institucion)
 * y en que estado esta. El saldo es simplemente la plata que TODAVIA no entro: la suma de
 * los cobros 'pendiente'. Los 'cobrado' ya entraron (no son saldo) y los 'condonado' salieron
 * de la deuda sin plata (tampoco): el filtro 'pendiente' cubre los dos.
 *
 * CuentaCorriente NO discrimina QUIEN es el financiador —solo null vs no-null—: el corte es
 * "lo que debe el propio paciente" contra "lo que espero de una institucion", sin importar
 * cual. Vive en app/Services (axioma 3): logica pura de dominio, testeable sin HTTP ni Livewire.
 *
 * La tabla `pagos` queda JUBILADA como fuente del saldo (la escribe la UI vieja, huerfana hasta
 * la Etapa 3, pero ya no mueve un peso de este calculo).
 */
class CuentaCorriente
{
    /**
     * Saldo del paciente = Σ monto de sus cobros 'pendiente' (D-029). Es la plata que todavia
     * no entro, sin importar de quien se espera. Los cobros 'cobrado' ya entraron y los
     * 'condonado' se dieron de baja sin plata: ninguno de los dos es saldo.
     *
     * Suma sobre {@see Paciente::cobros()} (los cobros que cuelgan de las sesiones del
     * paciente). Los cobros con sesion_id null (adelanto) estan diferidos y no existen aun;
     * por eso el saldo ya no puede ser negativo (no hay saldo a favor sin la cabeza del
     * adelanto). Pesos enteros (D-007); 0 = al dia.
     *
     * No se cachea todavia: con ~32 pacientes el recalculo on-the-fly sobra y la estrategia
     * de cache sigue abierta (README §15). Cuando se cachee, el cache sera una proyeccion de
     * este calculo, no al reves.
     *
     * Cubierto por: tests/Feature/Services/CuentaCorrienteTest.php ('las sesiones realizada
     * suman a la deuda via sus cobros', 'un cobro cobrado no suma al saldo', 'un cobro
     * condonado no suma al saldo', 'un pago parcial es un split de dos cobros').
     */
    public function saldo(Paciente $paciente): int
    {
        return (int) $paciente->cobros()
            ->where('cobros.estado', 'pendiente')
            ->sum('cobros.monto');
    }

    /**
     * Lo que me debe el PROPIO paciente (D-029): Σ monto de sus cobros 'pendiente' con
     * financiador_id NULL (los que paga el propio paciente). Es un corte del {@see saldo()},
     * no otro calculo: junto con {@see pendienteInstitucion()} suma exacto el saldo total
     * (todo cobro pendiente cae de un lado o del otro; invariante testeada).
     *
     * Pesos enteros (D-007). Para un particular es todo el saldo; para una obra social pura da 0.
     *
     * Cubierto por: tests/Feature/Services/CuentaCorrienteTest.php ('para un particular toda la
     * deuda es del paciente y no hay pendiente institucional', 'la deuda y el pendiente suman el
     * saldo total').
     */
    public function deudaPaciente(Paciente $paciente): int
    {
        return (int) $paciente->cobros()
            ->where('cobros.estado', 'pendiente')
            ->whereNull('cobros.financiador_id')
            ->sum('cobros.monto');
    }

    /**
     * Lo que esta pendiente de las INSTITUCIONES (D-029): Σ monto de los cobros 'pendiente' con
     * financiador_id NO-NULL (imputados a una obra social / prepaga / financiador, sin importar
     * cual). Para un particular da 0; para prepaga es el resto tras el copago; para obra social
     * es el valor entero.
     *
     * Corte del {@see saldo()} complementario a {@see deudaPaciente()}: los dos suman el saldo
     * total. Pesos enteros (D-007).
     *
     * Cubierto por: tests/Feature/Services/CuentaCorrienteTest.php ('para una obra social todo
     * queda pendiente de la institucion y el paciente no debe nada', 'para un prepaga la deuda
     * del paciente es el copago y el resto queda pendiente de la institucion', 'la deuda y el
     * pendiente suman el saldo total').
     */
    public function pendienteInstitucion(Paciente $paciente): int
    {
        return (int) $paciente->cobros()
            ->where('cobros.estado', 'pendiente')
            ->whereNotNull('cobros.financiador_id')
            ->sum('cobros.monto');
    }
}
