<?php

use App\Models\Paciente;
use App\Models\Pago;
use App\Models\Sesion;
use App\Services\CuentaCorriente;

/*
|--------------------------------------------------------------------------
| Calculo de saldo del paciente (axiomas 2 y 6, D-014)
|--------------------------------------------------------------------------
|
| saldo = Σ valor_snapshot de sesiones que generan saldo (realizada)
|       − Σ monto de todos los pagos (con o sin sesion imputada).
|
| La plata es sagrada: se prueba el caso feliz y el feo (anticipo sin sesion,
| pago parcial que no salda, dos parciales que si saldan). Todo sin Livewire.
|
*/

beforeEach(function () {
    $this->saldo = fn (Paciente $p) => app(CuentaCorriente::class)->saldo($p);
    $this->deuda = fn (Paciente $p) => app(CuentaCorriente::class)->deudaPaciente($p);
    $this->pendiente = fn (Paciente $p) => app(CuentaCorriente::class)->pendienteInstitucion($p);
    $this->paciente = Paciente::factory()->create();
});

/**
 * Crea una sesion del paciente del test con estado y valor congelado explicitos,
 * respetando su profesional_id (el circuito chico: un solo deudor, el paciente).
 */
function sesionDe(Paciente $paciente, string $estado, ?int $valor): Sesion
{
    return Sesion::factory()->conEstado($estado, $valor)->create([
        'paciente_id' => $paciente->id,
        'profesional_id' => $paciente->profesional_id,
    ]);
}

/**
 * Registra un pago del paciente del test, opcionalmente imputado a una sesion.
 * Origen 'paciente' por default (la plata la puso el propio paciente).
 */
function pagoDe(Paciente $paciente, int $monto, ?Sesion $sesion = null): Pago
{
    return Pago::factory()->create([
        'paciente_id' => $paciente->id,
        'profesional_id' => $paciente->profesional_id,
        'sesion_id' => $sesion?->id,
        'monto' => $monto,
    ]);
}

/**
 * Una sesion realizada con la parte del paciente ya congelada (D-023), para probar el
 * split sin pasar por el congelamiento (eso se prueba aparte, en Sesion/PacienteTest).
 */
function sesionConSplit(Paciente $paciente, int $valor, int $copago): Sesion
{
    return Sesion::factory()->conEstado('realizada', $valor)->create([
        'paciente_id' => $paciente->id,
        'profesional_id' => $paciente->profesional_id,
        'copago_snapshot' => $copago,
    ]);
}

/**
 * Un pago que vino de una institucion (origen 'financiador'): baja el pendiente
 * institucional, no la deuda del paciente.
 */
function pagoInstitucionDe(Paciente $paciente, int $monto, ?Sesion $sesion = null): Pago
{
    return Pago::factory()->deInstitucion()->create([
        'paciente_id' => $paciente->id,
        'profesional_id' => $paciente->profesional_id,
        'sesion_id' => $sesion?->id,
        'monto' => $monto,
    ]);
}

it('un paciente sin sesiones ni pagos tiene saldo 0', function () {
    expect(($this->saldo)($this->paciente))->toBe(0);
});

it('las sesiones realizada suman a la deuda', function () {
    sesionDe($this->paciente, 'realizada', 10000);
    sesionDe($this->paciente, 'realizada', 5000);

    expect(($this->saldo)($this->paciente))->toBe(15000);
});

it('las sesiones programada, cancelada y ausente no suman deuda', function () {
    sesionDe($this->paciente, 'programada', null);
    sesionDe($this->paciente, 'cancelada', null);
    sesionDe($this->paciente, 'ausente', null);

    expect(($this->saldo)($this->paciente))->toBe(0);
});

it('un pago imputado a una sesion salda su deuda', function () {
    $sesion = sesionDe($this->paciente, 'realizada', 10000);
    pagoDe($this->paciente, 10000, $sesion);

    expect(($this->saldo)($this->paciente))->toBe(0);
});

it('un pago sin sesion (anticipo) resta del saldo igual', function () {
    sesionDe($this->paciente, 'realizada', 10000);
    pagoDe($this->paciente, 4000); // anticipo, sin sesion_id

    expect(($this->saldo)($this->paciente))->toBe(6000);
});

it('un pago sin ninguna sesion deja saldo a favor (negativo)', function () {
    pagoDe($this->paciente, 4000); // anticipo puro

    expect(($this->saldo)($this->paciente))->toBe(-4000);
});

it('un pago parcial no salda la sesion completa', function () {
    $sesion = sesionDe($this->paciente, 'realizada', 10000);
    pagoDe($this->paciente, 7000, $sesion);

    expect(($this->saldo)($this->paciente))->toBe(3000);
});

it('dos pagos parciales que suman el total saldan la sesion', function () {
    $sesion = sesionDe($this->paciente, 'realizada', 10000);
    pagoDe($this->paciente, 7000, $sesion);
    pagoDe($this->paciente, 3000, $sesion);

    expect(($this->saldo)($this->paciente))->toBe(0);
});

/*
|--------------------------------------------------------------------------
| Split paciente/institución (D-023): deudaPaciente y pendienteInstitucion
|--------------------------------------------------------------------------
|
| El saldo total no cambia, pero se corta en dos: lo que me debe el propio
| paciente y lo pendiente de sus instituciones. La parte del paciente sale de
| copago_snapshot (con fallback "paga todo"); el origen del pago decide de qué
| lado descuenta. Invariante: deudaPaciente + pendienteInstitucion == saldo.
|
*/

it('para un particular toda la deuda es del paciente y no hay pendiente institucional', function () {
    sesionDe($this->paciente, 'realizada', 10000); // copago_snapshot null => paga todo

    expect(($this->deuda)($this->paciente))->toBe(10000)
        ->and(($this->pendiente)($this->paciente))->toBe(0);
});

it('para un prepaga la deuda del paciente es el copago y el resto queda pendiente de la institucion', function () {
    sesionConSplit($this->paciente, 10000, 3000); // copago 3000, resto 7000

    expect(($this->deuda)($this->paciente))->toBe(3000)
        ->and(($this->pendiente)($this->paciente))->toBe(7000);
});

it('para una obra social todo queda pendiente de la institucion y el paciente no debe nada', function () {
    sesionConSplit($this->paciente, 10000, 0);

    expect(($this->deuda)($this->paciente))->toBe(0)
        ->and(($this->pendiente)($this->paciente))->toBe(10000);
});

it('un pago del paciente baja su deuda pero no el pendiente de la institucion', function () {
    sesionConSplit($this->paciente, 10000, 3000);
    pagoDe($this->paciente, 3000); // origen paciente por default

    expect(($this->deuda)($this->paciente))->toBe(0)
        ->and(($this->pendiente)($this->paciente))->toBe(7000);
});

it('un pago de la institucion baja el pendiente pero no la deuda del paciente', function () {
    sesionConSplit($this->paciente, 10000, 3000);
    pagoInstitucionDe($this->paciente, 7000);

    expect(($this->deuda)($this->paciente))->toBe(3000)
        ->and(($this->pendiente)($this->paciente))->toBe(0);
});

it('la deuda del paciente y el pendiente de institucion suman el saldo total', function () {
    sesionConSplit($this->paciente, 10000, 3000);  // 3000 paciente + 7000 institucion
    sesionDe($this->paciente, 'realizada', 5000);  // fallback "paga todo": 5000 paciente
    pagoDe($this->paciente, 1000);                 // baja la deuda del paciente
    pagoInstitucionDe($this->paciente, 2000);      // baja el pendiente institucional

    $deuda = ($this->deuda)($this->paciente);
    $pendiente = ($this->pendiente)($this->paciente);
    $saldo = ($this->saldo)($this->paciente);

    // paciente: 3000+5000-1000 = 7000 ; institucion: 7000-2000 = 5000 ; total 12000
    expect($deuda)->toBe(7000)
        ->and($pendiente)->toBe(5000)
        ->and($deuda + $pendiente)->toBe($saldo)
        ->and($saldo)->toBe(12000);
});
