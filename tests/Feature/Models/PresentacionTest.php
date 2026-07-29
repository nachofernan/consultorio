<?php

use App\Models\Cobro;
use App\Models\Financiador;
use App\Models\Paciente;
use App\Models\Presentacion;
use App\Models\Sesion;

/*
|--------------------------------------------------------------------------
| Presentacion: monto derivado (D-025, paso 2b)
|--------------------------------------------------------------------------
|
| El monto del lote NO se guarda: se deriva de la parte institucional ya
| congelada de sus sesiones (Sesion::parteInstitucion), con el mismo criterio
| de "genera saldo" que pendienteInstitucion, para que no puedan divergir.
|
*/

beforeEach(function () {
    $this->presentacion = Presentacion::factory()->create();
});

/**
 * Una sesion linkeada a la presentacion del test, con estado y split explicitos.
 * copago 0 = obra social (todo institucion); copago > 0 = prepaga (resto institucion).
 */
function sesionDelLote(Presentacion $presentacion, string $estado, ?int $valor, int $copago = 0): Sesion
{
    return Sesion::factory()->conEstado($estado, $valor)->create([
        'paciente_id' => $presentacion->paciente_id,
        'profesional_id' => $presentacion->profesional_id,
        'presentacion_id' => $presentacion->id,
        'copago_snapshot' => $valor === null ? null : $copago,
    ]);
}

it('un lote sin sesiones tiene monto 0', function () {
    expect($this->presentacion->monto())->toBe(0);
});

it('una obra social factura el valor entero de sus sesiones', function () {
    sesionDelLote($this->presentacion, 'realizada', 10000, 0);
    sesionDelLote($this->presentacion, 'realizada', 8000, 0);

    expect($this->presentacion->monto())->toBe(18000);
});

it('el monto deriva de la parte institucional (resto tras el copago) de las sesiones', function () {
    sesionDelLote($this->presentacion, 'realizada', 10000, 3000); // institucion 7000
    sesionDelLote($this->presentacion, 'realizada', 8000, 2000);  // institucion 6000

    expect($this->presentacion->monto())->toBe(13000);
});

it('una sesion del lote que no genera saldo no suma al monto', function () {
    sesionDelLote($this->presentacion, 'realizada', 10000, 0); // suma 10000
    sesionDelLote($this->presentacion, 'programada', 8000, 0); // override, no genera saldo

    expect($this->presentacion->monto())->toBe(10000);
});

it('relaciona sus sesiones, su financiador y su paciente', function () {
    sesionDelLote($this->presentacion, 'realizada', 10000, 0);

    expect($this->presentacion->sesiones()->count())->toBe(1)
        ->and($this->presentacion->financiador)->not->toBeNull()
        ->and($this->presentacion->paciente)->toBeInstanceOf(Paciente::class);
});

/*
|--------------------------------------------------------------------------
| Presentacion: fecha estimada de cobro (D-025, paso 2c)
|--------------------------------------------------------------------------
|
| Proyeccion blanda derivada con CalculadorVencimiento: 'dias_fijos' ancla en
| la fecha de presentacion, 'mes_vencido' en el periodo. No se guarda; null si
| falta el ancla que el esquema necesita.
|
*/

it('la fecha estimada de cobro deriva por dias fijos desde la presentacion', function () {
    $financiador = Financiador::factory()->create([
        'esquema_pago' => 'dias_fijos',
        'plazo_dias' => 30,
    ]);
    $presentacion = Presentacion::factory()->create([
        'profesional_id' => $financiador->profesional_id,
        'financiador_id' => $financiador->id,
        'fecha_presentacion' => '2026-07-10',
    ]);

    expect($presentacion->fechaCobroEstimada()->toDateString())->toBe('2026-08-09');
});

it('la fecha estimada de cobro deriva por mes vencido desde el periodo', function () {
    $financiador = Financiador::factory()->create([
        'esquema_pago' => 'mes_vencido',
    ]);
    $presentacion = Presentacion::factory()->create([
        'profesional_id' => $financiador->profesional_id,
        'financiador_id' => $financiador->id,
        'periodo' => '2026-07-15',
    ]);

    // Fin del mes siguiente al periodo, sin importar cuando se presento.
    expect($presentacion->fechaCobroEstimada()->toDateString())->toBe('2026-08-31');
});

it('la fecha estimada de cobro es null sin ancla', function () {
    $financiador = Financiador::factory()->create([
        'esquema_pago' => 'dias_fijos',
        'plazo_dias' => 30,
    ]);
    $presentacion = Presentacion::factory()->create([
        'profesional_id' => $financiador->profesional_id,
        'financiador_id' => $financiador->id,
        'fecha_presentacion' => null, // dias_fijos sin presentacion: no hay ancla
    ]);

    expect($presentacion->fechaCobroEstimada())->toBeNull();
});

/*
|--------------------------------------------------------------------------
| Presentacion: cobrado, pendiente y fecha limite (D-025, paso 2d)
|--------------------------------------------------------------------------
|
| Lo cobrado y lo pendiente se DERIVAN (axioma 2): cobrado = Σ pagos del lote,
| pendiente = monto - cobrado. Un cobro parcial deja el resto pendiente aunque el
| estado sea 'cobrado'. La fecha limite deriva del dia_limite del financiador.
|
*/

it('un lote sin pagos tiene cobrado 0 y pendiente igual al monto', function () {
    sesionDelLote($this->presentacion, 'realizada', 10000, 0);

    expect($this->presentacion->montoCobrado())->toBe(0)
        ->and($this->presentacion->pendiente())->toBe(10000);
});

it('el cobrado suma los cobros institucionales cobrados del lote', function () {
    // Un bloque institucional cobrado (cuenta) y otro pendiente (no cuenta).
    $cobrada = sesionDelLote($this->presentacion, 'realizada', 10000, 0);
    $pendiente = sesionDelLote($this->presentacion, 'realizada', 8000, 0);

    Cobro::factory()->create([
        'profesional_id' => $this->presentacion->profesional_id,
        'sesion_id' => $cobrada->id,
        'financiador_id' => $this->presentacion->financiador_id,
        'monto' => 10000,
        'estado' => 'cobrado',
    ]);
    Cobro::factory()->create([
        'profesional_id' => $this->presentacion->profesional_id,
        'sesion_id' => $pendiente->id,
        'financiador_id' => $this->presentacion->financiador_id,
        'monto' => 8000,
        'estado' => 'pendiente',
    ]);

    expect($this->presentacion->montoCobrado())->toBe(10000);
});

it('un lote saldado tiene pendiente 0', function () {
    $sesion = sesionDelLote($this->presentacion, 'realizada', 10000, 0);

    Cobro::factory()->create([
        'profesional_id' => $this->presentacion->profesional_id,
        'sesion_id' => $sesion->id,
        'financiador_id' => $this->presentacion->financiador_id,
        'monto' => 10000,
        'estado' => 'cobrado',
    ]);

    expect($this->presentacion->pendiente())->toBe(0);
});

it('un cobro parcial deja pendiente el resto', function () {
    // El bloque se salda entero; un parcial se representaria partiendo el bloque en dos.
})->skip('CABLE COLGADO cobro parcial de OS (Etapa 3, D-029): el bloque institucional es atomico '
    .'—el lote se salda entero—, asi que no hay estado "cobrado a medias". Se rehace partiendo el '
    .'bloque cuando se cierre el circuito de OS (Etapa 5).');

it('la fecha limite de presentacion deriva del dia limite del financiador', function () {
    $financiador = Financiador::factory()->create([
        'dia_limite_presentacion' => 10,
    ]);
    $presentacion = Presentacion::factory()->create([
        'profesional_id' => $financiador->profesional_id,
        'financiador_id' => $financiador->id,
        'periodo' => '2026-07-01',
    ]);

    expect($presentacion->fechaLimitePresentacion()->toDateString())->toBe('2026-08-10');
});

it('la fecha limite es null sin dia limite cargado', function () {
    $financiador = Financiador::factory()->create([
        'dia_limite_presentacion' => null,
    ]);
    $presentacion = Presentacion::factory()->create([
        'profesional_id' => $financiador->profesional_id,
        'financiador_id' => $financiador->id,
    ]);

    expect($presentacion->fechaLimitePresentacion())->toBeNull();
});
