<?php

use App\Actions\Sesiones\ActualizarSesionAction;
use App\Models\Paciente;
use App\Models\Pago;
use App\Models\Profesional;
use App\Models\RegistroAuditoria;
use App\Models\Sesion;
use App\Models\User;
use App\Services\CuentaCorriente;

/*
|--------------------------------------------------------------------------
| Transicion / correccion / borrado de una sesion existente (D-018 Bloque C)
|--------------------------------------------------------------------------
|
| El Action es la via unica para mutar una sesion ya cargada. Toca la plata de
| lleno: transicionar o corregir una sesion que genera saldo mueve la cuenta
| corriente del paciente (axioma 6). Cada caso se prueba contra el saldo real
| ({@see CuentaCorriente::saldo()}), no contra un numero suelto, y contra el
| rastro de auditoria que deja (D-013). Se cubre tambien el caso feo: cancelar
| deja los pagos como saldo a favor, y borrar con pagos se bloquea.
|
*/

beforeEach(function () {
    $this->profesional = Profesional::factory()->create();
    $this->actingAs(User::factory()->create(['profesional_id' => $this->profesional->id]));
    $this->action = new ActualizarSesionAction;
    $this->saldo = fn (Paciente $p) => (new CuentaCorriente)->saldo($p);
});

it('programada a realizada congela el arancel y sube el saldo del paciente', function () {
    $paciente = Paciente::factory()->create(['profesional_id' => $this->profesional->id, 'arancel' => 27000]);
    $sesion = Sesion::factory()->programada()->for($paciente)->create(['profesional_id' => $this->profesional->id]);

    expect(($this->saldo)($paciente))->toBe(0);

    $this->action->cambiarEstado($sesion, 'realizada');

    expect($sesion->fresh()->valor_snapshot)->toBe(27000)
        ->and($sesion->fresh()->generaSaldo())->toBeTrue()
        ->and(($this->saldo)($paciente))->toBe(27000);
});

it('realizada a cancelada libera el saldo y deja el valor_snapshot inerte', function () {
    $paciente = Paciente::factory()->create(['profesional_id' => $this->profesional->id]);
    $sesion = Sesion::factory()->conEstado('realizada', 30000)->for($paciente)->create(['profesional_id' => $this->profesional->id]);

    expect(($this->saldo)($paciente))->toBe(30000);

    $this->action->cambiarEstado($sesion, 'cancelada');

    // El valor congelado NO se borra: queda inerte (generaSaldo lo excluye por estado).
    expect($sesion->fresh()->valor_snapshot)->toBe(30000)
        ->and($sesion->fresh()->generaSaldo())->toBeFalse()
        ->and(($this->saldo)($paciente))->toBe(0);
});

it('una sesion cancelada con un pago deja al paciente a favor', function () {
    $paciente = Paciente::factory()->create(['profesional_id' => $this->profesional->id]);
    $sesion = Sesion::factory()->conEstado('realizada', 30000)->for($paciente)->create(['profesional_id' => $this->profesional->id]);
    Pago::factory()->for($paciente)->create([
        'profesional_id' => $this->profesional->id,
        'sesion_id' => $sesion->id,
        'monto' => 30000,
    ]);

    expect(($this->saldo)($paciente))->toBe(0);

    $this->action->cambiarEstado($sesion, 'cancelada');

    // La sesion deja de deber, pero el pago sigue contando: el paciente queda a favor.
    expect(($this->saldo)($paciente))->toBe(-30000);
});

it('un cancel y despues realizar respeta el valor_snapshot ya congelado', function () {
    $paciente = Paciente::factory()->create(['profesional_id' => $this->profesional->id, 'arancel' => 27000]);
    $sesion = Sesion::factory()->conEstado('realizada', 30000)->for($paciente)->create(['profesional_id' => $this->profesional->id]);

    $this->action->cambiarEstado($sesion, 'cancelada');
    $this->action->cambiarEstado($sesion, 'realizada');

    // No repisa con el arancel (27000): el numero original congelado (30000) manda.
    expect($sesion->fresh()->valor_snapshot)->toBe(30000)
        ->and(($this->saldo)($paciente))->toBe(30000);
});

it('corregir el valor_snapshot mueve el saldo y queda auditado', function () {
    $paciente = Paciente::factory()->create(['profesional_id' => $this->profesional->id]);
    $sesion = Sesion::factory()->conEstado('realizada', 30000)->for($paciente)->create(['profesional_id' => $this->profesional->id]);

    expect(($this->saldo)($paciente))->toBe(30000);

    $this->action->corregirValor($sesion, 25000);

    expect($sesion->fresh()->valor_snapshot)->toBe(25000)
        ->and(($this->saldo)($paciente))->toBe(25000);

    $registro = RegistroAuditoria::where('campo', 'valor_snapshot')->sole();
    expect($registro->valor_anterior)->toBe('30000')
        ->and($registro->valor_nuevo)->toBe('25000')
        ->and($registro->auditable_id)->toBe($sesion->id)
        ->and($registro->auditable_type)->toBe($sesion->getMorphClass());
});

it('audita el cambio de estado', function () {
    $paciente = Paciente::factory()->create(['profesional_id' => $this->profesional->id, 'arancel' => 27000]);
    $sesion = Sesion::factory()->programada()->for($paciente)->create(['profesional_id' => $this->profesional->id]);

    $this->action->cambiarEstado($sesion, 'realizada');

    $registro = RegistroAuditoria::where('campo', 'estado')->sole();
    expect($registro->valor_anterior)->toBe('programada')
        ->and($registro->valor_nuevo)->toBe('realizada')
        ->and($registro->auditable_id)->toBe($sesion->id)
        ->and($registro->auditable_type)->toBe($sesion->getMorphClass())
        ->and($registro->profesional_id)->toBe($this->profesional->id);
});

it('borrar una sesion con pagos se bloquea', function () {
    $paciente = Paciente::factory()->create(['profesional_id' => $this->profesional->id]);
    $sesion = Sesion::factory()->conEstado('realizada', 30000)->for($paciente)->create(['profesional_id' => $this->profesional->id]);
    Pago::factory()->for($paciente)->create([
        'profesional_id' => $this->profesional->id,
        'sesion_id' => $sesion->id,
        'monto' => 30000,
    ]);

    expect(fn () => $this->action->borrar($sesion))
        ->toThrow(RuntimeException::class, 'pagos asociados');

    // No se orfano plata: la sesion sigue existiendo.
    expect(Sesion::whereKey($sesion->id)->exists())->toBeTrue();
});

it('borrar una sesion sin pagos la elimina', function () {
    $paciente = Paciente::factory()->create(['profesional_id' => $this->profesional->id]);
    $sesion = Sesion::factory()->programada()->for($paciente)->create(['profesional_id' => $this->profesional->id]);

    $this->action->borrar($sesion);

    expect(Sesion::whereKey($sesion->id)->exists())->toBeFalse();
});
