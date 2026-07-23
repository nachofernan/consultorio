<?php

use App\Models\Paciente;
use App\Models\Sesion;
use Carbon\Carbon;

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

/*
|--------------------------------------------------------------------------
| Chequeo de solapamiento reutilizable (D-018 Bloque C)
|--------------------------------------------------------------------------
|
| Sesion::ocurrenciasSuperpuestas centraliza la validacion de "no dos turnos
| pisando horario" que vivia en el componente de agenda, y acepta excluir una
| sesion (para el mover-turno del Bloque D: una sesion no choca contra si misma
| al caer en un hueco que solo ocupaba ella). 'cancelada'/'reprogramada' no
| ocupan horario, como antes.
|
*/

it('detecta el solapamiento de dos turnos', function () {
    $paciente = Paciente::factory()->create();
    Sesion::factory()->for($paciente)->create([
        'fecha_hora' => Carbon::parse('2026-08-04 15:00'),
        'duracion_minutos' => 50,
    ]);

    $colisiones = Sesion::ocurrenciasSuperpuestas(collect([Carbon::parse('2026-08-04 15:30')]), 50);

    expect($colisiones)->toHaveCount(1);
});

it('no marca solapamiento cuando los turnos no se pisan', function () {
    $paciente = Paciente::factory()->create();
    Sesion::factory()->for($paciente)->create([
        'fecha_hora' => Carbon::parse('2026-08-04 15:00'),
        'duracion_minutos' => 50,
    ]);

    // Arranca justo cuando el otro termina (15:50): no se solapan.
    $colisiones = Sesion::ocurrenciasSuperpuestas(collect([Carbon::parse('2026-08-04 16:00')]), 50);

    expect($colisiones)->toBeEmpty();
});

it('un turno excluido de si mismo no colisiona al moverse a su propio hueco', function () {
    $paciente = Paciente::factory()->create();
    $sesion = Sesion::factory()->for($paciente)->create([
        'fecha_hora' => Carbon::parse('2026-08-04 15:00'),
        'duracion_minutos' => 50,
    ]);

    $nuevoInicio = collect([Carbon::parse('2026-08-04 15:10')]);

    // Sin excluir, mover el turno dentro de su propio rango choca contra si mismo.
    expect(Sesion::ocurrenciasSuperpuestas($nuevoInicio, 50))->toHaveCount(1);
    // Excluyendose, el hueco esta libre: no colisiona.
    expect(Sesion::ocurrenciasSuperpuestas($nuevoInicio, 50, $sesion->id))->toBeEmpty();
});

it('los turnos cancelada y reprogramada no ocupan horario', function (string $estado) {
    $paciente = Paciente::factory()->create();
    Sesion::factory()->conEstado($estado)->for($paciente)->create([
        'fecha_hora' => Carbon::parse('2026-08-04 15:00'),
        'duracion_minutos' => 50,
    ]);

    $colisiones = Sesion::ocurrenciasSuperpuestas(collect([Carbon::parse('2026-08-04 15:00')]), 50);

    expect($colisiones)->toBeEmpty();
})->with(['cancelada', 'reprogramada']);
