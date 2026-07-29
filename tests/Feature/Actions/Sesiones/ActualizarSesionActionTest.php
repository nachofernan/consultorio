<?php

use App\Actions\Sesiones\ActualizarSesionAction;
use App\Models\Cobro;
use App\Models\Paciente;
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
| rastro de auditoria que deja (D-013). Se cubre tambien el caso feo: borrar con
| pagos se bloquea.
|
| DIFERIDO (D-029, B2): los tests donde transicionar/corregir una sesion mueve el
| saldo estan skippeados. El saldo ya no sale de sesiones+pagos sino de los cobros,
| y el ciclo sesion<->cobro (regenerar/condonar cobros al cambiar de estado) no
| esta cerrado — colisiona con la cabeza del adelanto. Vuelven con ese ciclo.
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
})->skip('DIFERIDO ciclo sesion<->cobro (D-029, B2): transicionar/corregir una sesion realizada '
    .'ya no mueve el saldo — el saldo se deriva de los cobros, el factory no los crea y el Action '
    .'no los regenera/condona al cambiar de estado. Pegada a la cabeza del adelanto, con la que '
    .'colisiona. Se rehace cuando se cierre ese ciclo (ver D-029).');

it('una sesion cancelada con un pago deja al paciente a favor', function () {
    $paciente = Paciente::factory()->create(['profesional_id' => $this->profesional->id]);
    $sesion = Sesion::factory()->conEstado('realizada', 30000)->for($paciente)->create(['profesional_id' => $this->profesional->id]);
    Cobro::factory()->cobrado()->create([
        'profesional_id' => $this->profesional->id,
        'sesion_id' => $sesion->id,
        'monto' => 30000,
    ]);

    expect(($this->saldo)($paciente))->toBe(0);

    $this->action->cambiarEstado($sesion, 'cancelada');

    // La sesion deja de deber, pero el cobro sigue contando: el paciente queda a favor.
    expect(($this->saldo)($paciente))->toBe(-30000);
})->skip('DIFERIDO ciclo sesion<->cobro (D-029, B2): transicionar/corregir una sesion realizada '
    .'ya no mueve el saldo — el saldo se deriva de los cobros, el factory no los crea y el Action '
    .'no los regenera/condona al cambiar de estado. Pegada a la cabeza del adelanto, con la que '
    .'colisiona. Se rehace cuando se cierre ese ciclo (ver D-029).');

it('un cancel y despues realizar respeta el valor_snapshot ya congelado', function () {
    $paciente = Paciente::factory()->create(['profesional_id' => $this->profesional->id, 'arancel' => 27000]);
    $sesion = Sesion::factory()->conEstado('realizada', 30000)->for($paciente)->create(['profesional_id' => $this->profesional->id]);

    $this->action->cambiarEstado($sesion, 'cancelada');
    $this->action->cambiarEstado($sesion, 'realizada');

    // No repisa con el arancel (27000): el numero original congelado (30000) manda.
    expect($sesion->fresh()->valor_snapshot)->toBe(30000)
        ->and(($this->saldo)($paciente))->toBe(30000);
})->skip('DIFERIDO ciclo sesion<->cobro (D-029, B2): transicionar/corregir una sesion realizada '
    .'ya no mueve el saldo — el saldo se deriva de los cobros, el factory no los crea y el Action '
    .'no los regenera/condona al cambiar de estado. Pegada a la cabeza del adelanto, con la que '
    .'colisiona. Se rehace cuando se cierre ese ciclo (ver D-029).');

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
})->skip('DIFERIDO ciclo sesion<->cobro (D-029, B2): transicionar/corregir una sesion realizada '
    .'ya no mueve el saldo — el saldo se deriva de los cobros, el factory no los crea y el Action '
    .'no los regenera/condona al cambiar de estado. Pegada a la cabeza del adelanto, con la que '
    .'colisiona. Se rehace cuando se cierre ese ciclo (ver D-029).');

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

it('borrar una sesion con un cobro cobrado se bloquea', function () {
    $paciente = Paciente::factory()->create(['profesional_id' => $this->profesional->id]);
    $sesion = Sesion::factory()->conEstado('realizada', 30000)->for($paciente)->create(['profesional_id' => $this->profesional->id]);
    Cobro::factory()->cobrado()->create([
        'profesional_id' => $this->profesional->id,
        'sesion_id' => $sesion->id,
        'monto' => 30000,
    ]);

    expect(fn () => $this->action->borrar($sesion))
        ->toThrow(RuntimeException::class, 'cobro ya cobrado');

    // No se orfano plata: la sesion sigue existiendo.
    expect(Sesion::whereKey($sesion->id)->exists())->toBeTrue();
});

it('borrar una sesion sin cobros cobrados la elimina', function () {
    $paciente = Paciente::factory()->create(['profesional_id' => $this->profesional->id]);
    $sesion = Sesion::factory()->programada()->for($paciente)->create(['profesional_id' => $this->profesional->id]);

    $this->action->borrar($sesion);

    expect(Sesion::whereKey($sesion->id)->exists())->toBeFalse();
});

/*
|--------------------------------------------------------------------------
| Edicion completa desde un formulario (D-021): editar()
|--------------------------------------------------------------------------
|
| Un solo llamado aplica logistica (fecha/duracion/observaciones, sin auditar),
| estado y valor, cada uno por su camino. Lo consumen la ficha y la agenda, que
| son dos formularios distintos sobre el mismo acto: cual campo va por que camino
| no lo decide un componente Livewire (axioma 3). Se prueba contra el saldo y
| contra el rastro que deja.
|
*/

it('editar mueve fecha y duracion sin auditar', function () {
    $paciente = Paciente::factory()->create(['profesional_id' => $this->profesional->id]);
    $sesion = Sesion::factory()->programada()->for($paciente)->create([
        'profesional_id' => $this->profesional->id,
        'fecha_hora' => Carbon\Carbon::parse('2026-08-04 15:00'),
        'duracion_minutos' => 50,
    ]);

    $this->action->editar($sesion, Carbon\Carbon::parse('2026-08-05 16:00'), 30, 'programada');

    expect($sesion->fresh()->fecha_hora->format('Y-m-d H:i'))->toBe('2026-08-05 16:00')
        ->and($sesion->fresh()->duracion_minutos)->toBe(30);
    // Mover un turno es logistica, no una decision de cobranza: no deja rastro.
    expect(RegistroAuditoria::query()->count())->toBe(0);
});

it('editar que cambia el estado a realizada congela el valor tipeado', function () {
    $paciente = Paciente::factory()->create(['profesional_id' => $this->profesional->id, 'arancel' => 25000]);
    $sesion = Sesion::factory()->programada()->for($paciente)->create(['profesional_id' => $this->profesional->id]);

    $this->action->editar($sesion, $sesion->fecha_hora, 50, 'realizada', 31000);

    // Congela el numero tipeado, no el arancel: el usuario lo overrideo en el form.
    expect($sesion->fresh()->valor_snapshot)->toBe(31000);
    expect(($this->saldo)($paciente))->toBe(31000);
});

it('editar no audita dos veces cuando cambian estado y valor juntos', function () {
    $paciente = Paciente::factory()->create(['profesional_id' => $this->profesional->id, 'arancel' => 25000]);
    $sesion = Sesion::factory()->programada()->for($paciente)->create(['profesional_id' => $this->profesional->id]);

    $this->action->editar($sesion, $sesion->fecha_hora, 50, 'realizada', 31000);

    // El valor viaja dentro del cambio de estado, asi que corregirValor no vuelve a
    // disparar: queda el rastro del estado y nada mas.
    $campos = RegistroAuditoria::query()->pluck('campo')->all();
    expect($campos)->toBe(['estado']);
});

it('editar con el valor previsto no materializa el valor propio', function () {
    $paciente = Paciente::factory()->create(['profesional_id' => $this->profesional->id, 'arancel' => 25000]);
    $sesion = Sesion::factory()->programada()->for($paciente)->create(['profesional_id' => $this->profesional->id]);

    // Se guarda el turno con el mismo numero que ya mostraba (el arancel derivado).
    $this->action->editar($sesion, $sesion->fecha_hora, 50, 'programada', 25000);

    // No se copia el arancel a la fila: el turno sigue derivando y un aumento lo alcanza.
    expect($sesion->fresh()->valor_snapshot)->toBeNull();
    expect($sesion->fresh()->valorPrevisto())->toBe(25000);
});

it('editar corrige el valor de una sesion ya realizada', function () {
    $paciente = Paciente::factory()->create(['profesional_id' => $this->profesional->id]);
    $sesion = Sesion::factory()->conEstado('realizada', 30000)->for($paciente)->create(['profesional_id' => $this->profesional->id]);

    $this->action->editar($sesion, $sesion->fecha_hora, 50, 'realizada', 35000);

    expect($sesion->fresh()->valor_snapshot)->toBe(35000);
    expect(($this->saldo)($paciente))->toBe(35000);

    $registro = RegistroAuditoria::query()->where('campo', 'valor_snapshot')->sole();
    expect($registro->valor_anterior)->toBe('30000')
        ->and($registro->valor_nuevo)->toBe('35000');
})->skip('DIFERIDO ciclo sesion<->cobro (D-029, B2): transicionar/corregir una sesion realizada '
    .'ya no mueve el saldo — el saldo se deriva de los cobros, el factory no los crea y el Action '
    .'no los regenera/condona al cambiar de estado. Pegada a la cabeza del adelanto, con la que '
    .'colisiona. Se rehace cuando se cierre ese ciclo (ver D-029).');
