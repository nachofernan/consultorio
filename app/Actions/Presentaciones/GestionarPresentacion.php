<?php

namespace App\Actions\Presentaciones;

use App\Actions\Cobros\RegistrarCobro;
use App\Models\Presentacion;

/**
 * Gestiona una presentacion como ENTIDAD (borrarla) y es el embudo del unico momento en que un
 * lote toca plata: saldar sus cobros cuando la obra social pago (D-033). El estado-etiqueta
 * (creada -> presentada -> cobrada / rechazada) se mueve desde el modal de edicion via
 * {@see EditarPresentacion}; aca vive lo que NO es puro re-etiquetado.
 *
 * La separacion es deliberada (axioma 2): marcar el lote 'cobrada' es una etiqueta y no mueve
 * plata; recien {@see saldar()} —opcional, nunca automatico— da vuelta los cobros pendientes del
 * lote y baja el saldo. Asi el estado del lote y el estado de la caja no quedan atados a la fuerza.
 */
class GestionarPresentacion
{
    /**
     * Borra la presentacion: primero suelta la etiqueta de sus cobros (presentacion_id -> null) y
     * despues borra la fila. Los cobros quedan intactos —siguen existiendo, con su monto y su
     * estado—: se les cae el lote, no la plata (axioma 2, la presentacion es una etiqueta). No
     * audita: la presentacion no es un campo de seguimiento, es un contenedor de etiquetas.
     *
     * Cubierto por: GestionarPresentacionTest ('borrar un lote suelta sus cobros y no mueve el saldo').
     */
    public function eliminar(Presentacion $presentacion): void
    {
        $presentacion->cobros()->update(['presentacion_id' => null]);

        $presentacion->delete();
    }

    /**
     * Salda los cobros PENDIENTES del lote: los pasa a 'cobrado' con el $medio y la $fecha dados,
     * uno por uno, por el embudo real {@see RegistrarCobro::cobrar()} (que baja el saldo y audita
     * cada cambio de estado, axioma 2). Es la cascada opcional del checkbox "marcar cobrada": el
     * usuario decide dispararla, nunca es automatica al mover la etiqueta.
     *
     * Solo toca los 'pendiente': los ya 'cobrado' se dejan como estan (no se re-pisan medio/fecha)
     * y los 'condonado' no vuelven a la caja. Devuelve cuantos se saldaron, para el aviso.
     *
     * Cubierto por: GestionarPresentacionTest ('saldar el lote cobra solo los pendientes y baja el
     * saldo', 'saldar un lote sin pendientes no mueve nada').
     */
    public function saldar(Presentacion $presentacion, string $medio, string $fecha, RegistrarCobro $registrar): int
    {
        $pendientes = $presentacion->cobros()->where('estado', 'pendiente')->get();

        foreach ($pendientes as $cobro) {
            $registrar->cobrar($cobro, $medio, $fecha);
        }

        return $pendientes->count();
    }
}
