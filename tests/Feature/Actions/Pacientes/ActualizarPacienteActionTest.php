<?php

use App\Actions\Pacientes\ActualizarPacienteAction;
use App\Models\Financiador;
use App\Models\Paciente;
use App\Models\Profesional;
use App\Models\RegistroAuditoria;
use App\Models\User;

/*
|--------------------------------------------------------------------------
| Auditoria por campo del Paciente (D-013)
|--------------------------------------------------------------------------
|
| ActualizarPacienteAction es la unica via de edicion del paciente y la que
| deja el rastro de seguimiento: cambio de estado y de forma de pago. Estos
| tests fijan que se audite lo que se debe, y solo eso — sin ruido de campos
| de contacto ni de no-cambios.
|
*/

beforeEach(function () {
    $this->profesional = Profesional::factory()->create();
    $this->actingAs(User::factory()->create(['profesional_id' => $this->profesional->id]));
    $this->action = new ActualizarPacienteAction;
});

it('audita el cambio de estado', function () {
    $paciente = Paciente::factory()->create([
        'profesional_id' => $this->profesional->id,
        'estado' => 'activo',
    ]);

    $this->action->ejecutar($paciente, ['estado' => 'pausado']);

    $registros = RegistroAuditoria::where('campo', 'estado')->get();

    expect($registros)->toHaveCount(1)
        ->and($registros->first()->valor_anterior)->toBe('activo')
        ->and($registros->first()->valor_nuevo)->toBe('pausado')
        ->and($registros->first()->auditable_id)->toBe($paciente->id)
        ->and($registros->first()->auditable_type)->toBe($paciente->getMorphClass());
});

it('audita el cambio de forma_pago', function () {
    $paciente = Paciente::factory()->create([
        'profesional_id' => $this->profesional->id,
        'forma_pago' => 'efectivo',
    ]);

    $this->action->ejecutar($paciente, ['forma_pago' => 'transferencia']);

    $registro = RegistroAuditoria::where('campo', 'forma_pago')->sole();

    expect($registro->valor_anterior)->toBe('efectivo')
        ->and($registro->valor_nuevo)->toBe('transferencia');
});

it('no audita el cambio de un campo no auditado', function () {
    $paciente = Paciente::factory()->create([
        'profesional_id' => $this->profesional->id,
        'telefono' => '111',
    ]);

    $this->action->ejecutar($paciente, ['telefono' => '222']);

    expect(RegistroAuditoria::count())->toBe(0);
});

it('no audita cuando el valor no cambia', function () {
    $paciente = Paciente::factory()->create([
        'profesional_id' => $this->profesional->id,
        'estado' => 'activo',
    ]);

    // Se "actualiza" al mismo valor: es un no-cambio, no deja rastro.
    $this->action->ejecutar($paciente, ['estado' => 'activo']);

    expect(RegistroAuditoria::count())->toBe(0);
});

it('registra al usuario que hizo el cambio', function () {
    $paciente = Paciente::factory()->create([
        'profesional_id' => $this->profesional->id,
        'estado' => 'activo',
    ]);

    $this->action->ejecutar($paciente, ['estado' => 'inactivo']);

    expect(RegistroAuditoria::sole()->usuario_id)->toBe(auth()->id());
});

it('el registro queda en el profesional del paciente (axioma 4)', function () {
    $paciente = Paciente::factory()->create([
        'profesional_id' => $this->profesional->id,
        'estado' => 'activo',
    ]);

    $this->action->ejecutar($paciente, ['estado' => 'pausado']);

    expect(RegistroAuditoria::sole()->profesional_id)->toBe($this->profesional->id);
});

it('audita la asignacion de cobertura', function () {
    $paciente = Paciente::factory()->create([
        'profesional_id' => $this->profesional->id,
        'cobertura_financiador_id' => null,
    ]);
    $os = Financiador::factory()->for($this->profesional)->create(['tipo' => 'obra_social']);

    $this->action->ejecutar($paciente, ['cobertura_financiador_id' => $os->id]);

    $registro = RegistroAuditoria::where('campo', 'cobertura_financiador_id')->sole();

    expect($registro->valor_anterior)->toBeNull()
        ->and($registro->valor_nuevo)->toBe((string) $os->id);
});

it('audita el cambio de arancel', function () {
    // El arancel es el "valor vigente" (D-018): cambiarlo es una decision de
    // seguimiento y tiene que quedar registrada, como forma_pago.
    $paciente = Paciente::factory()->create([
        'profesional_id' => $this->profesional->id,
        'arancel' => 15000,
    ]);

    $this->action->ejecutar($paciente, ['arancel' => 20000]);

    $registro = RegistroAuditoria::where('campo', 'arancel')->sole();

    expect($registro->valor_anterior)->toBe('15000')
        ->and($registro->valor_nuevo)->toBe('20000');
});

it('no audita el arancel cuando no cambia', function () {
    $paciente = Paciente::factory()->create([
        'profesional_id' => $this->profesional->id,
        'arancel' => 15000,
    ]);

    // Se toca otro campo y el arancel se manda con el mismo valor: no debe dejar
    // rastro de arancel (aunque si de estado).
    $this->action->ejecutar($paciente, ['estado' => 'pausado', 'arancel' => 15000]);

    expect(RegistroAuditoria::where('campo', 'arancel')->count())->toBe(0);
});

it('audita el cambio de pagador', function () {
    $prepaga = Financiador::factory()->for($this->profesional)->create(['tipo' => 'prepaga']);
    $paciente = Paciente::factory()->create([
        'profesional_id' => $this->profesional->id,
        'pagador_financiador_id' => null,
    ]);

    $this->action->ejecutar($paciente, ['pagador_financiador_id' => $prepaga->id]);

    $registro = RegistroAuditoria::where('campo', 'pagador_financiador_id')->sole();

    expect($registro->valor_anterior)->toBeNull()
        ->and($registro->valor_nuevo)->toBe((string) $prepaga->id);
});
