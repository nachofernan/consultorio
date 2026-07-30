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

/**
 * Una sesion realizada del paciente del test, sin ningun cobro todavia (la deuda entera sin
 * asignar): el punto de partida del alta manual de bloques.
 */
function sesionRealizadaParaCobro(Paciente $paciente, int $valor): Sesion
{
    return Sesion::factory()->conEstado('realizada', $valor)->create([
        'paciente_id' => $paciente->id,
        'profesional_id' => $paciente->profesional_id,
    ]);
}

it('crear un bloque pendiente no mueve el saldo', function () {
    $paciente = Paciente::factory()->create(['profesional_id' => $this->profesional->id]);
    $sesion = sesionRealizadaParaCobro($paciente, 20000);

    // La sesion ya debe su valor entero antes de cualquier bloque (deuda sin asignar).
    expect(($this->saldo)($paciente))->toBe(20000);

    $cobro = $this->action->crear($sesion, 8000, null, 'pendiente');

    expect($cobro->estado)->toBe('pendiente')
        ->and($cobro->sesion_id)->toBe($sesion->id)
        ->and($cobro->profesional_id)->toBe($this->profesional->id)
        ->and($cobro->medio_pago)->toBeNull()
        ->and($cobro->fecha_cobro)->toBeNull()
        // Un bloque pendiente no resuelve nada: la deuda sigue siendo la misma.
        ->and(($this->saldo)($paciente))->toBe(20000);
});

it('crear un bloque cobrado baja el saldo y guarda medio y fecha', function () {
    $paciente = Paciente::factory()->create(['profesional_id' => $this->profesional->id]);
    $sesion = sesionRealizadaParaCobro($paciente, 20000);

    $cobro = $this->action->crear($sesion, 20000, null, 'cobrado', 'efectivo', '2026-07-25');

    expect($cobro->estado)->toBe('cobrado')
        ->and($cobro->medio_pago)->toBe('efectivo')
        ->and($cobro->fecha_cobro->format('Y-m-d'))->toBe('2026-07-25')
        // Entro la plata en el acto: baja el saldo por su monto.
        ->and(($this->saldo)($paciente))->toBe(0);
});

it('crear un bloque permite pasarse del valor de la sesion', function () {
    $paciente = Paciente::factory()->create(['profesional_id' => $this->profesional->id]);
    $sesion = sesionRealizadaParaCobro($paciente, 20000);

    // Monto libre: imputar 21000 a una sesion de 20000 esta permitido (el borde avisa, no bloquea).
    // El Action no rechaza el exceso; que hacer con el saldo resultante (que hoy no deberia ser
    // negativo) es una decision de dominio aparte, no del alta.
    $cobro = $this->action->crear($sesion, 21000, null, 'cobrado', 'efectivo', '2026-07-25');

    expect($cobro->monto)->toBe(21000)
        ->and($cobro->estado)->toBe('cobrado');
});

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

it('editar el monto de un bloque mueve el saldo sin auditar estado', function () {
    $paciente = Paciente::factory()->create(['profesional_id' => $this->profesional->id]);
    $sesion = sesionRealizadaParaCobro($paciente, 30000);
    $cobro = $this->action->crear($sesion, 30000, null, 'cobrado', 'efectivo', '2026-07-20');

    // Se cobro 30000 sobre una deuda de 30000: al dia.
    expect(($this->saldo)($paciente))->toBe(0);

    // Correccion: en realidad habian entrado 25000. El bloque sigue 'cobrado', solo cambia el monto.
    $this->action->actualizar($cobro, 25000, null, 'cobrado', 'efectivo', '2026-07-20');

    expect($cobro->fresh()->monto)->toBe(25000)
        // Ahora tapa 5000 menos: la deuda vuelve a subir por esa diferencia.
        ->and(($this->saldo)($paciente))->toBe(5000)
        // El estado no cambio: no es un movimiento del libro de caja, no se audita.
        ->and(RegistroAuditoria::where('campo', 'estado')->count())->toBe(0);
});

it('editar un bloque de pendiente a cobrado baja el saldo y audita el estado', function () {
    $paciente = Paciente::factory()->create(['profesional_id' => $this->profesional->id]);
    $cobro = cobroPendienteDe($paciente, 20000);

    expect(($this->saldo)($paciente))->toBe(20000);

    $this->action->actualizar($cobro, 20000, null, 'cobrado', 'transferencia', '2026-07-22');

    expect($cobro->fresh()->estado)->toBe('cobrado')
        ->and($cobro->fresh()->medio_pago)->toBe('transferencia')
        ->and($cobro->fresh()->fecha_cobro->format('Y-m-d'))->toBe('2026-07-22')
        ->and(($this->saldo)($paciente))->toBe(0);

    $registro = RegistroAuditoria::where('campo', 'estado')->sole();
    expect($registro->valor_anterior)->toBe('pendiente')
        ->and($registro->valor_nuevo)->toBe('cobrado');
});

it('editar un bloque a condonado limpia medio y fecha', function () {
    $paciente = Paciente::factory()->create(['profesional_id' => $this->profesional->id]);
    $cobro = cobroPendienteDe($paciente, 20000);
    $this->action->cobrar($cobro, 'efectivo', '2026-07-20');

    // Se decide condonarlo: el estado pasa a 'condonado' y medio/fecha se limpian.
    $this->action->actualizar($cobro, 20000, null, 'condonado', 'efectivo', '2026-07-20');

    expect($cobro->fresh()->estado)->toBe('condonado')
        ->and($cobro->fresh()->medio_pago)->toBeNull()
        ->and($cobro->fresh()->fecha_cobro)->toBeNull()
        // Cobrado y condonado bajan igual: sigue en 0.
        ->and(($this->saldo)($paciente))->toBe(0);
});

it('eliminar un bloque cobrado sube el saldo: el monto vuelve a sin asignar', function () {
    $paciente = Paciente::factory()->create(['profesional_id' => $this->profesional->id]);
    $sesion = sesionRealizadaParaCobro($paciente, 30000);
    $cobro = $this->action->crear($sesion, 30000, null, 'cobrado', 'efectivo', '2026-07-20');

    // El bloque tapaba toda la deuda: al dia.
    expect(($this->saldo)($paciente))->toBe(0);

    $this->action->eliminar($cobro);

    // Borrado el bloque, esos 30000 vuelven a estar sin asignar: la sesion los sigue debiendo.
    expect(Cobro::find($cobro->id))->toBeNull()
        ->and(($this->saldo)($paciente))->toBe(30000);
});

it('eliminar un bloque pendiente no mueve el saldo', function () {
    $paciente = Paciente::factory()->create(['profesional_id' => $this->profesional->id]);
    $cobro = cobroPendienteDe($paciente, 20000);

    // Un pendiente no tapaba nada: la deuda ya era el valor entero.
    expect(($this->saldo)($paciente))->toBe(20000);

    $this->action->eliminar($cobro);

    expect(Cobro::find($cobro->id))->toBeNull()
        ->and(($this->saldo)($paciente))->toBe(20000);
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
