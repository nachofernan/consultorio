<?php

namespace App\Services;

use App\Models\Financiador;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Proyecta la fecha estimada de cobro de una presentacion segun el esquema de pago
 * del financiador (D-025, paso 2a). Logica pura y determinista: no toca base de
 * datos, no toca el saldo. La fecha es una proyeccion BLANDA (no plata sagrada):
 * si manana cambia el plazo de la obra social, las presentaciones abiertas
 * re-proyectan al plazo actual — por eso se calcula, no se snapshotea (a diferencia
 * del monto, que si es plata y ya viene congelado en la sesion, D-023).
 *
 * Dos consumidores comparten este calculo (D-025): la obra social (ancla en la
 * presentacion) y, mas adelante, IPROSS sobre la deuda del propio paciente (ancla
 * en el periodo). Por eso recibe el Financiador entero y los dos anclas posibles;
 * usa el que corresponde al esquema.
 *
 * Cubierto por: CalculadorVencimientoTest.
 */
class CalculadorVencimiento
{
    /**
     * Fecha estimada en que deberia ingresar el pago de una presentacion.
     *
     * - 'dias_fijos': `fechaPresentacion + plazo_dias`. Sin fecha de presentacion o
     *   sin plazo no hay ancla → null.
     * - 'mes_vencido': fin del mes SIGUIENTE al periodo atendido, sin importar cuando
     *   se presento. Sin periodo no hay ancla → null.
     *
     * Devuelve null si el financiador no tiene esquema definido o si falta el ancla
     * que ese esquema necesita (la proyeccion es opcional, no un error).
     *
     * @param  CarbonInterface|null  $fechaPresentacion  Cuando se presento la documentacion (ancla de 'dias_fijos').
     * @param  CarbonInterface|null  $periodo  Cualquier fecha dentro del mes del periodo atendido (ancla de 'mes_vencido').
     */
    public function estimarCobro(
        Financiador $financiador,
        ?CarbonInterface $fechaPresentacion = null,
        ?CarbonInterface $periodo = null,
    ): ?CarbonImmutable {
        return match ($financiador->esquema_pago) {
            'dias_fijos' => $this->porDiasFijos($fechaPresentacion, $financiador->plazo_dias),
            'mes_vencido' => $this->porMesVencido($periodo),
            default => null,
        };
    }

    /**
     * `fechaPresentacion + plazo_dias`. Null si falta cualquiera de los dos.
     */
    private function porDiasFijos(?CarbonInterface $fechaPresentacion, ?int $plazoDias): ?CarbonImmutable
    {
        if ($fechaPresentacion === null || $plazoDias === null) {
            return null;
        }

        return CarbonImmutable::instance($fechaPresentacion)
            ->startOfDay()
            ->addDays($plazoDias);
    }

    /**
     * Fin del mes siguiente al periodo. Se normaliza a inicio de mes antes de sumar
     * para que un periodo cargado un dia 31 no desborde el mes destino (addMonth
     * sobre el 31 salta de mas); el cruce de año (dic → ene) sale solo.
     */
    private function porMesVencido(?CarbonInterface $periodo): ?CarbonImmutable
    {
        if ($periodo === null) {
            return null;
        }

        return CarbonImmutable::instance($periodo)
            ->startOfMonth()
            ->addMonth()
            ->endOfMonth();
    }
}
