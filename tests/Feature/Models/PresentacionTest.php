<?php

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
