<?php

namespace App\Actions\Sesiones;

use App\Actions\Cobros\GenerarCobrosDeSesion;
use App\Models\Paciente;
use App\Models\Sesion;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Camino UNICO de creacion de sesiones (D-018): dado un paciente, un primer turno y una
 * frecuencia, crea N sesiones espaciadas en el tiempo. Nacido como el alta en lote de la
 * agenda liviana (D-017, serie 'programada'), se generalizo para ser tambien el alta de la
 * ficha (una 'realizada' con su valor congelado): la ficha es la serie de
 * largo 1. Se materializan sesiones concretas de una y cada una se edita/cancela por
 * separado despues.
 *
 * Toca la plata segun el estado (axioma 6): un estado que genera saldo
 * ({@see Sesion::ESTADOS_CON_SALDO}) congela el valor via {@see Sesion::congelarValor()}
 * (el $valor explicito si viene, o el arancel del paciente si no); 'programada' y el resto
 * quedan con valor_snapshot null, como en D-017. El bisemanal (2x semana) queda afuera a
 * proposito: se resuelve cargando dos series semanales (ej. martes y jueves), no
 * complicando la frecuencia.
 *
 * El nombre "AgendarSesionesEnSerie" quedo corto (ahora crea single + estados con plata),
 * pero renombrarlo arrastraria agenda, ficha, imports y tests sin ganancia real: se dejo.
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
     * Crea $cantidad sesiones para $paciente en $estado, arrancando en $inicio y avanzando
     * segun $frecuencia. Devuelve las sesiones creadas en orden cronologico. profesional_id
     * se toma del paciente (su tenant), no del Auth: asi la serie queda siempre en el
     * consultorio dueno del paciente y el Action es testeable sin login.
     *
     * Congelamiento (axioma 5): si $estado genera saldo, cada sesion congela su valor via
     * {@see Sesion::congelarValor()} usando $valor si viene o el arancel vigente del
     * paciente si no. Si el estado NO genera saldo (el default 'programada'), el valor
     * queda null salvo que venga un $valor explicito: ahi se guarda igual, como override
     * del previsto de esos turnos (D-019). Un turno sin valor propio no queda sin precio
     * —lo deriva del arancel via {@see Sesion::valorPrevisto()}—, y guardar el arancel
     * copiado en cada fila seria peor: un aumento posterior no llegaria a los turnos ya
     * agendados. La relacion paciente se fija a mano en la sesion recien hecha para que el
     * congelamiento no dispare una query por ocurrencia.
     *
     * D-029 (Etapa 1): una sesion que nace 'realizada' arma ademas sus cobros por defecto
     * via {@see GenerarCobrosDeSesion::ejecutar()} (la deuda dividida en bloques de
     * imputacion). Solo cuando genera saldo: una 'programada' con override de valor no debe
     * nada todavia. Los cobros aun no alimentan el saldo (Etapa 2). Cubierto por: tests de
     * GenerarCobrosDeSesionTest ('crear una sesion realizada arma sus cobros por defecto',
     * 'crear una sesion programada no arma cobros').
     *
     * Cubierto por: tests de AgendarSesionesEnSerieTest ('crea la cantidad de sesiones
     * pedida', 'las espacia segun la frecuencia', 'todas nacen programada sin generar
     * saldo', 'les pone la duracion indicada', 'quedan en el profesional del paciente',
     * 'una realizada sin valor congela el arancel vigente', 'una realizada con valor usa
     * ese valor', 'una programada queda sin valor aunque el paciente tenga arancel', 'una
     * programada con valor explicito lo guarda sin generar saldo').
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
        string $estado = 'programada',
        ?int $valor = null,
        ?string $observaciones = null,
    ): Collection {
        $generaSaldo = in_array($estado, Sesion::ESTADOS_CON_SALDO, true);

        return $this->ocurrencias($inicio, $frecuencia, $cantidad)
            ->map(function (CarbonInterface $fecha) use ($paciente, $duracionMinutos, $estado, $valor, $observaciones, $generaSaldo) {
                $sesion = $paciente->sesiones()->make([
                    'profesional_id' => $paciente->profesional_id,
                    'fecha_hora' => $fecha,
                    'duracion_minutos' => $duracionMinutos,
                    'estado' => $estado,
                    'observaciones' => $observaciones,
                ]);

                // Sin esto, congelarValor() leeria paciente por lazy load (una query
                // por ocurrencia): ya lo tenemos en la mano, se lo pasamos.
                $sesion->setRelation('paciente', $paciente);

                // Se guarda un numero propio en dos casos: porque el estado genera saldo
                // (congelamiento del axioma 5) o porque vino un $valor explicito (override
                // del previsto de este turno puntual, D-019). Sin ninguno de los dos queda
                // null y el previsto se deriva del arancel; ver Sesion::valorPrevisto().
                if ($generaSaldo || $valor !== null) {
                    $sesion->congelarValor($valor);
                }

                $sesion->save();

                // Una sesion que nace 'realizada' arma sus cobros por defecto (D-029): la
                // deuda recien congelada se divide en bloques de imputacion (paciente /
                // institucion). Solo cuando genera saldo: un turno 'programada' con override
                // de valor no debe nada todavia, asi que no arma cobros.
                if ($generaSaldo) {
                    (new GenerarCobrosDeSesion)->ejecutar($sesion);
                }

                return $sesion;
            });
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
