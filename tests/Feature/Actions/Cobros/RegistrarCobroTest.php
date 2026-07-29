<?php

use App\Actions\Cobros\RegistrarCobro;
use App\Models\Cobro;
use App\Models\Paciente;
use App\Models\Profesional;
use App\Models\RegistroAuditoria;
use App\Models\Sesion;
use App\Models\User;
use App\Services\CuentaCorriente;

/*
|--------------------------------------------------------------------------
| Mover el estado de un cobro (D-029, Etapa 3)
|--------------------------------------------------------------------------
|
| RegistrarCobro es la via unica por la que entra (o se da de baja) la plata de un cobro.
| Toca el saldo de lleno: saldo = Σ cobros 'pendiente', asi que cobrar/condonar lo bajan y
| revertir lo vuelve a subir. Todo cambio de estado se audita (decision del usuario, Etapa 3).
| Se prueba contra el saldo real ({@see CuentaCorriente::saldo()}) y contra el rastro.
|
*/

beforeEach(function () {
    $this->profesional = Profesional::factory()->create();
    $this->actingAs(User::factory()->create(['profesional_id' => $this->profesional->id]));
    $this->action = new RegistrarCobro;
    $this->saldo = fn (Paciente $p) => app(CuentaCorriente::class)->saldo($p);
});

/**
 * Un cobro 'pendiente' colgado de una sesion realizada del paciente del test, a cargo del
 * propio paciente (financiador_id null).
 */
function cobroPendienteDe(Paciente $paciente, int $monto): Cobro
{
    $sesion = Sesion::factory()->conEstado('realizada', $monto)->create([
        'paciente_id' => $paciente->id,
        'profesional_id' => $paciente->profesional_id,
    ]);

    return Cobro::factory()->create([
        'sesion_id' => $sesion->id,
        'profesional_id' => $paciente->profesional_id,
        'financiador_id' => null,
        'monto' => $monto,
        'estado' => 'pendiente',
    ]);
}

it('cobrar un bloque baja el saldo y queda auditado', function () {
    $paciente = Paciente::factory()->create(['profesional_id' => $this->profesional->id]);
    $cobro = cobroPendienteDe($paciente, 30000);

    expect(($this->saldo)($paciente))->toBe(30000);

    $this->action->cobrar($cobro, 'efectivo', '2026-07-20');

    expect($cobro->fresh()->estado)->toBe('cobrado')
        ->and($cobro->fresh()->medio_pago)->toBe('efectivo')
        ->and($cobro->fresh()->fecha_cobro->format('Y-m-d'))->toBe('2026-07-20')
        ->and(($this->saldo)($paciente))->toBe(0);

    $registro = RegistroAuditoria::where('campo', 'estado')->sole();
    expect($registro->valor_anterior)->toBe('pendiente')
        ->and($registro->valor_nuevo)->toBe('cobrado')
        ->and($registro->auditable_id)->toBe($cobro->id)
        ->and($registro->auditable_type)->toBe($cobro->getMorphClass())
        ->and($registro->profesional_id)->toBe($this->profesional->id);
});

it('condonar un bloque baja el saldo y queda auditado', function () {
    $paciente = Paciente::factory()->create(['profesional_id' => $this->profesional->id]);
    $cobro = cobroPendienteDe($paciente, 30000);

    $this->action->condonar($cobro);

    expect($cobro->fresh()->estado)->toBe('condonado')
        ->and($cobro->fresh()->medio_pago)->toBeNull()
        ->and($cobro->fresh()->fecha_cobro)->toBeNull()
        // Baja de la deuda sin plata que entre: ya no suma al saldo.
        ->and(($this->saldo)($paciente))->toBe(0);

    $registro = RegistroAuditoria::where('campo', 'estado')->sole();
    expect($registro->valor_anterior)->toBe('pendiente')
        ->and($registro->valor_nuevo)->toBe('condonado');
});

it('revertir un cobro devuelve el bloque a pendiente y sube el saldo', function () {
    $paciente = Paciente::factory()->create(['profesional_id' => $this->profesional->id]);
    $cobro = cobroPendienteDe($paciente, 30000);

    // Se marco cobrado por error; el saldo bajo a 0.
    $this->action->cobrar($cobro, 'transferencia', '2026-07-20');
    expect(($this->saldo)($paciente))->toBe(0);

    $this->action->revertir($cobro);

    expect($cobro->fresh()->estado)->toBe('pendiente')
        ->and($cobro->fresh()->medio_pago)->toBeNull()
        ->and($cobro->fresh()->fecha_cobro)->toBeNull()
        // Vuelve a deber lo que ese bloque tapaba.
        ->and(($this->saldo)($paciente))->toBe(30000);

    // Dos movimientos asentados: pendiente→cobrado y cobrado→pendiente.
    expect(RegistroAuditoria::where('campo', 'estado')->count())->toBe(2);
    $ultimo = RegistroAuditoria::where('campo', 'estado')->latest('id')->first();
    expect($ultimo->valor_anterior)->toBe('cobrado')
        ->and($ultimo->valor_nuevo)->toBe('pendiente');
});
