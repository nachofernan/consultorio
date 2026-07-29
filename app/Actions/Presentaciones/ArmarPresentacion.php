<?php

namespace App\Actions\Presentaciones;

use App\Actions\Facturas\EmitirFactura;
use App\Models\Cobro;
use App\Models\Financiador;
use App\Models\Paciente;
use App\Models\Presentacion;
use App\Models\Sesion;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use InvalidArgumentException;

/**
 * Arma una presentacion (lote de facturacion de obra social, D-025 / D-029 Etapa 5): crea el
 * lote para un (financiador, paciente, periodo) y le ETIQUETA los bloques institucionales de
 * las sesiones indicadas. Es el gemelo de {@see EmitirFactura} para el
 * eje institucional: aquella etiqueta los bloques del paciente bajo una factura, este los
 * bloques de la obra social bajo un lote.
 *
 * El lote nace en 'pendiente_facturacion' —todavia no se facturo nada—; las fechas y las
 * transiciones de estado las maneja {@see GestionarPresentacion}. NO toca la plata: el monto
 * del lote se DERIVA de los cobros que etiqueta ({@see Presentacion::monto()}), y adjuntar el
 * lote a un bloque no cambia su monto ni su estado ni el saldo del paciente (la invariante
 * saldo == deudaPaciente + pendienteInstitucion queda intacta). Vive en app/Actions (axioma 3):
 * logica de dominio, testeable sin HTTP ni Livewire.
 */
class ArmarPresentacion
{
    /**
     * Crea la presentacion y le etiqueta los BLOQUES INSTITUCIONALES (financiador_id no-null,
     * no condonados, D-029) de las $sesiones indicadas. La parte del paciente de esas mismas
     * sesiones no entra al lote (va en su factura a particular). profesional_id y financiador
     * salen del paciente/argumentos; el periodo se normaliza al primer dia del mes (grano
     * mensual, D-025). Devuelve la presentacion ya con sus cobros linkeados.
     *
     * Guarda contra atribuir plata mal: toda sesion debe pertenecer al $paciente. Una sesion
     * de otro paciente desviaria su parte institucional a la cuenta equivocada, asi que corta
     * con InvalidArgumentException en vez de agrupar mal (validacion de dominio en el borde,
     * misma guarda que EmitirFactura). Una sesion sin bloque institucional no aporta cobros y
     * queda ignorada sola —no suma al monto ni al pendiente—, no hace falta rechazarla.
     *
     * Cubierto por: ArmarPresentacionTest ('arma el lote con financiador, paciente y
     * periodo en pendiente_facturacion', 'etiqueta los bloques institucionales de las sesiones
     * indicadas', 'no etiqueta el bloque del paciente de una sesion con copago', 'normaliza el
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

        Cobro::query()
            ->whereIn('sesion_id', $sesiones->pluck('id'))
            ->whereNotNull('financiador_id')
            ->where('estado', '!=', 'condonado')
            ->update(['presentacion_id' => $presentacion->id]);

        return $presentacion;
    }
}
