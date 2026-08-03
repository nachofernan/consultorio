<?php

namespace App\Actions\Facturas;

use App\Actions\Cobros\RegistrarCobro;
use App\Models\Factura;

/**
 * El único momento en que una factura PARTICULAR toca plata: saldar sus cobros cuando el
 * profesional confirma que entró el dinero (gemelo de {@see \App\Actions\Presentaciones\GestionarPresentacion}).
 * El estado-etiqueta (creada -> presentada -> cobrada) se mueve desde el modal de edición via
 * {@see EditarFactura}; acá vive lo que NO es puro re-etiquetado.
 *
 * La separación es deliberada (axioma 2): marcar la factura 'cobrada' es una etiqueta y no mueve
 * plata; recién {@see saldar()} —opcional, nunca automático— da vuelta los cobros pendientes que
 * agrupa y baja el saldo. No aplica a facturas institucionales: esas no etiquetan cobros propios
 * (cuelgan del lote entero via presentacion_id) y su plata la salda
 * {@see \App\Actions\Presentaciones\GestionarPresentacion::saldar()}.
 */
class GestionarFactura
{
    /**
     * Salda los cobros PENDIENTES que agrupa la $factura: los pasa a 'cobrado' con el $medio y la
     * $fecha dados, uno por uno, por el embudo real {@see RegistrarCobro::cobrar()} (que baja el
     * saldo y audita cada cambio de estado, axioma 2). Es la cascada opcional del checkbox "marcar
     * cobrada" del modal de edición: el usuario decide dispararla, nunca es automática al mover la
     * etiqueta.
     *
     * Solo toca los 'pendiente': los ya 'cobrado' se dejan como están (no se re-pisan medio/fecha)
     * y los 'condonado' no vuelven a la caja. Devuelve cuántos se saldaron, para el aviso.
     *
     * Cubierto por: GestionarFacturaTest ('saldar la factura cobra solo los pendientes y baja el
     * saldo', 'saldar una factura sin pendientes no mueve nada').
     */
    public function saldar(Factura $factura, string $medio, string $fecha, RegistrarCobro $registrar): int
    {
        $pendientes = $factura->cobros()->where('estado', 'pendiente')->get();

        foreach ($pendientes as $cobro) {
            $registrar->cobrar($cobro, $medio, $fecha);
        }

        return $pendientes->count();
    }
}
