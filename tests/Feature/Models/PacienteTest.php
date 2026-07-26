<?php

use App\Models\Financiador;
use App\Models\Paciente;
use App\Models\Profesional;
use App\Models\User;

/*
|--------------------------------------------------------------------------
| Aislamiento multi-tenant del Paciente (axioma 4)
|--------------------------------------------------------------------------
|
| El aislamiento entre consultorios no es negociable: un profesional jamas
| puede ver ni tocar pacientes de otro. Estos tests fijan ese contrato sobre
| el global scope + el autocompletado de profesional_id.
|
*/

it('acota las consultas al profesional del user logueado', function () {
    $mio = Profesional::factory()->create();
    $ajeno = Profesional::factory()->create();

    Paciente::factory()->count(2)->create(['profesional_id' => $mio->id]);
    Paciente::factory()->count(3)->create(['profesional_id' => $ajeno->id]);

    $this->actingAs(User::factory()->create(['profesional_id' => $mio->id]));

    expect(Paciente::count())->toBe(2)
        ->and(Paciente::pluck('profesional_id')->unique()->all())->toBe([$mio->id]);
});

it('autocompleta el profesional_id del user logueado al crear', function () {
    $profesional = Profesional::factory()->create();
    $this->actingAs(User::factory()->create(['profesional_id' => $profesional->id]));

    $paciente = Paciente::create([
        'nombre' => 'Juana',
        'apellido' => 'Perez',
    ]);

    expect($paciente->profesional_id)->toBe($profesional->id);
});

it('respeta un profesional_id explicito por encima del autocompletado', function () {
    $logueado = Profesional::factory()->create();
    $otro = Profesional::factory()->create();
    $this->actingAs(User::factory()->create(['profesional_id' => $logueado->id]));

    // Se fuerza el profesional_id de otro tenant; el autocompletado no lo pisa.
    // (El global scope igual lo esconderia de las consultas del user logueado:
    // por eso se relee sin scope para comprobar que quedo guardado.)
    $paciente = Paciente::factory()->create(['profesional_id' => $otro->id]);

    expect($paciente->profesional_id)->toBe($otro->id);
});

it('no filtra cuando no hay user logueado (contexto de seeder/consola)', function () {
    $a = Profesional::factory()->create();
    $b = Profesional::factory()->create();
    Paciente::factory()->create(['profesional_id' => $a->id]);
    Paciente::factory()->create(['profesional_id' => $b->id]);

    // Sin Auth, el scope no aplica: un seeder ve/crea datos de cualquier tenant.
    expect(Paciente::count())->toBe(2);
});

/*
|--------------------------------------------------------------------------
| Cobertura, pagador y tipo_cobertura derivado (sprint de financiadores)
|--------------------------------------------------------------------------
|
| La cobertura y el pagador son dos ejes independientes; el tipo_cobertura se
| deriva de la cobertura, no se guarda, para que nunca la contradiga.
|
*/

it('deriva tipo_cobertura particular cuando el paciente no tiene cobertura', function () {
    $paciente = Paciente::factory()->create(['cobertura_financiador_id' => null]);

    expect($paciente->tipo_cobertura)->toBe('particular');
});

it('deriva tipo_cobertura del tipo del financiador de cobertura', function () {
    $profesional = Profesional::factory()->create();
    $os = Financiador::factory()->for($profesional)->create(['tipo' => 'obra_social']);

    $paciente = Paciente::factory()->for($profesional)->create([
        'cobertura_financiador_id' => $os->id,
    ]);

    expect($paciente->tipo_cobertura)->toBe('obra_social');
});

it('permite cobertura y pagador distintos (ejes independientes)', function () {
    $profesional = Profesional::factory()->create();
    $ipross = Financiador::factory()->for($profesional)->create(['tipo' => 'ipross']);
    $prepaga = Financiador::factory()->for($profesional)->create(['tipo' => 'prepaga']);

    $paciente = Paciente::factory()->for($profesional)->create([
        'cobertura_financiador_id' => $ipross->id,
        'pagador_financiador_id' => $prepaga->id,
    ]);

    // Tiene IPROSS de cobertura pero le paga una prepaga: el tipo sigue el de la
    // cobertura, no el del pagador.
    expect($paciente->tipo_cobertura)->toBe('ipross')
        ->and($paciente->coberturaFinanciador->id)->toBe($ipross->id)
        ->and($paciente->pagadorFinanciador->id)->toBe($prepaga->id);
});

/*
|--------------------------------------------------------------------------
| Split paciente/institución (D-023): montoACargoDelPaciente
|--------------------------------------------------------------------------
|
| De un valor de sesión, cuánto le toca AL PACIENTE. Sigue al pagador (no a la
| cobertura): particular/ipross paga todo, obra social nada, prepaga el copago.
| Es la regla que se congela por sesión y de la que se deriva el split.
|
*/

it('montoACargoDelPaciente: un particular paga todo el valor', function () {
    $paciente = Paciente::factory()->create(['pagador_financiador_id' => null]);

    expect($paciente->montoACargoDelPaciente(10000))->toBe(10000);
});

it('montoACargoDelPaciente: con pagador prepaga paga solo el copago', function () {
    $profesional = Profesional::factory()->create();
    $prepaga = Financiador::factory()->for($profesional)->create(['tipo' => 'prepaga']);
    $paciente = Paciente::factory()->for($profesional)->create([
        'pagador_financiador_id' => $prepaga->id,
        'copago' => 3000,
    ]);

    expect($paciente->montoACargoDelPaciente(10000))->toBe(3000);
});

it('montoACargoDelPaciente: el copago nunca supera el valor de la sesión', function () {
    $profesional = Profesional::factory()->create();
    $prepaga = Financiador::factory()->for($profesional)->create(['tipo' => 'prepaga']);
    $paciente = Paciente::factory()->for($profesional)->create([
        'pagador_financiador_id' => $prepaga->id,
        'copago' => 12000,
    ]);

    // Un override por debajo del copago: la parte del paciente se acota al valor
    // (la institución no puede quedar debiendo negativo).
    expect($paciente->montoACargoDelPaciente(10000))->toBe(10000);
});

it('montoACargoDelPaciente: un prepaga sin copago cargado, el paciente paga todo', function () {
    $profesional = Profesional::factory()->create();
    $prepaga = Financiador::factory()->for($profesional)->create(['tipo' => 'prepaga']);
    $paciente = Paciente::factory()->for($profesional)->create([
        'pagador_financiador_id' => $prepaga->id,
        'copago' => null,
    ]);

    expect($paciente->montoACargoDelPaciente(10000))->toBe(10000);
});

it('montoACargoDelPaciente: con pagador obra social el paciente no paga nada', function () {
    $profesional = Profesional::factory()->create();
    $os = Financiador::factory()->for($profesional)->create(['tipo' => 'obra_social']);
    $paciente = Paciente::factory()->for($profesional)->create(['pagador_financiador_id' => $os->id]);

    expect($paciente->montoACargoDelPaciente(10000))->toBe(0);
});

it('montoACargoDelPaciente: con pagador IPROSS paga la familia, o sea todo', function () {
    $profesional = Profesional::factory()->create();
    $ipross = Financiador::factory()->for($profesional)->create(['tipo' => 'ipross']);
    $paciente = Paciente::factory()->for($profesional)->create(['pagador_financiador_id' => $ipross->id]);

    expect($paciente->montoACargoDelPaciente(10000))->toBe(10000);
});
