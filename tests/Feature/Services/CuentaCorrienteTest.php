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
| saldo = Σ valor_snapshot de sesiones que generan saldo (realizada/recuperada)
|       − Σ monto de todos los pagos (con o sin sesion imputada).
|
| La plata es sagrada: se prueba el caso feliz y el feo (anticipo sin sesion,
| pago parcial que no salda, dos parciales que si saldan). Todo sin Livewire.
|
*/

beforeEach(function () {
    $this->saldo = fn (Paciente $p) => app(CuentaCorriente::class)->saldo($p);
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

it('un paciente sin sesiones ni pagos tiene saldo 0', function () {
    expect(($this->saldo)($this->paciente))->toBe(0);
});

it('las sesiones realizada y recuperada suman a la deuda', function () {
    sesionDe($this->paciente, 'realizada', 10000);
    sesionDe($this->paciente, 'recuperada', 5000);

    expect(($this->saldo)($this->paciente))->toBe(15000);
});

it('las sesiones programada, cancelada y reprogramada no suman deuda', function () {
    sesionDe($this->paciente, 'programada', null);
    sesionDe($this->paciente, 'cancelada', null);
    sesionDe($this->paciente, 'reprogramada', null);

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
