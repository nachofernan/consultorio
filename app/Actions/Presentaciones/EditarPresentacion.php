<?php

namespace App\Actions\Presentaciones;

use App\Models\Cobro;
use App\Models\Presentacion;
use App\Models\Sesion;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use InvalidArgumentException;

/**
 * Edita una presentacion ya armada: cambia el conjunto de sesiones que agrupa, su periodo y su
 * estado, sin crear una nueva. El financiador es el ancla y no cambia (define que cobros entran).
 *
 * NO toca la plata: re-etiquetar cobros no cambia su monto ni su estado ni el saldo del paciente
 * (la invariante saldo == deudaPaciente + pendienteInstitucion queda intacta). Vive en app/Actions
 * (axioma 3): el componente Livewire no decide que cobros van en la presentacion.
 */
class EditarPresentacion
{
    /**
     * Re-sincroniza los cobros del $financiador de la presentacion: suelta los que tenia
     * (presentacion_id -> null) y re-etiqueta los cobros institucionales (no condonados) de las
     * $sesiones ahora elegidas. Ademas actualiza $periodo (opcional, normalizado al primer dia del
     * mes) y $estado. Devuelve la presentacion mutada.
     *
     * Guarda contra atribuir plata mal: toda sesion debe pertenecer al mismo paciente que la
     * presentacion (una sesion ajena desviaria su parte institucional a la cuenta equivocada).
     *
     * @param  Collection<int, Sesion>  $sesiones
     */
    public function ejecutar(
        Presentacion $presentacion,
        ?CarbonInterface $periodo,
        string $estado,
        Collection $sesiones,
    ): Presentacion {
        $ajena = $sesiones->first(fn (Sesion $s) => $s->paciente_id !== $presentacion->paciente_id);

        if ($ajena !== null) {
            throw new InvalidArgumentException(
                "La sesion {$ajena->id} no pertenece al paciente {$presentacion->paciente_id}: no se puede incluir en su presentacion."
            );
        }

        // Suelta todo lo que la presentacion tenia etiquetado y vuelve a etiquetar lo elegido:
        // el resultado es exactamente el conjunto nuevo, sin importar que se agrego o saco.
        Cobro::query()
            ->where('presentacion_id', $presentacion->id)
            ->update(['presentacion_id' => null]);

        Cobro::query()
            ->whereIn('sesion_id', $sesiones->pluck('id'))
            ->where('financiador_id', $presentacion->financiador_id)
            ->where('estado', '!=', 'condonado')
            ->update(['presentacion_id' => $presentacion->id]);

        $presentacion->update([
            'periodo' => $periodo?->copy()->startOfMonth(),
            'estado' => $estado,
        ]);

        return $presentacion;
    }
}
