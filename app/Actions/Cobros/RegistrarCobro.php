<?php

namespace App\Actions\Cobros;

use App\Models\Cobro;
use App\Models\RegistroAuditoria;
use App\Models\Sesion;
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
     * Crea un bloque (cobro) sobre la deuda de una sesion (D-034): el alta MANUAL con la que el
     * usuario va imputando la deuda a tajadas. La sesion no arma bloques sola; cada uno es una
     * decision suya sobre cuanto ({@see $monto}), a quien ({@see $financiadorId}, null = el
     * paciente) y en que estado nace ({@see $estado}: 'pendiente' o 'cobrado').
     *
     * Monto LIBRE a proposito: no se valida contra el valor de la sesion. Pasarse (imputar mas
     * que el valor) esta permitido —el borde solo avisa, no bloquea (decision del usuario)—; el
     * saldo del paciente absorbe el exceso como cualquier otro numero (axioma 2). Igual que el
     * resto del Action toca la plata de lleno: un bloque que nace 'cobrado' baja el saldo en el
     * acto ({@see CuentaCorriente::saldo()}); uno 'pendiente' no lo mueve (todavia se debe).
     *
     * profesional_id se fija del de la sesion, no de auth: el bloque pertenece al mismo tenant
     * que su sesion, sin depender del contexto HTTP. El alta no se audita por ahora (es el
     * nacimiento del registro; lo auditado son los movimientos de estado posteriores).
     *
     * Cubierto por: RegistrarCobroTest ('crear un bloque pendiente no mueve el saldo', 'crear un
     * bloque cobrado baja el saldo y guarda medio y fecha', 'crear un bloque permite pasarse del
     * valor de la sesion').
     */
    public function crear(
        Sesion $sesion,
        int $monto,
        ?int $financiadorId,
        string $estado,
        ?string $medioPago = null,
        ?string $fecha = null,
    ): Cobro {
        return $sesion->cobros()->create([
            'profesional_id' => $sesion->profesional_id,
            'financiador_id' => $financiadorId,
            'monto' => $monto,
            'estado' => $estado,
            'medio_pago' => $estado === 'cobrado' ? $medioPago : null,
            'fecha_cobro' => $estado === 'cobrado' ? $fecha : null,
        ]);
    }

    /**
     * Edita un bloque entero desde la ficha (D-036): monto, financiador, estado y —si queda
     * 'cobrado'— medio y fecha, todo de una. Es la via UNICA de correccion completa de un cobro:
     * el "Editar" del row reemplaza a los botones sueltos de cobrar/condonar/revertir, que pasan
     * a ser el estado que se elige en este mismo formulario.
     *
     * Toca la plata de lleno por dos frentes (axioma 2): el monto cambia cuanto tapa el bloque
     * y el estado cambia si tapa (cobrado/condonado bajan el saldo, pendiente no). El medio y la
     * fecha solo viven mientras el estado sea 'cobrado'; en cualquier otro se limpian, igual que
     * en {@see cobrar()}/{@see condonar()}. Audita el cambio de 'estado' solo si de veras cambio
     * —una correccion de monto sola no es un movimiento del libro de caja—.
     *
     * Cubierto por: RegistrarCobroTest ('editar el monto de un bloque mueve el saldo sin auditar
     * estado', 'editar un bloque de pendiente a cobrado baja el saldo y audita el estado', 'editar
     * un bloque a condonado limpia medio y fecha').
     */
    public function actualizar(
        Cobro $cobro,
        int $monto,
        ?int $financiadorId,
        string $estado,
        ?string $medioPago = null,
        ?string $fecha = null,
    ): Cobro {
        $anterior = $cobro->estado;

        $cobro->update([
            'financiador_id' => $financiadorId,
            'monto' => $monto,
            'estado' => $estado,
            'medio_pago' => $estado === 'cobrado' ? $medioPago : null,
            'fecha_cobro' => $estado === 'cobrado' ? $fecha : null,
        ]);

        if ($anterior !== $estado) {
            RegistroAuditoria::registrar($cobro, 'estado', $anterior, $estado);
        }

        return $cobro;
    }

    /**
     * Elimina un bloque (D-036): su monto vuelve a quedar "sin asignar" en la sesion, que sigue
     * debiendo esa parte (la deuda no se va, solo deja de estar imputada). Si el bloque estaba
     * 'cobrado'/'condonado', el saldo del paciente vuelve a subir por lo que tapaba (axioma 2).
     * Es la salida del "Editar": borrar el bloque en vez de moverle el estado.
     *
     * Cubierto por: RegistrarCobroTest ('eliminar un bloque cobrado sube el saldo: el monto vuelve
     * a sin asignar', 'eliminar un bloque pendiente no mueve el saldo').
     */
    public function eliminar(Cobro $cobro): void
    {
        $cobro->delete();
    }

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
