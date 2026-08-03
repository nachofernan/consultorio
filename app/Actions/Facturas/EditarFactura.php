<?php

namespace App\Actions\Facturas;

use App\Actions\Presentaciones\EditarPresentacion;
use App\Models\Cobro;
use App\Models\Factura;
use App\Models\Sesion;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use InvalidArgumentException;

/**
 * Edita una factura de PACIENTE ya emitida (D-028): sus campos fiscales y —re-sincronizando las
 * etiquetas de cobros.factura_id— qué sesiones agrupa. Es el gemelo de edición de
 * {@see EmitirFactura}, y el equivalente para el eje fiscal de {@see EditarPresentacion}.
 *
 * NO toca la plata: la factura es un satélite de seguimiento. Re-etiquetar qué bloques cubre no
 * cambia el monto de ningún cobro ni su estado ni el saldo (la invariante queda intacta). Su
 * `monto` sigue libre (D-028 revisado): la UI lo precarga con la Σ de los bloques que agrupa, pero
 * guarda lo que el usuario escribe, que puede diverger. Vive en app/Actions (axioma 3): dominio
 * testeable sin HTTP ni Livewire.
 *
 * También edita facturas INSTITUCIONALES (las que cuelgan de una {@see Factura::presentacion()}
 * por link directo, D-028+FacturarPresentacion): esas no etiquetan cobros propios, así que se
 * llaman con una colección de $sesiones vacía —el re-etiquetado de arriba no toca nada, ni el
 * `$ajena` de abajo, y solo se actualizan los campos fiscales—. Ver
 * {@see \App\Livewire\Pacientes\Show::guardarEditarFacturaPresentacion()}.
 */
class EditarFactura
{
    /**
     * Re-sincroniza la $factura: suelta las etiquetas de los bloques que agrupaba y re-etiqueta los
     * BLOQUES DEL PACIENTE (financiador_id null, no condonados) de las $sesiones elegidas ahora, y
     * de paso actualiza sus campos fiscales. El $monto es libre: se guarda tal cual (la UI lo
     * precargó con la Σ de los bloques, pero puede diverger, D-028 revisado). Devuelve la factura.
     *
     * El re-etiquetado solo toma bloques SUELTOS (factura_id null tras soltar los propios): no le
     * roba un comprobante a otra factura. Guarda contra atribuir mal el comprobante: toda sesión
     * debe pertenecer al paciente de la factura (misma guarda que {@see EmitirFactura}).
     *
     * El $estado es OPCIONAL y solo aplica a facturas particulares (D-028): null = no lo toca (asi
     * llama el camino institucional, {@see \App\Livewire\Pacientes\Show::guardarEditarFacturaPresentacion()},
     * que nunca decide el estado de esa factura —lo sincroniza {@see \App\Actions\Presentaciones\EditarPresentacion}—);
     * un valor de {@see Factura::ESTADOS} lo actualiza. Mover el estado es solo etiqueta (axioma 2):
     * cobrar de verdad los bloques pendientes es {@see GestionarFactura::saldar()}, aparte y opcional.
     *
     * Cubierto por: EditarFacturaTest ('edita los campos de la factura', 're-sincroniza las
     * sesiones: saca una y agrega otra', 'guarda el monto libre aunque no coincida', 'no le roba un
     * bloque a otro comprobante', 'no mueve el saldo ni la invariante al editar', 'edita el estado
     * cuando se le pasa uno', 'no toca el estado cuando no se le pasa uno').
     *
     * @param  Collection<int, Sesion>  $sesiones
     */
    public function ejecutar(
        Factura $factura,
        CarbonInterface $fecha,
        ?string $numero,
        Collection $sesiones,
        int $monto,
        ?string $tipo = null,
        ?string $observaciones = null,
        ?string $estado = null,
    ): Factura {
        $ajena = $sesiones->first(fn (Sesion $s) => $s->paciente_id !== $factura->paciente_id);

        if ($ajena !== null) {
            throw new InvalidArgumentException(
                "La sesion {$ajena->id} no pertenece al paciente {$factura->paciente_id}: no se puede incluir en su factura."
            );
        }

        // Suelta las etiquetas actuales y re-etiqueta los bloques del paciente de las sesiones
        // elegidas. El whereNull('factura_id') tras soltar evita robarle un bloque a otra factura.
        $factura->cobros()->update(['factura_id' => null]);

        Cobro::query()
            ->whereIn('sesion_id', $sesiones->pluck('id'))
            ->whereNull('financiador_id')
            ->where('estado', '!=', 'condonado')
            ->whereNull('factura_id')
            ->update(['factura_id' => $factura->id]);

        $factura->update([
            'fecha_emision' => $fecha,
            'numero' => $numero,
            'monto' => $monto,
            'tipo' => $tipo,
            'observaciones' => $observaciones,
            ...($estado !== null ? ['estado' => $estado] : []),
        ]);

        return $factura;
    }

    /**
     * Borra la $factura: suelta las etiquetas de sus bloques (que vuelven a estar facturables) y
     * elimina la fila. No mueve plata: la factura es satélite, sus cobros siguen intactos —solo
     * pierden el comprobante—.
     *
     * Cubierto por: EditarFacturaTest ('eliminar suelta las etiquetas y borra la factura', 'no
     * mueve el saldo ni la invariante al borrar').
     */
    public function borrar(Factura $factura): void
    {
        $factura->cobros()->update(['factura_id' => null]);
        $factura->delete();
    }
}
