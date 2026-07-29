<?php

namespace App\Actions\Sesiones;

use App\Actions\Cobros\GenerarCobrosDeSesion;
use App\Actions\Pacientes\ActualizarPacienteAction;
use App\Models\RegistroAuditoria;
use App\Models\Sesion;
use App\Services\CuentaCorriente;
use Carbon\CarbonInterface;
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
     * D-029 (Etapa 1): al cruzar FRESCO a un estado que cobra, ademas de congelar arma los
     * cobros por defecto de la sesion via {@see GenerarCobrosDeSesion::ejecutar()} (la deuda
     * dividida en bloques de imputacion). Atado al mismo umbral que el congelamiento para
     * que un cancel->realizar (que ya tenia valor) no duplique cobros. Los cobros todavia no
     * alimentan el saldo (Etapa 2). Cubierto por: tests de GenerarCobrosDeSesionTest ('la
     * transicion de programada a realizada arma sus cobros', 'un cancel y despues realizar
     * no duplica los cobros').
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

        // Marca el cruce FRESCO a un estado que cobra: la sesion pasa a generar saldo y
        // todavia no tiene valor congelado. Es el mismo umbral que dispara el congelamiento
        // (axioma 5) y el que arma los cobros por defecto (D-029), atados para que un
        // cancel->realizar (que no recongela porque el valor ya estaba) tampoco duplique cobros.
        $reciencongelada = $sesion->generaSaldo() && $sesion->valor_snapshot === null;

        if ($reciencongelada) {
            $sesion->congelarValor($valor);
        }

        $sesion->save();

        RegistroAuditoria::registrar($sesion, 'estado', $estadoAnterior, $nuevoEstado);

        // Una sesion que recien cruza a 'realizada' arma sus cobros por defecto (D-029): la
        // deuda recien congelada se divide en bloques (paciente / institucion). ETAPA 1: los
        // cobros se crean pero todavia no alimentan el saldo (Etapa 2).
        if ($reciencongelada) {
            (new GenerarCobrosDeSesion)->ejecutar($sesion);
        }

        return $sesion;
    }

    /**
     * Edicion completa de una sesion desde un formulario (D-021): aplica de una todos los
     * campos y deja cada uno por su camino correcto, en este orden.
     *
     * 1. **Logistica** (fecha/hora, duracion, observaciones): update plano, sin auditoria.
     *    Mover un turno no es una decision de cobranza (D-017, D-018).
     * 2. **Estado**, solo si cambio: via {@see cambiarEstado()}, que congela el valor si la
     *    sesion cruza a un estado que cobra y deja el rastro. Se le pasa el $valor tipeado
     *    para que congele ESE numero y no el arancel, evitando congelar dos veces.
     * 3. **Valor**, solo si el numero tipeado difiere del que la sesion ya muestra
     *    ({@see Sesion::valorPrevisto()}): via {@see corregirValor()}, auditado. Si coincide
     *    con el previsto derivado, NO se materializa: el turno sigue sin valor propio y un
     *    aumento del arancel lo alcanza (D-019). Despues del paso 2 el valor ya quedo
     *    congelado con el numero tipeado, asi que esta condicion no dispara de nuevo.
     *
     * Existe para que la ficha y la agenda no dupliquen esta orquestacion: son dos
     * formularios distintos sobre el mismo acto, y "que campo va por que camino" es
     * justamente lo que un componente Livewire no debe decidir (axioma 3).
     *
     * Cubierto por: tests de ActualizarSesionActionTest ('editar mueve fecha y duracion sin
     * auditar', 'editar que cambia el estado a realizada congela el valor tipeado', 'editar
     * con el valor previsto no materializa el valor propio', 'editar corrige el valor de una
     * sesion ya realizada', 'editar no audita dos veces cuando cambian estado y valor juntos').
     */
    public function editar(
        Sesion $sesion,
        CarbonInterface $fechaHora,
        int $duracionMinutos,
        string $estado,
        ?int $valor = null,
        ?string $observaciones = null,
    ): Sesion {
        $sesion->update([
            'fecha_hora' => $fechaHora,
            'duracion_minutos' => $duracionMinutos,
            'observaciones' => $observaciones,
        ]);

        if ($sesion->estado !== $estado) {
            $this->cambiarEstado($sesion, $estado, $valor);
        }

        if ($valor !== null && $valor !== $sesion->valorPrevisto()) {
            $this->corregirValor($sesion, $valor);
        }

        return $sesion;
    }

    /**
     * Corrige a mano el valor_snapshot de una sesion (D-018). Es una CORRECCION manual
     * auditada, no un recalculo: la distincion del axioma 5. Cambiar el arancel del
     * paciente NO recalcula el pasado; esto es un humano arreglando un numero puntual mal
     * cargado. Mueve el saldo del paciente al nuevo valor y deja registro del par
     * anterior/nuevo (valores como string, igual que el resto de la auditoria).
     *
     * Reacomoda tambien copago_snapshot al nuevo total (D-023): la parte del paciente vuelve a
     * salir de {@see Paciente::montoACargoDelPaciente()} —en particular sigue al total, en
     * prepaga el copago queda fijo y cambia la parte de la institucion—. No se audita aparte:
     * es derivado del valor corregido (que si se audita), no una decision independiente.
     *
     * Cubierto por: tests de ActualizarSesionActionTest ('corregir el valor_snapshot
     * mueve el saldo y queda auditado').
     */
    public function corregirValor(Sesion $sesion, int $nuevoValor): Sesion
    {
        $valorAnterior = $sesion->valor_snapshot;

        $sesion->valor_snapshot = $nuevoValor;
        $sesion->copago_snapshot = $sesion->paciente->montoACargoDelPaciente($nuevoValor);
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
     * Borra una sesion existente. GUARDA (D-018, Etapa 3 de D-029): si tiene algun cobro ya
     * 'cobrado' —plata que efectivamente entro—, bloquea el borrado en vez de orfanear plata;
     * hay que revertir ese cobro primero. Los cobros 'pendiente'/'condonado' no frenan (no hay
     * plata ingresada que se pierda) y se van con la sesion. No deja rastro de auditoria: la
     * fila se va entera, no es el cambio de un campo de seguimiento.
     *
     * Cubierto por: tests de ActualizarSesionActionTest ('borrar una sesion con un cobro
     * cobrado se bloquea', 'borrar una sesion sin cobros cobrados la elimina').
     *
     * @throws RuntimeException si la sesion tiene un cobro ya cobrado.
     */
    public function borrar(Sesion $sesion): void
    {
        if ($sesion->cobros()->where('estado', 'cobrado')->exists()) {
            throw new RuntimeException('No se puede borrar: la sesión tiene un cobro ya cobrado. Revertí el cobro primero.');
        }

        $sesion->delete();
    }
}
