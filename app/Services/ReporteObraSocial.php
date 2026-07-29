<?php

namespace App\Services;

use App\Models\Financiador;
use App\Models\Presentacion;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Arma el reporte "Pendiente por obra social" (README §11, D-025 paso 2d): mira TODAS las
 * presentaciones abiertas —las que la institucion todavia debe— y contesta las preguntas
 * de cobranza institucional que la ficha por paciente no puede: cuanto me debe cada obra
 * social, que tengo por presentar (y que ya se me paso de fecha), que estoy esperando cobrar
 * y que se vencio sin entrar.
 *
 * Vive en app/Services (axioma 3): agregacion de dominio pura, testeable sin HTTP ni
 * Livewire. Es de SOLO LECTURA —no mueve un peso ni toca {@see CuentaCorriente::saldo()}—:
 * los montos que reporta ya vienen congelados y derivados de la presentacion
 * ({@see Presentacion::monto()}, {@see Presentacion::pendiente()}, D-023/D-025). La fecha
 * estimada de cobro y la fecha limite de presentacion son proyecciones blandas
 * ({@see CalculadorVencimiento}): dependen del "hoy", por eso el reporte lo recibe (y default
 * a now) en vez de guardarlas.
 *
 * No se cachea: mismo criterio que {@see Tablero} —con decenas de presentaciones el recalculo
 * on-the-fly sobra y la estrategia de cache sigue abierta (README §15)—. Multi-tenant sale
 * solo: Presentacion filtra por profesional_id via su global scope (D-010).
 *
 * Las tres alertas son las que nombra el roadmap (D-025 2d): "por presentar fuera de fecha"
 * (pasado el dia limite sin presentar), "por cobrar" (presentado, esperando la plata) y
 * "vencidas" (paso la fecha estimada de cobro sin ingresar).
 */
class ReporteObraSocial
{
    /**
     * El reporte completo en una sola pasada: lo pendiente agrupado por institucion (con su
     * subtotal), las tres listas de alerta y el total pendiente global.
     *
     * Lista solo las presentaciones con pendiente > 0 (lo que la OS todavia debe): un lote
     * saldado se cae del reporte, uno cobrado a medias sigue con su resto. Cada fila trae su
     * {@see clasificar() situacion} derivada del "hoy". Los rechazados se muestran igual
     * (siguen debiendo plata que quedo sin resolver, D-025 2c) con su propia etiqueta, pero
     * NO entran en las tres alertas: no estan "en circuito", estan trabados.
     *
     * Cubierto por: ReporteObraSocialTest.
     *
     * @return array{
     *     hoy: CarbonImmutable,
     *     porInstitucion: Collection<int, array{financiador: Financiador, filas: Collection<int, array<string, mixed>>, pendiente: int}>,
     *     alertas: array{porPresentarFueraDeFecha: Collection<int, array<string, mixed>>, porCobrar: Collection<int, array<string, mixed>>, vencidas: Collection<int, array<string, mixed>>},
     *     totalPendiente: int,
     * }
     */
    public function panorama(?CarbonInterface $hoy = null): array
    {
        $hoy = $hoy ? CarbonImmutable::instance($hoy)->startOfDay() : CarbonImmutable::now()->startOfDay();

        $filas = $this->pendientes($hoy);

        $porInstitucion = $filas
            ->groupBy(fn (array $fila): int => $fila['financiador']->id)
            ->map(fn (Collection $delFinanciador): array => [
                'financiador' => $delFinanciador->first()['financiador'],
                'filas' => $delFinanciador->values(),
                'pendiente' => (int) $delFinanciador->sum('pendiente'),
            ])
            ->sortByDesc('pendiente')
            ->values();

        $enAlerta = $filas->reject(fn (array $fila): bool => $fila['situacion'] === 'rechazada');

        return [
            'hoy' => $hoy,
            'porInstitucion' => $porInstitucion,
            'alertas' => [
                'porPresentarFueraDeFecha' => $enAlerta
                    ->filter(fn (array $f): bool => $f['situacion'] === 'por_presentar' && $f['fueraDeFecha'])
                    ->values(),
                'porCobrar' => $enAlerta
                    ->filter(fn (array $f): bool => $f['situacion'] === 'por_cobrar')
                    ->values(),
                'vencidas' => $enAlerta
                    ->filter(fn (array $f): bool => $f['situacion'] === 'vencida')
                    ->values(),
            ],
            'totalPendiente' => (int) $filas->sum('pendiente'),
        ];
    }

    /**
     * Las filas del reporte: una por presentacion con pendiente > 0, ordenadas por periodo
     * (de la mas vieja a la mas nueva, que es como aprieta la cobranza). Cada fila lleva sus
     * montos derivados, sus dos fechas proyectadas y la situacion en que la deja el "hoy".
     *
     * Cubierto por: ReporteObraSocialTest ('lista solo las presentaciones con pendiente',
     * 'una presentacion saldada no aparece', 'ordena de la mas vieja a la mas nueva').
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function pendientes(?CarbonInterface $hoy = null): Collection
    {
        $hoy = $hoy ? CarbonImmutable::instance($hoy)->startOfDay() : CarbonImmutable::now()->startOfDay();

        return Presentacion::query()
            ->with(['financiador', 'paciente'])
            ->get()
            ->map(fn (Presentacion $p): array => $this->fila($p, $hoy))
            ->filter(fn (array $fila): bool => $fila['pendiente'] > 0)
            ->sortBy(fn (array $fila): string => $fila['periodo']->toDateString())
            ->values();
    }

    /**
     * Arma la fila de una presentacion: montos derivados, fechas proyectadas y situacion.
     *
     * @return array<string, mixed>
     */
    private function fila(Presentacion $p, CarbonImmutable $hoy): array
    {
        $estimada = $p->fechaCobroEstimada();
        $limite = $p->fechaLimitePresentacion();

        $situacion = $this->clasificar($p, $estimada, $limite, $hoy);

        return [
            'presentacion' => $p,
            'paciente' => $p->paciente,
            'financiador' => $p->financiador,
            'periodo' => CarbonImmutable::instance($p->periodo),
            'monto' => $p->monto(),
            'cobrado' => $p->montoCobrado(),
            'pendiente' => $p->pendiente(),
            'estado_gestion' => $p->estado_gestion,
            'fechaCobroEstimada' => $estimada,
            'fechaLimitePresentacion' => $limite,
            'situacion' => $situacion,
            'fueraDeFecha' => $situacion === 'por_presentar'
                && $limite !== null
                && $hoy->greaterThan($limite),
        ];
    }

    /**
     * En que parte del circuito quedo la presentacion, mirada desde "hoy":
     *
     * - 'rechazada': la OS la devolvio (estado_gestion rechazado). Plata trabada, fuera de
     *   las alertas.
     * - 'por_presentar': todavia no se presento la documentacion (sin fecha_presentacion).
     *   Si ademas paso la fecha limite, la fila queda marcada fueraDeFecha (alerta).
     * - 'vencida': ya se presento pero paso la fecha estimada de cobro sin que ingrese la
     *   plata.
     * - 'por_cobrar': ya se presento, esperando el cobro dentro de plazo (o sin fecha
     *   estimada porque falta el ancla).
     *
     * El corte "ya se presento" mira fecha_presentacion, no el estado: un lote cobrado a
     * medias (estado 'cobrado', pendiente > 0) ya se presento y clasifica por su fecha
     * estimada, como corresponde.
     */
    private function clasificar(
        Presentacion $p,
        ?CarbonImmutable $estimada,
        ?CarbonImmutable $limite,
        CarbonImmutable $hoy,
    ): string {
        if ($p->estado_gestion === 'rechazado') {
            return 'rechazada';
        }

        if ($p->fecha_presentacion === null) {
            return 'por_presentar';
        }

        if ($estimada !== null && $hoy->greaterThan($estimada)) {
            return 'vencida';
        }

        return 'por_cobrar';
    }
}
