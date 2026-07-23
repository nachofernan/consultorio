<?php

use App\Models\Paciente;
use App\Models\Sesion;

/*
|--------------------------------------------------------------------------
| Regla "que sesiones generan saldo" (axioma 6)
|--------------------------------------------------------------------------
|
| Solo 'realizada' y 'recuperada' suman a la deuda del paciente. El resto de
| los estados no cobran: la cancelacion con anticipacion no se cobra y el
| no-show hoy no genera cargo. Esta regla vive centralizada en el modelo, no
| dispersa en la UI, y estos tests la fijan.
|
*/

it('una sesion realizada genera saldo', function () {
    $sesion = Sesion::factory()->make(['estado' => 'realizada']);

    expect($sesion->generaSaldo())->toBeTrue();
});

it('una sesion recuperada genera saldo', function () {
    $sesion = Sesion::factory()->make(['estado' => 'recuperada']);

    expect($sesion->generaSaldo())->toBeTrue();
});

it('una sesion programada/cancelada/reprogramada/ausente no genera saldo', function (string $estado) {
    $sesion = Sesion::factory()->make(['estado' => $estado]);

    expect($sesion->generaSaldo())->toBeFalse();
})->with(['programada', 'cancelada', 'reprogramada', 'ausente']);

/*
|--------------------------------------------------------------------------
| Punto unico de congelamiento (D-018): Sesion::congelarValor()
|--------------------------------------------------------------------------
|
| congelarValor fija valor_snapshot con el valor explicito si viene, o con el
| valorVigente() (arancel) del paciente si no. No persiste ni decide si congela:
| solo con que numero. Es la logica que reusa el Bloque C al transicionar una
| sesion existente a realizada.
|
*/

it('congelarValor cae al valorVigente del paciente cuando no viene valor', function () {
    $paciente = Paciente::factory()->create(['arancel' => 25000]);
    $sesion = Sesion::factory()->for($paciente)->make(['valor_snapshot' => null]);

    $sesion->congelarValor();

    expect($sesion->valor_snapshot)->toBe(25000);
});

it('congelarValor usa el valor explicito cuando viene', function () {
    $paciente = Paciente::factory()->create(['arancel' => 25000]);
    $sesion = Sesion::factory()->for($paciente)->make(['valor_snapshot' => null]);

    $sesion->congelarValor(38000);

    expect($sesion->valor_snapshot)->toBe(38000);
});

it('congelarValor deja null si el paciente no tiene arancel y no viene valor', function () {
    $paciente = Paciente::factory()->create(['arancel' => null]);
    $sesion = Sesion::factory()->for($paciente)->make(['valor_snapshot' => null]);

    $sesion->congelarValor();

    expect($sesion->valor_snapshot)->toBeNull();
});
