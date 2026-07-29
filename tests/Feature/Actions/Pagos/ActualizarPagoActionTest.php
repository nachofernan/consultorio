<?php

use App\Actions\Pagos\ActualizarPagoAction;
use App\Models\Paciente;
use App\Models\Pago;
use App\Models\Profesional;
use App\Models\RegistroAuditoria;
use App\Models\Sesion;
use App\Models\User;
use App\Services\CuentaCorriente;

/*
|--------------------------------------------------------------------------
| Correccion / borrado de un pago existente (D-022)
|--------------------------------------------------------------------------
|
| El Action es la via unica para mutar un pago ya cargado. Toca la plata de
| lleno: el monto es el "haber" de la cuenta corriente, asi que corregirlo o
| borrarlo mueve el saldo del paciente (axioma 2). Cada caso se prueba contra el
| saldo real ({@see CuentaCorriente::saldo()}) y contra el rastro de auditoria.
| Solo el monto se audita: fecha/medio/observaciones son datos del recibo.
|
*/

beforeEach(function () {
    $this->profesional = Profesional::factory()->create();
    $this->actingAs(User::factory()->create(['profesional_id' => $this->profesional->id]));
    $this->action = new ActualizarPagoAction;
    $this->saldo = fn (Paciente $p) => (new CuentaCorriente)->saldo($p);
});

it('corregir el monto mueve el saldo y queda auditado', function () {
    $paciente = Paciente::factory()->create(['profesional_id' => $this->profesional->id]);
    $sesion = Sesion::factory()->conEstado('realizada', 30000)->for($paciente)->create(['profesional_id' => $this->profesional->id]);
    // Se cargo un cero de mas: 50000 en vez de 5000.
    $pago = Pago::factory()->for($paciente)->create([
        'profesional_id' => $this->profesional->id,
        'sesion_id' => $sesion->id,
        'monto' => 50000,
        'fecha' => '2026-07-20',
        'medio_pago' => 'efectivo',
    ]);

    expect(($this->saldo)($paciente))->toBe(-20000);

    $this->action->corregir($pago, 5000, '2026-07-20', 'efectivo', 'paciente', null);

    expect($pago->fresh()->monto)->toBe(5000)
        ->and(($this->saldo)($paciente))->toBe(25000);

    $registro = RegistroAuditoria::where('campo', 'monto')->sole();
    expect($registro->valor_anterior)->toBe('50000')
        ->and($registro->valor_nuevo)->toBe('5000')
        ->and($registro->auditable_id)->toBe($pago->id)
        ->and($registro->auditable_type)->toBe($pago->getMorphClass())
        ->and($registro->profesional_id)->toBe($this->profesional->id);
})->skip('IN-BETWEEN D-029 (Etapa 2->3): la UI de pagos escribe a `pagos`, que ya no mueve el '
    .'saldo (el saldo se deriva de los cobros). Se rehace sobre cobros en la Etapa 3.');

it('corregir sin tocar el monto no audita', function () {
    $paciente = Paciente::factory()->create(['profesional_id' => $this->profesional->id]);
    $pago = Pago::factory()->for($paciente)->create([
        'profesional_id' => $this->profesional->id,
        'monto' => 5000,
        'fecha' => '2026-07-20',
        'medio_pago' => 'efectivo',
    ]);

    // Solo se arregla la fecha y el medio: no es una decision de cobranza.
    $this->action->corregir($pago, 5000, '2026-07-22', 'transferencia', 'paciente', 'anotado tarde');

    expect($pago->fresh()->fecha->format('Y-m-d'))->toBe('2026-07-22')
        ->and($pago->fresh()->medio_pago)->toBe('transferencia')
        ->and($pago->fresh()->observaciones)->toBe('anotado tarde');
    // El monto no cambio: la tabla de auditoria queda vacia.
    expect(RegistroAuditoria::query()->count())->toBe(0);
});

it('corregir el origen mueve el corte sin auditar', function () {
    $cuenta = new CuentaCorriente;
    $paciente = Paciente::factory()->create(['profesional_id' => $this->profesional->id]);
    // Un anticipo cargado como del paciente: se registro mal, en realidad lo cubrio la OS.
    $pago = Pago::factory()->for($paciente)->create([
        'profesional_id' => $this->profesional->id,
        'monto' => 10000,
        'origen' => 'paciente',
    ]);

    expect($cuenta->deudaPaciente($paciente))->toBe(-10000)
        ->and($cuenta->pendienteInstitucion($paciente))->toBe(0);

    $this->action->corregir($pago, 10000, $pago->fecha->format('Y-m-d'), $pago->medio_pago, 'financiador', null);

    expect($pago->fresh()->origen)->toBe('financiador')
        // El corte se movio de lado; el saldo total no se toco.
        ->and($cuenta->deudaPaciente($paciente))->toBe(0)
        ->and($cuenta->pendienteInstitucion($paciente))->toBe(-10000)
        ->and($cuenta->saldo($paciente))->toBe(-10000);
    // El origen es dato de recibo: reparte el corte, no deja rastro.
    expect(RegistroAuditoria::query()->count())->toBe(0);
})->skip('IN-BETWEEN D-029 (Etapa 2->3): la UI de pagos escribe a `pagos`, que ya no mueve el '
    .'saldo (el saldo se deriva de los cobros). Se rehace sobre cobros en la Etapa 3.');

it('borrar un pago lo elimina y el paciente vuelve a deber', function () {
    $paciente = Paciente::factory()->create(['profesional_id' => $this->profesional->id]);
    $sesion = Sesion::factory()->conEstado('realizada', 30000)->for($paciente)->create(['profesional_id' => $this->profesional->id]);
    // El mismo cobro cargado dos veces: la sesion figura pagada de mas.
    $pago = Pago::factory()->for($paciente)->create([
        'profesional_id' => $this->profesional->id,
        'sesion_id' => $sesion->id,
        'monto' => 30000,
    ]);
    $duplicado = Pago::factory()->for($paciente)->create([
        'profesional_id' => $this->profesional->id,
        'sesion_id' => $sesion->id,
        'monto' => 30000,
    ]);

    expect(($this->saldo)($paciente))->toBe(-30000);

    $this->action->borrar($duplicado);

    expect(Pago::whereKey($duplicado->id)->exists())->toBeFalse()
        ->and(Pago::whereKey($pago->id)->exists())->toBeTrue()
        // Con un solo pago de 30000 sobre una sesion de 30000, el paciente queda al dia.
        ->and(($this->saldo)($paciente))->toBe(0);

    // Borrar no deja rastro: la fila se fue entera.
    expect(RegistroAuditoria::query()->count())->toBe(0);
})->skip('IN-BETWEEN D-029 (Etapa 2->3): la UI de pagos escribe a `pagos`, que ya no mueve el '
    .'saldo (el saldo se deriva de los cobros). Se rehace sobre cobros en la Etapa 3.');
