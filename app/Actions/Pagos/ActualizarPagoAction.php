<?php

namespace App\Actions\Pagos;

use App\Actions\Sesiones\ActualizarSesionAction;
use App\Models\Pago;
use App\Models\RegistroAuditoria;
use App\Services\CuentaCorriente;

/**
 * Operaciones de dominio sobre un Pago YA existente (D-022): corregir un pago mal
 * cargado y borrar uno cargado de mas. Es la via unica por la que deberia mutarse un
 * pago, igual que {@see ActualizarSesionAction} lo es para la
 * sesion: concentra "aplicar el cambio + mover la plata + dejar el rastro" para que
 * ningun componente Livewire decida cuanto debe alguien (axioma 3).
 *
 * Toca la plata de lleno: el monto de un pago es el "haber" de la cuenta corriente, asi
 * que corregirlo o borrarlo mueve el saldo del paciente ({@see CuentaCorriente::saldo()}).
 * Existe porque un cero de mas es un error humano, no una regla de negocio: el sistema no
 * lo impide, lo deja abierto y auditado (axioma 1).
 */
class ActualizarPagoAction
{
    /**
     * Corrige a mano un pago (D-022). Audita SOLO el campo 'monto': es el unico que
     * es una decision de cobranza (mueve el saldo total, axioma 1). Fecha, medio,
     * origen y observaciones son datos del recibo —si se pisan, se pisan— y no dejan
     * rastro, misma logica que los campos de contacto del paciente (D-013). El origen
     * (paciente/institucion) no mueve el saldo total, solo el corte deuda/pendiente:
     * es una guia del corte, no una decision auditable.
     *
     * {@see RegistroAuditoria::registrar()} ignora el no-cambio, asi que corregir un
     * pago sin tocar el monto (arreglar solo la fecha o el origen, p. ej.) no deja rastro.
     *
     * Cubierto por: tests de ActualizarPagoActionTest ('corregir el monto mueve el saldo
     * y queda auditado', 'corregir sin tocar el monto no audita', 'corregir el origen
     * mueve el corte sin auditar').
     */
    public function corregir(
        Pago $pago,
        int $monto,
        string $fecha,
        string $medioPago,
        string $origen,
        ?string $observaciones = null,
    ): Pago {
        $montoAnterior = (int) $pago->monto;

        $pago->update([
            'monto' => $monto,
            'fecha' => $fecha,
            'medio_pago' => $medioPago,
            'origen' => $origen,
            'observaciones' => $observaciones,
        ]);

        RegistroAuditoria::registrar($pago, 'monto', (string) $montoAnterior, (string) $monto);

        return $pago;
    }

    /**
     * Borra un pago (D-022): el caso "lo cargue dos veces". Baja fisica sin rastro de
     * auditoria —la fila se va entera, no es el cambio de un campo de seguimiento—,
     * mismo criterio que {@see ActualizarSesionAction::borrar()}.
     * Al desaparecer el monto, el saldo del paciente vuelve a subir por lo que ese pago
     * cubria (axioma 2: el saldo se deriva de los pagos que quedan).
     *
     * Cubierto por: tests de ActualizarPagoActionTest ('borrar un pago lo elimina y el
     * paciente vuelve a deber').
     */
    public function borrar(Pago $pago): void
    {
        $pago->delete();
    }
}
