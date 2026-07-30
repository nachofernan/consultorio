<?php

use App\Models\Cobro;
use App\Models\Financiador;
use App\Models\Paciente;
use App\Models\Sesion;
use App\Services\CuentaCorriente;

/*
|--------------------------------------------------------------------------
| Cálculo de saldo del paciente (axioma 2, D-034)
|--------------------------------------------------------------------------
|
| El ancla es el PACIENTE y la deuda es el VALOR de sus sesiones realizadas. Los cobros
| (bloques de imputación) son las decisiones que se toman sobre tajadas de esa deuda; NO
| nacen con la sesión. La deuda que todavía no tiene bloque (sin asignar) sigue contando.
|
|   saldo = Σ valor_snapshot de sesiones que generan saldo − Σ cobros 'cobrado' − Σ 'condonado'
|   pendienteInstitucion = Σ cobros 'pendiente' con financiador_id NO-NULL
|   deudaPaciente        = saldo − pendienteInstitucion   (absorbe lo del paciente + lo sin asignar)
|
| La plata es sagrada: se prueba el caso feliz y el feo (sin cobros debe todo, sin asignar
| cae al paciente, cobrado/condonado bajan el saldo, prepaga con copago, y el invariante
| deuda + pendiente == saldo). Todo sin Livewire: sesiones y cobros armados a mano.
|
| El saldo PUEDE ser negativo (D-035): imputar de más una sesión (cobro cobrado > su deuda)
| deja saldo a favor. Lo diferido (D-030) es la cabeza del adelanto PURO —un cobro sin sesión—,
| que vuelve cuando exista; el a-favor por sobrepago de una sesión ya es real.
|
*/

beforeEach(function () {
    $this->saldo = fn (Paciente $p) => app(CuentaCorriente::class)->saldo($p);
    $this->deuda = fn (Paciente $p) => app(CuentaCorriente::class)->deudaPaciente($p);
    $this->pendiente = fn (Paciente $p) => app(CuentaCorriente::class)->pendienteInstitucion($p);
    $this->paciente = Paciente::factory()->create();
});

/**
 * Una sesión realizada del paciente del test, con su valor congelado. Es la DEUDA: el saldo
 * se ancla en este valor, no en los cobros.
 */
function sesionRealizadaDe(Paciente $paciente, ?int $valor): Sesion
{
    return Sesion::factory()->conEstado('realizada', $valor)->create([
        'paciente_id' => $paciente->id,
        'profesional_id' => $paciente->profesional_id,
    ]);
}

/**
 * Un cobro (bloque de imputación, D-034) colgado de una sesión: una decisión sobre una tajada
 * de su deuda. financiador_id null = lo paga el propio paciente; no-null = una institución.
 * 'cobrado'/'condonado' bajan el saldo; 'pendiente' (default) no.
 */
function cobroDe(Sesion $sesion, ?int $financiadorId, int $monto, string $estado = 'pendiente'): Cobro
{
    return Cobro::factory()->create([
        'sesion_id' => $sesion->id,
        'profesional_id' => $sesion->profesional_id,
        'financiador_id' => $financiadorId,
        'monto' => $monto,
        'estado' => $estado,
    ]);
}

/**
 * Un financiador cualquiera bajo el mismo profesional que el paciente del test. Sirve para
 * imputar una tajada a una institución; CuentaCorriente no discrimina cuál es.
 */
function financiadorDe(Paciente $paciente): Financiador
{
    return Financiador::factory()->create(['profesional_id' => $paciente->profesional_id]);
}

it('un paciente sin sesiones tiene saldo 0', function () {
    expect(($this->saldo)($this->paciente))->toBe(0);
});

it('una sesion realizada sin cobros debe su valor entero', function () {
    // El corazón de D-034: la deuda es el valor de la sesión; el bloque nace con una decisión,
    // no con la sesión. Sin un solo cobro, se debe todo.
    sesionRealizadaDe($this->paciente, 10000);

    expect(($this->saldo)($this->paciente))->toBe(10000)
        ->and(($this->deuda)($this->paciente))->toBe(10000)
        ->and(($this->pendiente)($this->paciente))->toBe(0);
});

it('una sesion no realizada no suma aunque tenga valor', function () {
    // Cancelada/programada no generan saldo (axioma 6), tengan o no valor congelado.
    Sesion::factory()->create([
        'paciente_id' => $this->paciente->id,
        'profesional_id' => $this->paciente->profesional_id,
        'estado' => 'cancelada',
        'valor_snapshot' => 10000,
    ]);

    expect(($this->saldo)($this->paciente))->toBe(0);
});

it('un cobro pendiente no baja el saldo', function () {
    // Imputar una tajada al paciente no la cobra: sigue debiéndose.
    cobroDe(sesionRealizadaDe($this->paciente, 10000), null, 10000, 'pendiente');

    expect(($this->saldo)($this->paciente))->toBe(10000);
});

it('imputar de mas una sesion deja el saldo negativo a favor', function () {
    // Regla madre "avisar, nunca bloquear" (D-035): el alta permite un cobro por encima de la
    // deuda de la sesion. Sesion de 10000, cobrado 12000 -> el saldo se va a -2000 (a favor).
    cobroDe(sesionRealizadaDe($this->paciente, 10000), null, 12000, 'cobrado');

    expect(($this->saldo)($this->paciente))->toBe(-2000)
        // El a-favor cae del lado del paciente: no hay institucion que lo reclame.
        ->and(($this->deuda)($this->paciente))->toBe(-2000)
        ->and(($this->pendiente)($this->paciente))->toBe(0);
});

it('un cobro cobrado baja el saldo', function () {
    // La plata entró: se descuenta de la deuda.
    cobroDe(sesionRealizadaDe($this->paciente, 10000), null, 10000, 'cobrado');

    expect(($this->saldo)($this->paciente))->toBe(0);
});

it('un cobro condonado baja el saldo sin plata', function () {
    // Se dio de baja la deuda sin que entre plata: también sale del saldo.
    cobroDe(sesionRealizadaDe($this->paciente, 10000), null, 10000, 'condonado');

    expect(($this->saldo)($this->paciente))->toBe(0);
});

it('un cobro parcial deja pendiente el resto del valor', function () {
    // Cobré una tajada (7.000); el resto de la deuda (3.000) sigue, tenga bloque o no.
    $sesion = sesionRealizadaDe($this->paciente, 10000);
    cobroDe($sesion, null, 7000, 'cobrado');

    expect(($this->saldo)($this->paciente))->toBe(3000);
});

/*
|--------------------------------------------------------------------------
| Split paciente/institución (D-034): el paciente es el ancla
|--------------------------------------------------------------------------
|
| pendienteInstitucion = tajadas ya derivadas a una institución y aún no cobradas.
| deudaPaciente = todo el resto, incluida la deuda SIN ASIGNAR (el pagador final es el
| paciente hasta que una tajada se derive). Invariante: deuda + pendiente == saldo.
|
*/

it('la deuda sin asignar cae del lado del paciente', function () {
    // Sesión de 20.000 con una sola decisión: 12.000 los pone la obra social. Los 8.000
    // restantes no tienen bloque todavía → los debe el paciente.
    $os = financiadorDe($this->paciente);
    $sesion = sesionRealizadaDe($this->paciente, 20000);
    cobroDe($sesion, $os->id, 12000, 'pendiente');

    expect(($this->saldo)($this->paciente))->toBe(20000)
        ->and(($this->pendiente)($this->paciente))->toBe(12000)
        ->and(($this->deuda)($this->paciente))->toBe(8000);
});

it('un bloque pendiente a una institucion cuenta como pendiente institucional', function () {
    // Prepaga con copago: 3.000 al paciente, 7.000 a la institución, ambos pendientes.
    $prepaga = financiadorDe($this->paciente);
    $sesion = sesionRealizadaDe($this->paciente, 10000);
    cobroDe($sesion, null, 3000, 'pendiente');
    cobroDe($sesion, $prepaga->id, 7000, 'pendiente');

    expect(($this->deuda)($this->paciente))->toBe(3000)
        ->and(($this->pendiente)($this->paciente))->toBe(7000);
});

it('un bloque institucional cobrado deja de estar pendiente', function () {
    $os = financiadorDe($this->paciente);
    cobroDe(sesionRealizadaDe($this->paciente, 10000), $os->id, 10000, 'cobrado');

    expect(($this->pendiente)($this->paciente))->toBe(0)
        ->and(($this->saldo)($this->paciente))->toBe(0);
});

it('la deuda del paciente y el pendiente institucional suman el saldo total', function () {
    $institucion = financiadorDe($this->paciente);

    // s1: totalmente imputada — 3.000 paciente pendiente + 7.000 institución pendiente.
    $s1 = sesionRealizadaDe($this->paciente, 10000);
    cobroDe($s1, null, 3000, 'pendiente');
    cobroDe($s1, $institucion->id, 7000, 'pendiente');

    // s2: sin ningún bloque — 5.000 sin asignar (los debe el paciente).
    sesionRealizadaDe($this->paciente, 5000);

    // s3: cobrada entera por el paciente — no cuenta en el saldo.
    $s3 = sesionRealizadaDe($this->paciente, 8000);
    cobroDe($s3, null, 8000, 'cobrado');

    $deuda = ($this->deuda)($this->paciente);
    $pendiente = ($this->pendiente)($this->paciente);
    $saldo = ($this->saldo)($this->paciente);

    // paciente: 3.000 (s1) + 5.000 sin asignar (s2) = 8.000 ; institución: 7.000 ; total 15.000
    expect($deuda)->toBe(8000)
        ->and($pendiente)->toBe(7000)
        ->and($deuda + $pendiente)->toBe($saldo)
        ->and($saldo)->toBe(15000);
});
