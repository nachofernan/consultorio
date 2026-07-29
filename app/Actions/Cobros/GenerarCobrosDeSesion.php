<?php

namespace App\Actions\Cobros;

use App\Models\Cobro;
use App\Models\Sesion;
use Illuminate\Support\Collection;

/**
 * Arma los cobros POR DEFECTO de una sesion recien realizada (D-029, Etapa 1). Es el
 * "hueco seguro" que el sistema propone: materializa el split que la sesion YA congelo al
 * realizarse ({@see Sesion::partePaciente()} / {@see Sesion::parteInstitucion()}, D-023),
 * partiendo la deuda de la sesion en uno o dos bloques de imputacion.
 *
 * Regla del default:
 * - Un cobro por cada parte con monto > 0, estado 'pendiente'.
 * - La parte del paciente va con financiador_id null (la paga el propio paciente).
 * - La parte de la institucion va con el financiador PAGADOR del paciente: es de donde salio
 *   ese monto ({@see Paciente::montoACargoDelPaciente()} sigue al pagador, no a la cobertura,
 *   D-023). Es un default referencial y editable (el pagador es solo "quien suele pagar",
 *   D-016), sin enforcement: en el modelo libre de D-029 el cobro se reapunta a mano.
 * - Resultado: particular puro -> un solo cobro (todo el valor, al paciente); prepaga con
 *   copago -> dos cobros (copago al paciente + resto a la institucion); obra social pura
 *   -> un solo cobro (todo el valor, a la institucion). En todos los casos la suma de los
 *   cobros iguala EXACTO la deuda de la sesion.
 *
 * No se crea un cobro de $0: si una de las partes es cero (el caso particular no tiene parte
 * institucion; la obra social pura no tiene parte paciente) ese bloque no existe. Es la
 * lectura fiel de "la suma de cobros = la deuda": un bloque de cero no aporta a la deuda y
 * seria ruido.
 *
 * NUCLEO FINANCIERO / axioma 3: vive en app/Actions, es logica pura testeable sin HTTP ni
 * Livewire. Lo llaman los dos puntos donde una sesion pasa a 'realizada' y congela su valor:
 * el alta directa ({@see \App\Actions\Sesiones\AgendarSesionesEnSerie::ejecutar()}) y la
 * transicion de una sesion ya creada
 * ({@see \App\Actions\Sesiones\ActualizarSesionAction::cambiarEstado()}). No decide SI
 * corresponde armar cobros (eso es la transicion a realizada, via ESTADOS_CON_SALDO); solo
 * arma el split. Si la sesion no tiene valor congelado (paciente sin arancel), no crea nada.
 *
 * ETAPA 2 (D-029): los cobros que crea YA son la fuente del saldo. {@see \App\Services\CuentaCorriente}
 * suma los cobros 'pendiente' del paciente; este Action arma el hueco por defecto que ese
 * calculo lee. La tabla `pagos` quedo jubilada como fuente del saldo.
 *
 * Cubierto por: tests de GenerarCobrosDeSesionTest ('un particular puro arma un solo cobro
 * al paciente por el valor total', 'una prepaga con copago arma dos cobros con los montos
 * del split', 'una obra social pura arma un solo cobro a la institucion', 'la suma de los
 * cobros iguala la deuda de la sesion', 'una sesion sin valor congelado no arma cobros').
 */
class GenerarCobrosDeSesion
{
    /**
     * Crea y persiste los cobros por defecto de $sesion. Devuelve los cobros creados
     * (vacio si la sesion no tiene valor congelado).
     *
     * profesional_id se toma de la sesion (su tenant), no del Auth: asi el Action es
     * testeable sin login y los cobros quedan siempre en el consultorio dueno de la sesion.
     *
     * @return Collection<int, Cobro>
     */
    public function ejecutar(Sesion $sesion): Collection
    {
        $cobros = new Collection;

        $partePaciente = $sesion->partePaciente();

        // Sesion realizada sin valor congelado (paciente sin arancel, sin override): no hay
        // deuda que imputar todavia. valorPrevisto() devuelve null y la UI ya avisa "falta
        // arancel"; aca simplemente no armamos cobros.
        if ($partePaciente === null) {
            return $cobros;
        }

        // Un bloque por cada parte del split, en orden paciente -> institucion. Solo se crea
        // el que tiene monto > 0: la suma iguala la deuda sin bloques de cero. El financiador
        // de la parte institucional es el PAGADOR del paciente (D-023): de ahi salio ese monto,
        // via montoACargoDelPaciente, que sigue al pagador y no a la cobertura. Default
        // referencial y editable, sin enforcement.
        $partes = [
            ['financiador_id' => null, 'monto' => $partePaciente],
            ['financiador_id' => $sesion->paciente->pagador_financiador_id, 'monto' => $sesion->parteInstitucion()],
        ];

        foreach ($partes as $parte) {
            if ($parte['monto'] <= 0) {
                continue;
            }

            $cobros->push($sesion->cobros()->create([
                'profesional_id' => $sesion->profesional_id,
                'financiador_id' => $parte['financiador_id'],
                'monto' => $parte['monto'],
                'estado' => 'pendiente',
            ]));
        }

        return $cobros;
    }
}
