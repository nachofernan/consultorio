<?php

use App\Livewire\Pacientes\Form;
use App\Livewire\Pacientes\Index;
use App\Models\Paciente;
use App\Models\Profesional;
use App\Models\User;
use Livewire\Livewire;

/*
|--------------------------------------------------------------------------
| CRUD de Paciente — foco en el aislamiento multi-tenant a traves de la UI
|--------------------------------------------------------------------------
|
| El CRUD no toca plata, pero si el aislamiento (axioma 4): un profesional no
| puede listar, editar ni archivar pacientes de otro. Estos tests fijan ese
| contrato al nivel de los componentes y las rutas.
|
*/

beforeEach(function () {
    $this->profesional = Profesional::factory()->create();
    $this->user = User::factory()->create(['profesional_id' => $this->profesional->id]);
});

it('lista solo los pacientes del profesional logueado', function () {
    $mio = Paciente::factory()->for($this->profesional)->create(['apellido' => 'Propio']);
    $ajeno = Paciente::factory()->create(['apellido' => 'Ajeno']);

    Livewire::actingAs($this->user)
        ->test(Index::class)
        ->assertSee($mio->apellido)
        ->assertDontSee($ajeno->apellido);
});

it('crea un paciente y le asigna el profesional del user logueado', function () {
    Livewire::actingAs($this->user)
        ->test(Form::class)
        ->set('nombre', 'Juana')
        ->set('apellido', 'Perez')
        ->set('forma_pago', 'transferencia')
        ->call('save')
        ->assertRedirect(route('pacientes.index'));

    $paciente = Paciente::withoutGlobalScopes()->firstWhere('apellido', 'Perez');

    expect($paciente)->not->toBeNull()
        ->and($paciente->profesional_id)->toBe($this->profesional->id)
        ->and($paciente->tipo_cobertura)->toBe('particular')
        ->and($paciente->estado)->toBe('activo');
});

it('valida nombre y apellido obligatorios', function () {
    Livewire::actingAs($this->user)
        ->test(Form::class)
        ->set('nombre', '')
        ->set('apellido', '')
        ->call('save')
        ->assertHasErrors(['nombre' => 'required', 'apellido' => 'required']);
});

it('no deja editar un paciente de otro profesional (404)', function () {
    $ajeno = Paciente::factory()->create();

    $this->actingAs($this->user)
        ->get(route('pacientes.editar', $ajeno))
        ->assertNotFound();
});

it('archiva un paciente propio con baja logica', function () {
    $paciente = Paciente::factory()->for($this->profesional)->create(['estado' => 'activo']);

    Livewire::actingAs($this->user)
        ->test(Index::class)
        ->call('archivar', $paciente->id);

    expect($paciente->refresh()->estado)->toBe('inactivo');
});
