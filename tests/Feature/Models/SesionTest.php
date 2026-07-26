<?php

use App\Models\Financiador;
use App\Models\Paciente;
use App\Models\Profesional;
use App\Models\Sesion;
use App\Services\CuentaCorriente;
use Carbon\Carbon;

/*
|--------------------------------------------------------------------------
| Regla "que sesiones generan saldo" (axioma 6)
|--------------------------------------------------------------------------
|
| Solo 'realizada' suma a la deuda del paciente. El resto de los estados no
| cobran: la cancelacion con anticipacion no se cobra y el no-show hoy no
| genera cargo. Que una sesion reponga a otra (D-020) no entra en la cuenta:
| es logistica. Esta regla vive centralizada en el modelo, no dispersa en la
| UI, y estos tests la fijan.
|
*/

it('una sesion realizada genera saldo', function () {
    $sesion = Sesion::factory()->make(['estado' => 'realizada']);

    expect($sesion->generaSaldo())->toBeTrue();
});

it('una sesion programada/cancelada/ausente no genera saldo', function (string $estado) {
    $sesion = Sesion::factory()->make(['estado' => $estado]);

    expect($sesion->generaSaldo())->toBeFalse();
})->with(['programada', 'cancelada', 'ausente']);

it('estado y reposicion son ejes independientes', function () {
    // El eje logistico no toca el financiero (D-020). La misma reposicion cobra o no
    // segun su estado, no segun que reponga a otra: lo que decide sigue siendo el estado.
    $paciente = Paciente::factory()->create();
    $cancelada = Sesion::factory()->for($paciente)->create(['estado' => 'cancelada', 'valor_snapshot' => null]);

    $reposicionHecha = Sesion::factory()->for($paciente)->create([
        'estado' => 'realizada',
        'repone_sesion_id' => $cancelada->id,
    ]);
    $reposicionCaida = Sesion::factory()->for($paciente)->create([
        'estado' => 'cancelada',
        'repone_sesion_id' => $cancelada->id,
    ]);

    expect($reposicionHecha->generaSaldo())->toBeTrue();
    expect($reposicionCaida->generaSaldo())->toBeFalse();
    expect($reposicionHecha->repone->id)->toBe($cancelada->id);
});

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

    expect($sesion->valor_snapshot)->toBeNull()
        ->and($sesion->copago_snapshot)->toBeNull();
});

/*
|--------------------------------------------------------------------------
| Congelamiento del split (D-023): congelarValor congela copago_snapshot
|--------------------------------------------------------------------------
|
| Junto al valor se congela la parte a cargo del paciente (axioma 5): así un
| cambio posterior de pagador o copago no reescribe el pasado. De ahí salen
| partePaciente() y parteInstitucion(), con fallback "paga todo" para las filas
| anteriores al split (copago_snapshot null).
|
*/

it('congelarValor congela la parte del paciente: un particular, todo el valor', function () {
    $paciente = Paciente::factory()->create(['arancel' => 20000, 'pagador_financiador_id' => null]);
    $sesion = Sesion::factory()->for($paciente)->make(['valor_snapshot' => null, 'copago_snapshot' => null]);

    $sesion->congelarValor();

    expect($sesion->valor_snapshot)->toBe(20000)
        ->and($sesion->copago_snapshot)->toBe(20000)
        ->and($sesion->parteInstitucion())->toBe(0);
});

it('congelarValor congela el copago de un prepaga y deriva la parte de la institución', function () {
    $profesional = Profesional::factory()->create();
    $prepaga = Financiador::factory()->for($profesional)->create(['tipo' => 'prepaga']);
    $paciente = Paciente::factory()->for($profesional)->create([
        'arancel' => 20000,
        'copago' => 5000,
        'pagador_financiador_id' => $prepaga->id,
    ]);
    $sesion = Sesion::factory()->for($paciente)->make(['valor_snapshot' => null, 'copago_snapshot' => null]);

    $sesion->congelarValor();

    expect($sesion->valor_snapshot)->toBe(20000)
        ->and($sesion->copago_snapshot)->toBe(5000)
        ->and($sesion->partePaciente())->toBe(5000)
        ->and($sesion->parteInstitucion())->toBe(15000);
});

it('congelarValor pone en cero la parte del paciente de una obra social', function () {
    $profesional = Profesional::factory()->create();
    $os = Financiador::factory()->for($profesional)->create(['tipo' => 'obra_social']);
    $paciente = Paciente::factory()->for($profesional)->create([
        'arancel' => 20000,
        'pagador_financiador_id' => $os->id,
    ]);
    $sesion = Sesion::factory()->for($paciente)->make(['valor_snapshot' => null, 'copago_snapshot' => null]);

    $sesion->congelarValor();

    expect($sesion->copago_snapshot)->toBe(0)
        ->and($sesion->partePaciente())->toBe(0)
        ->and($sesion->parteInstitucion())->toBe(20000);
});

it('partePaciente cae a "paga todo" en una sesión anterior al split (copago_snapshot null)', function () {
    $paciente = Paciente::factory()->create();
    $sesion = Sesion::factory()->for($paciente)->make(['valor_snapshot' => 10000, 'copago_snapshot' => null]);

    expect($sesion->partePaciente())->toBe(10000)
        ->and($sesion->parteInstitucion())->toBe(0);
});

/*
|--------------------------------------------------------------------------
| Precio previsto de toda sesion (D-019): Sesion::valorPrevisto()
|--------------------------------------------------------------------------
|
| Toda sesion tiene un monto previsto, genere saldo o no: el suyo propio si lo
| tiene, y si no el arancel vigente del paciente. valor_snapshot en null no es
| "sin precio", es "vale lo que vale este paciente" — por eso el previsto se
| deriva en vez de copiarse al agendar. Es presentacion: no mueve el saldo.
|
*/

it('valorPrevisto usa el valor propio de la sesion cuando lo tiene', function () {
    $paciente = Paciente::factory()->create(['arancel' => 25000]);
    $sesion = Sesion::factory()->for($paciente)->make(['valor_snapshot' => 40000]);

    expect($sesion->valorPrevisto())->toBe(40000);
});

it('valorPrevisto cae al arancel del paciente cuando la sesion no tiene valor', function () {
    $paciente = Paciente::factory()->create(['arancel' => 25000]);
    $sesion = Sesion::factory()->for($paciente)->make(['estado' => 'programada', 'valor_snapshot' => null]);

    expect($sesion->valorPrevisto())->toBe(25000);
});

it('valorPrevisto es null si no hay ni valor propio ni arancel', function () {
    $paciente = Paciente::factory()->create(['arancel' => null]);
    $sesion = Sesion::factory()->for($paciente)->make(['estado' => 'programada', 'valor_snapshot' => null]);

    expect($sesion->valorPrevisto())->toBeNull();
});

it('mostrar el previsto de un turno programado no lo suma al saldo', function () {
    $paciente = Paciente::factory()->create(['arancel' => 25000]);
    $sesion = Sesion::factory()->for($paciente)->create(['estado' => 'programada', 'valor_snapshot' => null]);

    expect($sesion->valorPrevisto())->toBe(25000);
    expect(app(CuentaCorriente::class)->saldo($paciente))->toBe(0);
});

/*
|--------------------------------------------------------------------------
| Chequeo de solapamiento reutilizable (D-018 Bloque C)
|--------------------------------------------------------------------------
|
| Sesion::ocurrenciasSuperpuestas centraliza la validacion de "no dos turnos
| pisando horario" que vivia en el componente de agenda, y acepta excluir una
| sesion (para el mover-turno del Bloque D: una sesion no choca contra si misma
| al caer en un hueco que solo ocupaba ella). 'cancelada' no ocupa horario;
| 'ausente' si, porque el turno paso aunque el paciente no vino.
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

it('los turnos cancelada no ocupan horario', function (string $estado) {
    $paciente = Paciente::factory()->create();
    Sesion::factory()->conEstado($estado)->for($paciente)->create([
        'fecha_hora' => Carbon::parse('2026-08-04 15:00'),
        'duracion_minutos' => 50,
    ]);

    $colisiones = Sesion::ocurrenciasSuperpuestas(collect([Carbon::parse('2026-08-04 15:00')]), 50);

    expect($colisiones)->toBeEmpty();
})->with(['cancelada']);
