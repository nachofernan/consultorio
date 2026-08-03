<?php

namespace App\Actions\Facturas;

use App\Actions\Presentaciones\ArmarPresentacion;
use App\Models\Cobro;
use App\Models\Factura;
use App\Models\Paciente;
use App\Models\Presentacion;
use App\Models\Sesion;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use InvalidArgumentException;

/**
 * Emite una factura a un PACIENTE (particular / copago / IPROSS) desde la ficha, agrupando
 * las sesiones indicadas (D-028). Es el gemelo de {@see ArmarPresentacion}
 * para el eje fiscal: crea el comprobante y le linkea sesiones. La factura de obra social
 * (receptor = financiador) todavia no se emite desde el codigo: la asociacion de una
 * {@see Presentacion} con su factura se cablea mas adelante.
 *
 * Nace con `estado` 'creada' (el circuito creada -> presentada -> cobrada se mueve despues,
 * desde el modal de edicion, {@see \App\Actions\Facturas\EditarFactura}).
 *
 * NO toca la plata: la factura es un satelite de seguimiento y adjuntar el comprobante a un
 * bloque no cambia su monto ni su estado ni el saldo (la invariante queda intacta). Su `monto`
 * es un campo libre (D-028 revisado): si no se lo pasan, precarga con la Σ de los bloques que
 * etiqueta —el caso normal, la factura dice lo mismo que sus sesiones—; si se lo pasan, guarda
 * eso, que puede diverger (la OS cubre hasta un tope). Vive en app/Actions (axioma 3): dominio
 * testeable sin HTTP ni Livewire.
 */
class EmitirFactura
{
    /**
     * Crea la factura del $paciente y le etiqueta los BLOQUES DEL PACIENTE (financiador_id null)
     * de las $sesiones indicadas (D-029, Etapa 4). numero es nullable (se puede registrar la
     * intencion de facturar antes de tener el nro de AFIP, D-028). Devuelve la factura ya con sus
     * cobros linkeados.
     *
     * El $monto es opcional: null = precarga con la Σ de los bloques que etiqueta (el caso
     * normal); un valor = lo guarda tal cual, aunque no coincida con esa suma (satelite, D-028
     * revisado). No mueve el saldo en ninguno de los dos casos: la factura no es maquina de plata.
     *
     * Etiqueta solo la parte del paciente porque una factura a particular es del paciente: los
     * bloques institucionales de esas mismas sesiones se facturan aparte (circuito de obra
     * social), no aca. Y salta los bloques 'condonado': no se emite un comprobante fiscal de
     * algo que se decidio no cobrar.
     *
     * Guarda contra atribuir mal el comprobante: toda sesion debe pertenecer al $paciente (una
     * sesion ajena facturaria la plata de otro; misma guarda que ArmarPresentacion).
     *
     * Cubierto por: EmitirFacturaTest ('emite la factura al paciente con sus bloques del paciente
     * linkeados', 'precarga el monto con la suma de los bloques cuando no se pasa uno', 'guarda el
     * monto libre que se le pasa aunque no coincida con los bloques', 'no etiqueta el bloque
     * institucional de una sesion con copago', 'rechaza una sesion de otro paciente', 'no mueve el
     * saldo ni la invariante').
     *
     * @param  Collection<int, Sesion>  $sesiones
     */
    public function ejecutar(
        Paciente $paciente,
        CarbonInterface $fecha,
        ?string $numero,
        Collection $sesiones,
        ?int $monto = null,
        ?string $tipo = null,
        ?string $observaciones = null,
    ): Factura {
        $ajena = $sesiones->first(fn (Sesion $s) => $s->paciente_id !== $paciente->id);

        if ($ajena !== null) {
            throw new InvalidArgumentException(
                "La sesion {$ajena->id} no pertenece al paciente {$paciente->id}: no se puede incluir en su factura."
            );
        }

        // Los bloques del paciente que este comprobante factura: la misma seleccion sirve para
        // precargar el monto (su Σ) y para etiquetarlos despues.
        $bloques = Cobro::query()
            ->whereIn('sesion_id', $sesiones->pluck('id'))
            ->whereNull('financiador_id')
            ->where('estado', '!=', 'condonado');

        $factura = Factura::create([
            'profesional_id' => $paciente->profesional_id,
            'paciente_id' => $paciente->id,
            'numero' => $numero,
            'fecha_emision' => $fecha,
            'monto' => $monto ?? (int) (clone $bloques)->sum('monto'),
            'tipo' => $tipo,
            'observaciones' => $observaciones,
            'estado' => 'creada',
        ]);

        $bloques->update(['factura_id' => $factura->id]);

        return $factura;
    }
}
