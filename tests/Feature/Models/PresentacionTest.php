<?php

use App\Models\Cobro;
use App\Models\Financiador;
use App\Models\Paciente;
use App\Models\Presentacion;

/*
|--------------------------------------------------------------------------
| Presentacion: monto derivado (D-025 / D-029 Etapa 5)
|--------------------------------------------------------------------------
|
| El monto del lote NO se guarda: se deriva de la Σ de los COBROS (bloques
| institucionales) que etiqueta. Cada bloque ya es plata de un solo receptor
| —el financiador del lote—, asi que suma directa, igual que Factura::monto
| tras la inversion de Etapa 4.
|
*/

beforeEach(function () {
    $this->presentacion = Presentacion::factory()->create();
});

/**
 * Un cobro (bloque institucional) etiquetado con la presentacion del test, con monto y
 * estado explicitos. Es la plata que el lote agrupa; el sesion_id es indistinto para el
 * monto derivado, asi que se deja null (bloque sin adjudicar a una sesion puntual del test).
 */
function cobroDelLote(Presentacion $presentacion, int $monto, string $estado = 'pendiente'): Cobro
{
    return Cobro::factory()->create([
        'profesional_id' => $presentacion->profesional_id,
        'sesion_id' => null,
        'financiador_id' => $presentacion->financiador_id,
        'presentacion_id' => $presentacion->id,
        'monto' => $monto,
        'estado' => $estado,
    ]);
}

it('un lote sin cobros tiene monto 0', function () {
    expect($this->presentacion->monto())->toBe(0);
});

it('el monto deriva de los cobros institucionales del lote', function () {
    cobroDelLote($this->presentacion, 10000);
    cobroDelLote($this->presentacion, 8000);

    expect($this->presentacion->monto())->toBe(18000);
});

it('una obra social factura el valor entero de sus sesiones', function () {
    // Un bloque de OS pura por cada sesion: sin copago, el bloque es el valor entero.
    cobroDelLote($this->presentacion, 10000);
    cobroDelLote($this->presentacion, 8000);

    expect($this->presentacion->monto())->toBe(18000);
});

it('relaciona sus cobros, su financiador y su paciente', function () {
    cobroDelLote($this->presentacion, 10000);

    expect($this->presentacion->cobros()->count())->toBe(1)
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
| Lo cobrado y lo pendiente se DERIVAN (axioma 2): cobrado = Σ de sus cobros ya
| 'cobrado', pendiente = monto - cobrado. La fecha limite deriva del dia_limite del
| financiador.
|
*/

it('un lote sin cobrar tiene cobrado 0 y pendiente igual al monto', function () {
    cobroDelLote($this->presentacion, 10000, 'pendiente');

    expect($this->presentacion->montoCobrado())->toBe(0)
        ->and($this->presentacion->pendiente())->toBe(10000);
});

it('el cobrado suma los cobros institucionales cobrados del lote', function () {
    // Un bloque cobrado (cuenta) y otro pendiente (no cuenta).
    cobroDelLote($this->presentacion, 10000, 'cobrado');
    cobroDelLote($this->presentacion, 8000, 'pendiente');

    expect($this->presentacion->montoCobrado())->toBe(10000);
});

it('un lote saldado tiene pendiente 0', function () {
    cobroDelLote($this->presentacion, 10000, 'cobrado');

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
