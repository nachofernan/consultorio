<?php

use App\Models\Cobro;
use App\Models\Financiador;
use App\Models\Paciente;
use App\Models\Presentacion;
use App\Models\Profesional;
use App\Models\Sesion;
use App\Models\User;
use App\Services\ReporteObraSocial;
use Illuminate\Support\Carbon;

/*
|--------------------------------------------------------------------------
| ReporteObraSocial: el reporte "Pendiente por obra social" (D-025, paso 2d)
|--------------------------------------------------------------------------
|
| Solo lectura: agrupa lo que las obras sociales todavia deben (pendiente > 0) por
| institucion y arma las tres alertas del roadmap —por presentar fuera de fecha, por
| cobrar y vencidas—. Las fechas (limite de presentacion y estimada de cobro) son
| proyecciones blandas que dependen del "hoy", asi que el reporte lo recibe explicito
| para que los tests no dependan del reloj.
|
| Sin auth el global scope no filtra (opera sobre todos los tenants a proposito), asi
| que cada test crea solo sus filas; el aislamiento se prueba aparte con actingAs.
|
*/

beforeEach(function () {
    $this->reporte = app(ReporteObraSocial::class);
    $this->hoy = Carbon::create(2026, 7, 26);
});

/**
 * Arma un lote de obra social con un bloque institucional (cobro con financiador,
 * etiquetado con el lote) por $valorInstitucion pesos —lo que la OS debe—. Crea el paciente
 * y una sesion realizada bajo el mismo profesional del financiador. $estadoCobro controla si
 * ese bloque esta pendiente (deuda viva) o ya cobrado (lote saldado). $attrs pisa
 * periodo/estado/fechas del lote.
 *
 * @param  array<string, mixed>  $attrs
 */
function loteObraSocial(Financiador $fin, array $attrs = [], int $valorInstitucion = 10000, string $estadoCobro = 'pendiente'): Presentacion
{
    $paciente = Paciente::factory()->create(['profesional_id' => $fin->profesional_id]);

    $presentacion = Presentacion::factory()->create(array_merge([
        'profesional_id' => $fin->profesional_id,
        'financiador_id' => $fin->id,
        'paciente_id' => $paciente->id,
        'periodo' => '2026-07-01',
    ], $attrs));

    $sesion = Sesion::factory()->conEstado('realizada', $valorInstitucion)->create([
        'paciente_id' => $presentacion->paciente_id,
        'profesional_id' => $presentacion->profesional_id,
        'copago_snapshot' => 0,
    ]);

    Cobro::factory()->create([
        'profesional_id' => $presentacion->profesional_id,
        'sesion_id' => $sesion->id,
        'financiador_id' => $presentacion->financiador_id,
        'presentacion_id' => $presentacion->id,
        'monto' => $valorInstitucion,
        'estado' => $estadoCobro,
    ]);

    return $presentacion;
}

it('lista solo las presentaciones con pendiente', function () {
    $fin = Financiador::factory()->diasFijos()->create();

    loteObraSocial($fin, ['estado_gestion' => 'facturado'], valorInstitucion: 10000);

    expect($this->reporte->pendientes($this->hoy))->toHaveCount(1);
});

it('una presentacion saldada no aparece', function () {
    $fin = Financiador::factory()->diasFijos()->create();

    // El bloque institucional del lote, cobrado entero: pendiente 0, sale del reporte.
    loteObraSocial($fin, ['estado_gestion' => 'cobrado'], valorInstitucion: 10000, estadoCobro: 'cobrado');

    expect($this->reporte->pendientes($this->hoy))->toBeEmpty();
});

it('un cobro parcial deja el resto en el reporte', function () {
    // El bloque institucional es atomico: el lote se salda entero, no a medias.
})->skip('CABLE COLGADO cobro parcial de OS (Etapa 3, D-029): no hay lote "cobrado a medias" '
    .'—el bloque se salda entero—. Se rehace partiendo el bloque cuando se cierre el circuito de '
    .'OS (Etapa 5).');

it('marca por presentar dentro de fecha sin dispararla como alerta', function () {
    // Periodo julio, limite 10 de agosto: hoy (26/7) todavia esta en fecha.
    $fin = Financiador::factory()->diasFijos(30, 10)->create();
    loteObraSocial($fin, ['estado_gestion' => 'facturado', 'periodo' => '2026-07-01', 'fecha_presentacion' => null]);

    $panorama = $this->reporte->panorama($this->hoy);
    $fila = $this->reporte->pendientes($this->hoy)->first();

    expect($fila['situacion'])->toBe('por_presentar')
        ->and($fila['fueraDeFecha'])->toBeFalse()
        ->and($panorama['alertas']['porPresentarFueraDeFecha'])->toBeEmpty();
});

it('marca por presentar fuera de fecha pasado el dia limite', function () {
    // Periodo mayo, limite 10 de junio: hoy (26/7) ya se paso.
    $fin = Financiador::factory()->diasFijos(30, 10)->create();
    loteObraSocial($fin, ['estado_gestion' => 'facturado', 'periodo' => '2026-05-01', 'fecha_presentacion' => null]);

    $panorama = $this->reporte->panorama($this->hoy);

    expect($panorama['alertas']['porPresentarFueraDeFecha'])->toHaveCount(1)
        ->and($panorama['alertas']['porPresentarFueraDeFecha']->first()['fueraDeFecha'])->toBeTrue();
});

it('marca por cobrar una presentacion presentada dentro de plazo', function () {
    // Presentada el 20/7, plazo 30 dias: cobro estimado 19/8, todavia en plazo al 26/7.
    $fin = Financiador::factory()->diasFijos(30, 10)->create();
    loteObraSocial($fin, ['estado_gestion' => 'presentado', 'fecha_presentacion' => '2026-07-20']);

    $panorama = $this->reporte->panorama($this->hoy);

    expect($panorama['alertas']['porCobrar'])->toHaveCount(1)
        ->and($panorama['alertas']['vencidas'])->toBeEmpty();
});

it('marca vencida una presentacion cuya fecha estimada de cobro ya paso', function () {
    // Presentada el 1/6, plazo 30 dias: cobro estimado 1/7, vencido al 26/7 sin cobrar.
    $fin = Financiador::factory()->diasFijos(30, 10)->create();
    loteObraSocial($fin, ['estado_gestion' => 'presentado', 'fecha_presentacion' => '2026-06-01']);

    $panorama = $this->reporte->panorama($this->hoy);

    expect($panorama['alertas']['vencidas'])->toHaveCount(1)
        ->and($panorama['alertas']['porCobrar'])->toBeEmpty();
});

it('un lote rechazado se lista pero queda fuera de las tres alertas', function () {
    $fin = Financiador::factory()->diasFijos(30, 10)->create();
    loteObraSocial($fin, ['estado_gestion' => 'rechazado', 'fecha_presentacion' => '2026-06-01']);

    $panorama = $this->reporte->panorama($this->hoy);

    expect($panorama['totalPendiente'])->toBe(10000)
        ->and($this->reporte->pendientes($this->hoy)->first()['situacion'])->toBe('rechazada')
        ->and($panorama['alertas']['porPresentarFueraDeFecha'])->toBeEmpty()
        ->and($panorama['alertas']['porCobrar'])->toBeEmpty()
        ->and($panorama['alertas']['vencidas'])->toBeEmpty();
});

it('agrupa lo pendiente por institucion con su subtotal', function () {
    $osA = Financiador::factory()->diasFijos()->create(['nombre' => 'OSDE']);
    $osB = Financiador::factory()->diasFijos()->create(['nombre' => 'Swiss']);

    loteObraSocial($osA, ['estado_gestion' => 'facturado'], valorInstitucion: 10000);
    loteObraSocial($osA, ['estado_gestion' => 'facturado'], valorInstitucion: 5000);
    loteObraSocial($osB, ['estado_gestion' => 'facturado'], valorInstitucion: 8000);

    $panorama = $this->reporte->panorama($this->hoy);

    expect($panorama['porInstitucion'])->toHaveCount(2)
        ->and($panorama['totalPendiente'])->toBe(23000);

    // Ordenado por pendiente desc: OSDE (15000) antes que Swiss (8000).
    $primera = $panorama['porInstitucion']->first();
    expect($primera['financiador']->id)->toBe($osA->id)
        ->and($primera['pendiente'])->toBe(15000)
        ->and($primera['filas'])->toHaveCount(2);
});

it('el reporte no crea ni cambia presentaciones ni cobros', function () {
    $fin = Financiador::factory()->diasFijos()->create();
    loteObraSocial($fin, ['estado_gestion' => 'facturado']);

    $presentaciones = Presentacion::count();
    $cobros = Cobro::count();

    $this->reporte->panorama($this->hoy);

    expect(Presentacion::count())->toBe($presentaciones)
        ->and(Cobro::count())->toBe($cobros);
});

it('no cuenta presentaciones de otro profesional', function () {
    $profesional = Profesional::factory()->create();
    $user = User::factory()->create(['profesional_id' => $profesional->id]);
    $mio = Financiador::factory()->diasFijos()->create(['profesional_id' => $profesional->id]);
    loteObraSocial($mio, ['estado_gestion' => 'facturado'], valorInstitucion: 10000);

    // Obra social ajena con una deuda enorme: no debe filtrarse.
    $ajeno = Financiador::factory()->diasFijos()->create();
    loteObraSocial($ajeno, ['estado_gestion' => 'facturado'], valorInstitucion: 99000);

    $this->actingAs($user);
    $panorama = $this->reporte->panorama($this->hoy);

    expect($panorama['totalPendiente'])->toBe(10000)
        ->and($panorama['porInstitucion'])->toHaveCount(1);
});
