<?php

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
