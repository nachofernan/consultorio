<?php

namespace App\Actions\Pacientes;

use App\Models\Paciente;
use App\Models\RegistroAuditoria;

/**
 * Actualiza un Paciente y deja asentado en la auditoria (D-013) el cambio de sus
 * campos de seguimiento. Es la unica via por la que deberia editarse un paciente
 * existente: concentra la logica de "aplicar el cambio + registrar el rastro" para
 * que ningun componente Livewire ni controller tenga que acordarse de auditar
 * (axioma 3).
 */
class ActualizarPacienteAction
{
    /**
     * Campos cuyo cambio se audita. Solo los de seguimiento del paciente (D-013):
     * su ciclo de vida, su forma de pago, su financiador de cobertura/pagador
     * (asignar o cambiar quien lo cubre o le paga es una decision de seguimiento) y
     * su arancel (cambiar el "valor vigente" es una decision de seguimiento, D-018:
     * define lo que se congelara de aca en mas, aunque no recalcula el pasado) y su
     * copago (la parte fija que paga en prepaga, D-023: misma logica que el arancel,
     * define el split que se congelara de aca en mas). Los de contacto (nombre,
     * telefono, email) quedan afuera a proposito: si se pisan, se pisan.
     *
     * @var list<string>
     */
    private const CAMPOS_AUDITADOS = [
        'estado',
        'forma_pago',
        'cobertura_financiador_id',
        'pagador_financiador_id',
        'arancel',
        'copago',
    ];

    /**
     * Aplica $datos sobre $paciente y registra en la auditoria cada campo de
     * seguimiento que haya cambiado. El valor "antes" se lee del modelo previo al
     * update; RegistroAuditoria::registrar ignora los no-cambios, asi que un update
     * que no toca estos campos no deja rastro.
     *
     * Cubierto por: tests de ActualizarPacienteActionTest ('audita el cambio de
     * estado', 'audita el cambio de forma_pago', 'audita el cambio de arancel', 'no
     * audita un cambio de un campo no auditado', 'no audita cuando el valor no
     * cambia', 'no audita el arancel cuando no cambia', 'el registro queda en el
     * profesional del paciente').
     *
     * @param  array<string, mixed>  $datos
     */
    public function ejecutar(Paciente $paciente, array $datos): Paciente
    {
        $anteriores = [];
        foreach (self::CAMPOS_AUDITADOS as $campo) {
            $anteriores[$campo] = $paciente->{$campo};
        }

        $paciente->update($datos);

        foreach (self::CAMPOS_AUDITADOS as $campo) {
            RegistroAuditoria::registrar(
                $paciente,
                $campo,
                $anteriores[$campo],
                $paciente->{$campo},
            );
        }

        return $paciente;
    }
}
