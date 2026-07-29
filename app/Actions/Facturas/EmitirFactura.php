<?php

namespace App\Actions\Facturas;

use App\Models\Cobro;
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
 * NO toca la plata: la factura es un satelite de seguimiento, deriva su monto de la Σ de los
 * bloques que etiqueta ({@see Factura::monto()}), y adjuntar el comprobante a un bloque no
 * cambia su monto ni su estado ni el saldo (la invariante queda intacta). Vive en app/Actions
 * (axioma 3): dominio testeable sin HTTP ni Livewire.
 */
class EmitirFactura
{
    /**
     * Crea la factura del $paciente y le etiqueta los BLOQUES DEL PACIENTE (financiador_id null)
     * de las $sesiones indicadas (D-029, Etapa 4). numero es nullable (se puede registrar la
     * intencion de facturar antes de tener el nro de AFIP, D-028). Devuelve la factura ya con sus
     * cobros linkeados.
     *
     * Etiqueta solo la parte del paciente porque una factura a particular es del paciente: los
     * bloques institucionales de esas mismas sesiones van en la factura de la obra social
     * ({@see \App\Actions\Presentaciones\GestionarPresentacion::facturar()}), no aca. Y salta los
     * bloques 'condonado': no se emite un comprobante fiscal de algo que se decidio no cobrar.
     *
     * Guarda contra atribuir mal el comprobante: toda sesion debe pertenecer al $paciente (una
     * sesion ajena facturaria la plata de otro; misma guarda que ArmarPresentacion).
     *
     * Cubierto por: EmitirFacturaTest ('emite la factura al paciente con sus bloques del paciente
     * linkeados', 'no etiqueta el bloque institucional de una sesion con copago', 'rechaza una
     * sesion de otro paciente', 'no mueve el saldo ni la invariante').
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

        Cobro::query()
            ->whereIn('sesion_id', $sesiones->pluck('id'))
            ->whereNull('financiador_id')
            ->where('estado', '!=', 'condonado')
            ->update(['factura_id' => $factura->id]);

        return $factura;
    }
}
