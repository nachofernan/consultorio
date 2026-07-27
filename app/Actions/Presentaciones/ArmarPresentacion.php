<?php

namespace App\Actions\Presentaciones;

use App\Models\Financiador;
use App\Models\Paciente;
use App\Models\Presentacion;
use App\Models\Sesion;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use InvalidArgumentException;

/**
 * Arma una presentacion (lote de facturacion de obra social, D-025 / paso 2b): crea el
 * lote para un (financiador, paciente, periodo) y le incluye las sesiones indicadas.
 *
 * El lote nace en 'pendiente_facturacion' —todavia no se facturo nada—; las fechas y las
 * transiciones de estado son 2c. NO toca la plata: el monto del lote se DERIVA de la
 * parte institucional ya congelada de las sesiones ({@see Presentacion::monto()}), y
 * linkear una sesion no cambia su valor_snapshot ni el saldo del paciente (la invariante
 * saldo == deudaPaciente + pendienteInstitucion queda intacta). Vive en app/Actions
 * (axioma 3): logica de dominio, testeable sin HTTP ni Livewire.
 */
class ArmarPresentacion
{
    /**
     * Crea la presentacion y le incluye $sesiones. profesional_id y financiador salen del
     * paciente/argumentos; el periodo se normaliza al primer dia del mes (grano mensual,
     * D-025). Devuelve la presentacion ya con sus sesiones linkeadas.
     *
     * Guarda contra atribuir plata mal: toda sesion debe pertenecer al $paciente. Una
     * sesion de otro paciente en el lote desviaria su parte institucional a la cuenta
     * equivocada, asi que corta con InvalidArgumentException en vez de agrupar mal
     * (validacion de dominio en el borde, no defensa de un caso imposible: el caller arma
     * la lista y podria equivocarse). No filtra por estado ni por parte institucional: si
     * el caller incluye una sesion sin parte institucional, monto() la ignora sola —no
     * suma al total ni al pendiente— y no hace falta rechazarla.
     *
     * Cubierto por: ArmarPresentacionTest ('arma el lote con financiador, paciente y
     * periodo en pendiente_facturacion', 'linkea las sesiones indicadas', 'normaliza el
     * periodo al primer dia del mes', 'queda en el profesional del paciente', 'rechaza una
     * sesion de otro paciente', 'no mueve el saldo ni la invariante del paciente').
     *
     * @param  Collection<int, Sesion>  $sesiones
     */
    public function ejecutar(
        Financiador $financiador,
        Paciente $paciente,
        CarbonInterface $periodo,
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
            'periodo' => $periodo->copy()->startOfMonth(),
            'estado_gestion' => 'pendiente_facturacion',
        ]);

        Sesion::whereIn('id', $sesiones->pluck('id'))
            ->update(['presentacion_id' => $presentacion->id]);

        return $presentacion;
    }
}
