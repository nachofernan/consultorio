<?php

namespace App\Actions\Facturas;

use App\Models\Factura;
use App\Models\Paciente;
use App\Models\Sesion;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use InvalidArgumentException;

/**
 * Emite una factura a un PACIENTE (particular / copago / IPROSS) desde la ficha, agrupando
 * las sesiones indicadas (D-028). Es el gemelo de {@see \App\Actions\Presentaciones\ArmarPresentacion}
 * para el eje fiscal: crea el comprobante y le linkea sesiones. La factura de obra social
 * (receptor = financiador) la crea {@see \App\Actions\Presentaciones\GestionarPresentacion::facturar()},
 * que ademas le cuelga el circuito temporal; aca no hay circuito: el particular no presenta.
 *
 * NO toca la plata: la factura es un satelite de seguimiento, deriva su monto de la parte del
 * paciente ya congelada ({@see Factura::monto()}), y linkear una sesion no cambia su
 * valor_snapshot ni el saldo (la invariante queda intacta). Vive en app/Actions (axioma 3):
 * dominio testeable sin HTTP ni Livewire.
 */
class EmitirFactura
{
    /**
     * Crea la factura del $paciente y le incluye $sesiones. numero es nullable (se puede
     * registrar la intencion de facturar antes de tener el nro de AFIP, D-028). Devuelve la
     * factura ya con sus sesiones linkeadas.
     *
     * Guarda contra atribuir mal el comprobante: toda sesion debe pertenecer al $paciente
     * (una sesion ajena facturaria la plata de otro; misma guarda que ArmarPresentacion).
     * No filtra por estado ni por parte del paciente: si el caller incluye una sesion sin
     * saldo, {@see Factura::monto()} la ignora sola.
     *
     * Cubierto por: EmitirFacturaTest ('emite la factura al paciente con sus sesiones
     * linkeadas', 'rechaza una sesion de otro paciente', 'no mueve el saldo ni la invariante').
     *
     * @param  Collection<int, Sesion>  $sesiones
     */
    public function ejecutar(
        Paciente $paciente,
        CarbonInterface $fecha,
        ?string $numero,
        Collection $sesiones,
        ?string $tipo = null,
        ?string $observaciones = null,
    ): Factura {
        $ajena = $sesiones->first(fn (Sesion $s) => $s->paciente_id !== $paciente->id);

        if ($ajena !== null) {
            throw new InvalidArgumentException(
                "La sesion {$ajena->id} no pertenece al paciente {$paciente->id}: no se puede incluir en su factura."
            );
        }

        $factura = Factura::create([
            'profesional_id' => $paciente->profesional_id,
            'paciente_id' => $paciente->id,
            'numero' => $numero,
            'fecha_emision' => $fecha,
            'tipo' => $tipo,
            'observaciones' => $observaciones,
        ]);

        Sesion::whereIn('id', $sesiones->pluck('id'))
            ->update(['factura_id' => $factura->id]);

        return $factura;
    }
}
