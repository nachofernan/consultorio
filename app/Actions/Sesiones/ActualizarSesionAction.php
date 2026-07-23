<?php

namespace App\Actions\Sesiones;

use App\Actions\Pacientes\ActualizarPacienteAction;
use App\Models\RegistroAuditoria;
use App\Models\Sesion;
use App\Services\CuentaCorriente;
use RuntimeException;

/**
 * Operaciones de dominio sobre una sesion YA existente (D-018 Bloque C): cambiar su
 * estado, corregir su valor congelado y borrarla. Es la via unica por la que deberia
 * mutarse una sesion cargada, igual que {@see ActualizarPacienteAction}
 * lo es para el paciente: concentra "aplicar el cambio + mover la plata bien + dejar el
 * rastro" para que ningun componente Livewire decida cuanto debe alguien (axioma 3).
 *
 * Toca la plata de lleno: transicionar o corregir una sesion que genera saldo mueve la
 * cuenta corriente del paciente (axioma 6, {@see CuentaCorriente::saldo()}).
 * Por eso cada operacion que cambia un campo auditable de la sesion (estado, valor_snapshot)
 * deja registro en la auditoria (D-013 extendida por D-018). Mover fecha/hora/duracion NO
 * pasa por aca: es logistica de agenda (edicion plana), no una decision de cobranza.
 */
class ActualizarSesionAction
{
    /**
     * Cambia el estado de $sesion y deja el rastro (D-018). Congelamiento (axioma 5): si
     * el nuevo estado genera saldo ({@see Sesion::ESTADOS_CON_SALDO}) y la sesion todavia
     * no tiene valor congelado, congela via {@see Sesion::congelarValor()} el $valor
     * explicito si viene, o el arancel vigente del paciente si no. Si ya tenia
     * valor_snapshot, se respeta: un cancel->realizar no repisa el numero (para cambiarlo
     * a mano esta {@see corregirValor()}). Un estado que no genera saldo deja el
     * valor_snapshot como esta —queda inerte, {@see Sesion::generaSaldo()} lo excluye por
     * estado— y los pagos de la sesion siguen colgados de su sesion_id: pasan a contar
     * como anticipo/a favor (D-014), no se tocan.
     *
     * Mueve el saldo del paciente cuando la sesion cruza el umbral de ESTADOS_CON_SALDO.
     * Audita solo el campo 'estado': el porque del cambio de saldo queda explicado por la
     * transicion misma (axioma 1). {@see RegistroAuditoria::registrar()} ignora el
     * no-cambio, asi que reafirmar el mismo estado no deja rastro.
     *
     * Cubierto por: tests de ActualizarSesionActionTest ('programada a realizada congela
     * el arancel y sube el saldo del paciente', 'realizada a cancelada libera el saldo',
     * 'una sesion cancelada con un pago deja al paciente a favor', 'un cancel y despues
     * realizar respeta el valor_snapshot ya congelado', 'audita el cambio de estado').
     */
    public function cambiarEstado(Sesion $sesion, string $nuevoEstado, ?int $valor = null): Sesion
    {
        $estadoAnterior = $sesion->estado;

        $sesion->estado = $nuevoEstado;

        if ($sesion->generaSaldo() && $sesion->valor_snapshot === null) {
            $sesion->congelarValor($valor);
        }

        $sesion->save();

        RegistroAuditoria::registrar($sesion, 'estado', $estadoAnterior, $nuevoEstado);

        return $sesion;
    }

    /**
     * Corrige a mano el valor_snapshot de una sesion (D-018). Es una CORRECCION manual
     * auditada, no un recalculo: la distincion del axioma 5. Cambiar el arancel del
     * paciente NO recalcula el pasado; esto es un humano arreglando un numero puntual mal
     * cargado. Mueve el saldo del paciente al nuevo valor y deja registro del par
     * anterior/nuevo (valores como string, igual que el resto de la auditoria).
     *
     * Cubierto por: tests de ActualizarSesionActionTest ('corregir el valor_snapshot
     * mueve el saldo y queda auditado').
     */
    public function corregirValor(Sesion $sesion, int $nuevoValor): Sesion
    {
        $valorAnterior = $sesion->valor_snapshot;

        $sesion->valor_snapshot = $nuevoValor;
        $sesion->save();

        RegistroAuditoria::registrar(
            $sesion,
            'valor_snapshot',
            $valorAnterior === null ? null : (string) $valorAnterior,
            (string) $nuevoValor,
        );

        return $sesion;
    }

    /**
     * Borra una sesion existente. GUARDA (D-018): si tiene pagos asociados, bloquea el
     * borrado en vez de orfanear plata —hay que desasociar o eliminar los pagos primero—.
     * Sin pagos, la elimina. No deja rastro de auditoria: la fila se va entera, no es el
     * cambio de un campo de seguimiento.
     *
     * Cubierto por: tests de ActualizarSesionActionTest ('borrar una sesion con pagos se
     * bloquea', 'borrar una sesion sin pagos la elimina').
     *
     * @throws RuntimeException si la sesion tiene pagos asociados.
     */
    public function borrar(Sesion $sesion): void
    {
        if ($sesion->pagos()->exists()) {
            throw new RuntimeException('No se puede borrar: la sesión tiene pagos asociados. Desasociá o eliminá los pagos primero.');
        }

        $sesion->delete();
    }
}
