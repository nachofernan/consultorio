<?php

namespace App\Actions\Sesiones;

use App\Models\Paciente;
use App\Models\Sesion;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Alta en lote de la agenda liviana (D-017): dado un paciente, un primer turno y una
 * frecuencia, crea N sesiones 'programada' espaciadas en el tiempo. Es la forma "heroica"
 * de agendar una serie recurrente sin una entidad de plantilla viva: se materializan
 * sesiones concretas de una y cada una se edita/cancela por separado despues.
 *
 * No toca la plata. Las sesiones nacen 'programada', que no genera saldo (axioma 6), y
 * sin valor_snapshot: el valor recien se congela cuando el turno pasa a realizada/recuperada
 * (axioma 5). El bisemanal (2x semana) queda afuera a proposito: se resuelve cargando dos
 * series semanales (ej. martes y jueves), no complicando la frecuencia.
 */
class AgendarSesionesEnSerie
{
    /**
     * Frecuencias validas de una serie (D-017). Fuente unica: la usan el select y la
     * validacion del borde en el componente de agenda, y el match de abajo las resuelve.
     * 'bisemanal' (2x semana) no esta: se arma con dos series semanales, no como frecuencia.
     *
     * @var list<string>
     */
    public const FRECUENCIAS = ['semanal', 'quincenal', 'mensual'];

    /**
     * Crea $cantidad sesiones 'programada' para $paciente, arrancando en $inicio y
     * avanzando segun $frecuencia. Devuelve las sesiones creadas en orden cronologico.
     * profesional_id se toma del paciente (su tenant), no del Auth: asi la serie queda
     * siempre en el consultorio dueno del paciente y el Action es testeable sin login.
     *
     * Cubierto por: tests de AgendarSesionesEnSerieTest ('crea la cantidad de sesiones
     * pedida', 'las espacia segun la frecuencia', 'todas nacen programada sin generar
     * saldo', 'les pone la duracion indicada', 'quedan en el profesional del paciente').
     *
     * @param  'semanal'|'quincenal'|'mensual'  $frecuencia
     * @return Collection<int, Sesion>
     */
    public function ejecutar(
        Paciente $paciente,
        CarbonInterface $inicio,
        int $duracionMinutos,
        string $frecuencia,
        int $cantidad,
    ): Collection {
        return $this->ocurrencias($inicio, $frecuencia, $cantidad)
            ->map(fn (CarbonInterface $fecha) => $paciente->sesiones()->create([
                'profesional_id' => $paciente->profesional_id,
                'fecha_hora' => $fecha,
                'duracion_minutos' => $duracionMinutos,
                'estado' => 'programada',
                'valor_snapshot' => null,
            ]));
    }

    /**
     * Las fechas/horas de las $cantidad ocurrencias de la serie, sin persistir nada.
     * Semanal avanza de a 7 dias, quincenal de a 14, mensual de a un mes calendario
     * (addMonths respeta fin de mes). Un match sin default: una frecuencia fuera de las
     * validas (validadas en el borde) revienta con UnhandledMatchError en vez de generar
     * la serie mal. El componente de agenda la usa para previsualizar el solapamiento
     * con la misma logica de fechas que despues las crea, sin duplicarla.
     *
     * @param  'semanal'|'quincenal'|'mensual'  $frecuencia
     * @return Collection<int, CarbonInterface>
     */
    public function ocurrencias(CarbonInterface $inicio, string $frecuencia, int $cantidad): Collection
    {
        return Collection::times($cantidad, fn (int $n) => match ($frecuencia) {
            'semanal' => $inicio->copy()->addWeeks($n - 1),
            'quincenal' => $inicio->copy()->addWeeks(($n - 1) * 2),
            'mensual' => $inicio->copy()->addMonths($n - 1),
        });
    }
}
