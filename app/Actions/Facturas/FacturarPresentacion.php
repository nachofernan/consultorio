<?php

namespace App\Actions\Facturas;

use App\Models\Factura;
use App\Models\Presentacion;
use Carbon\CarbonInterface;
use InvalidArgumentException;

/**
 * Emite la factura de una PRESENTACION (lote de obra social) al financiador. Es el gemelo de
 * {@see EmitirFactura} para la pata institucional: en vez de agrupar sesiones sueltas del
 * paciente, factura el lote entero. La factura cuelga del lote por `presentacion_id` (link
 * directo, opcion A) —NO re-etiqueta los cobros institucionales, que ya los agrupa la
 * presentacion—, asi que {@see Factura::cobros()} queda vacio para las de OS: su cobertura se
 * lee por la presentacion.
 *
 * NO toca la plata: la factura es satelite. Su `monto` es libre (D-028 revisado): si no se lo
 * pasan, precarga con {@see Presentacion::monto()} —los "rangos" del lote—; si se lo pasan, lo
 * guarda aunque diverja (la OS reconoce hasta un tope). No mueve el saldo ni el estado de la
 * presentacion: facturar y presentar/cobrar son ejes separados, un satelite no mueve la etiqueta
 * del otro. Vive en app/Actions (axioma 3): dominio testeable sin HTTP ni Livewire.
 *
 * Su `estado` nace REFLEJANDO el de la presentacion en ese momento (un lote se puede facturar en
 * cualquier punto del circuito, no solo al armarse): si ya esta 'presentada' o 'cobrada', el
 * comprobante nace asi en vez de arrancar atras de la realidad. Es un espejo de lectura, no un
 * segundo circuito: de ahi en mas, quien lo mueve es {@see \App\Actions\Presentaciones\EditarPresentacion},
 * que sincroniza la factura cada vez que el lote cambia de estado (D-028, un solo circuito de
 * verdad para esta plata). 'rechazada' no tiene equivalente en {@see Factura::ESTADOS}: si el
 * lote nace o cae en ese estado, la factura simplemente queda en 'creada'.
 */
class FacturarPresentacion
{
    /**
     * Crea la factura de la $presentacion al financiador del lote. numero es nullable (se puede
     * registrar la intencion antes de tener el nro de AFIP, D-028). El $monto es opcional:
     * null = precarga con el monto del lote; un valor = lo guarda tal cual. Devuelve la factura.
     *
     * Guarda de borde: una presentacion se factura UNA vez (0 o 1 factura). Facturar el mismo
     * lote dos veces duplicaria el comprobante de la misma plata; se rechaza.
     *
     * Cubierto por: FacturarPresentacionTest ('factura la presentacion al financiador y precarga
     * el monto del lote', 'guarda el monto libre que se le pasa aunque no coincida con el lote',
     * 'rechaza facturar dos veces la misma presentacion', 'no re-etiqueta los cobros del lote',
     * 'no mueve el saldo ni la invariante ni el estado del lote', 'la factura nace reflejando el
     * estado actual de la presentacion', 'una presentacion rechazada factura en creada').
     */
    public function ejecutar(
        Presentacion $presentacion,
        CarbonInterface $fecha,
        ?string $numero,
        ?int $monto = null,
        ?string $tipo = null,
        ?string $observaciones = null,
    ): Factura {
        if (Factura::where('presentacion_id', $presentacion->id)->exists()) {
            throw new InvalidArgumentException(
                "La presentacion {$presentacion->id} ya tiene una factura: no se factura dos veces el mismo lote."
            );
        }

        return Factura::create([
            'profesional_id' => $presentacion->profesional_id,
            'paciente_id' => null,
            'financiador_id' => $presentacion->financiador_id,
            'presentacion_id' => $presentacion->id,
            'numero' => $numero,
            'fecha_emision' => $fecha,
            'monto' => $monto ?? $presentacion->monto(),
            'tipo' => $tipo,
            'observaciones' => $observaciones,
            'estado' => in_array($presentacion->estado, Factura::ESTADOS, true) ? $presentacion->estado : 'creada',
        ]);
    }
}
