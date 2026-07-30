<?php

namespace App\Actions\Presentaciones;

use App\Models\Cobro;
use App\Models\Financiador;
use App\Models\Paciente;
use App\Models\Presentacion;
use App\Models\Sesion;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use InvalidArgumentException;

/**
 * Arma una presentacion: crea el lote para un (financiador, paciente) y le ETIQUETA los cobros
 * institucionales de ese financiador en las sesiones indicadas. Nace en 'creada'; las
 * transiciones de estado las maneja {@see GestionarPresentacion}.
 *
 * NO toca la plata: el monto se DERIVA de los cobros que etiqueta ({@see Presentacion::monto()}),
 * y adjuntar la presentacion a un cobro no cambia su monto ni su estado ni el saldo del paciente.
 * Vive en app/Actions (axioma 3): logica de dominio, testeable sin HTTP ni Livewire.
 */
class ArmarPresentacion
{
    /**
     * Crea la presentacion y le etiqueta los cobros institucionales del $financiador
     * (financiador_id = el elegido, no condonados) de las $sesiones indicadas. Los cobros de
     * OTRO financiador o del propio paciente no entran. El $periodo es opcional (un mes o null
     * = "sin periodo"); si viene, se normaliza al primer dia del mes. Devuelve la presentacion
     * ya con sus cobros linkeados.
     *
     * Guarda contra atribuir plata mal: toda sesion debe pertenecer al $paciente (una sesion
     * ajena desviaria su parte institucional a la cuenta equivocada). Una sesion sin cobro de
     * ese financiador queda ignorada sola —no suma al monto—.
     *
     * @param  Collection<int, Sesion>  $sesiones
     */
    public function ejecutar(
        Financiador $financiador,
        Paciente $paciente,
        ?CarbonInterface $periodo,
        Collection $sesiones,
    ): Presentacion {
        $ajena = $sesiones->first(fn (Sesion $s) => $s->paciente_id !== $paciente->id);

        if ($ajena !== null) {
            throw new InvalidArgumentException(
                "La sesion {$ajena->id} no pertenece al paciente {$paciente->id}: no se puede incluir en su presentacion."
            );
        }

        $presentacion = Presentacion::create([
            'profesional_id' => $paciente->profesional_id,
            'financiador_id' => $financiador->id,
            'paciente_id' => $paciente->id,
            'periodo' => $periodo?->copy()->startOfMonth(),
            'estado' => 'creada',
        ]);

        Cobro::query()
            ->whereIn('sesion_id', $sesiones->pluck('id'))
            ->where('financiador_id', $financiador->id)
            ->where('estado', '!=', 'condonado')
            ->update(['presentacion_id' => $presentacion->id]);

        return $presentacion;
    }
}
