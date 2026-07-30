<?php

namespace App\Actions\Presentaciones;

use App\Models\Presentacion;
use InvalidArgumentException;

/**
 * Mueve la etiqueta de estado de una presentacion (creada -> presentada -> cobrada / rechazada).
 * Es la via UNICA por la que cambia el estado de un lote, para que ningun componente Livewire
 * decida el circuito (axioma 3).
 *
 * Por ahora los estados son ETIQUETAS: cambiar el estado NO mueve plata ni carga fechas ni
 * asocia la factura. La invariante saldo == deudaPaciente + pendienteInstitucion queda intacta.
 * Cuando "cobrada" tenga que saldar los cobros del lote (efecto en cascada), esa logica entra
 * aca —este es el unico embudo—.
 */
class GestionarPresentacion
{
    /**
     * Cambia el estado de la presentacion al $estado indicado (validado contra
     * {@see Presentacion::ESTADOS}). Un estado desconocido corta con InvalidArgumentException
     * (validacion de dominio en el borde). No toca plata.
     */
    public function cambiarEstado(Presentacion $presentacion, string $estado): Presentacion
    {
        if (! in_array($estado, Presentacion::ESTADOS, true)) {
            throw new InvalidArgumentException("Estado de presentacion desconocido: {$estado}.");
        }

        $presentacion->update(['estado' => $estado]);

        return $presentacion;
    }
}
