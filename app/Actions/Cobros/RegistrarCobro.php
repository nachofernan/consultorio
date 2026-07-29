<?php

namespace App\Actions\Cobros;

use App\Models\Cobro;
use App\Models\RegistroAuditoria;
use App\Services\CuentaCorriente;

/**
 * Mueve el estado de un {@see Cobro} —el bloque de imputacion de la deuda de una sesion
 * (D-029)—: es la via UNICA por la que entra (o se da de baja) la plata de un cobro, igual
 * que {@see \App\Actions\Sesiones\ActualizarSesionAction} lo es para la sesion. Reemplaza al
 * viejo Pago (Etapa 3 de D-029): cobrar dejo de ser "crear un pago de monto libre" y paso a
 * ser "dar vuelta un bloque que ya sabe cuanto y de quien".
 *
 * Toca la plata de lleno: el saldo del paciente es la suma de sus cobros 'pendiente'
 * ({@see CuentaCorriente::saldo()}), asi que pasar un cobro a 'cobrado' o 'condonado' lo baja,
 * y revertirlo lo vuelve a subir (axioma 2). El bloque es atomico: se cobra entero, no de a
 * pedazos —si hiciera falta partirlo, eso es otra operacion, no cobrar—.
 *
 * A diferencia del pago y de la sesion, aca SE AUDITA todo cambio de estado (decision del
 * usuario, Etapa 3): cobrar, condonar y revertir dejan rastro del campo 'estado' en
 * {@see RegistroAuditoria}. El estado del cobro es el libro de caja, y cada movimiento del
 * libro queda asentado.
 */
class RegistrarCobro
{
    /**
     * Cobra un bloque: 'pendiente' → 'cobrado'. Registra con que medio y en que fecha entro
     * la plata, y baja el saldo del paciente por el monto del cobro (axioma 2). Audita el
     * cambio de 'estado'.
     *
     * Cubierto por: RegistrarCobroTest ('cobrar un bloque baja el saldo y queda auditado').
     */
    public function cobrar(Cobro $cobro, string $medioPago, string $fecha): Cobro
    {
        $anterior = $cobro->estado;

        $cobro->update([
            'estado' => 'cobrado',
            'medio_pago' => $medioPago,
            'fecha_cobro' => $fecha,
        ]);

        RegistroAuditoria::registrar($cobro, 'estado', $anterior, 'cobrado');

        return $cobro;
    }

    /**
     * Condona un bloque: 'pendiente' → 'condonado'. Baja de la deuda sin plata que entre
     * (el profesional decide no cobrarlo): sale del saldo igual que un cobro, pero sin
     * medio ni fecha. Audita el cambio de 'estado'.
     *
     * Cubierto por: RegistrarCobroTest ('condonar un bloque baja el saldo y queda auditado').
     */
    public function condonar(Cobro $cobro): Cobro
    {
        $anterior = $cobro->estado;

        $cobro->update([
            'estado' => 'condonado',
            'medio_pago' => null,
            'fecha_cobro' => null,
        ]);

        RegistroAuditoria::registrar($cobro, 'estado', $anterior, 'condonado');

        return $cobro;
    }

    /**
     * Revierte un bloque ya asentado: 'cobrado'/'condonado' → 'pendiente'. Es la correccion
     * del error humano (se marco cobrado lo que no entro, o se condono de mas): limpia el
     * medio y la fecha, y el saldo del paciente vuelve a subir por lo que ese bloque tapaba
     * (axioma 2). Audita el cambio de 'estado'.
     *
     * Cubierto por: RegistrarCobroTest ('revertir un cobro devuelve el bloque a pendiente y
     * sube el saldo').
     */
    public function revertir(Cobro $cobro): Cobro
    {
        $anterior = $cobro->estado;

        $cobro->update([
            'estado' => 'pendiente',
            'medio_pago' => null,
            'fecha_cobro' => null,
        ]);

        RegistroAuditoria::registrar($cobro, 'estado', $anterior, 'pendiente');

        return $cobro;
    }
}
