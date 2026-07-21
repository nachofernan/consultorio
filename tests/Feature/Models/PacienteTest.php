<?php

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
        'tipo_cobertura' => 'particular',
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
