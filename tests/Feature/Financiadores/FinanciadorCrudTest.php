<?php

use App\Livewire\Financiadores\Form;
use App\Livewire\Financiadores\Index;
use App\Models\Financiador;
use App\Models\Profesional;
use App\Models\User;
use Livewire\Livewire;

/*
|--------------------------------------------------------------------------
| CRUD de Financiador — foco en el aislamiento multi-tenant a traves de la UI
|--------------------------------------------------------------------------
|
| El CRUD no toca plata (Capa 0, D-014), pero si el aislamiento (axioma 4):
| un profesional no puede listar, editar ni archivar financiadores de otro.
|
*/

beforeEach(function () {
    $this->profesional = Profesional::factory()->create();
    $this->user = User::factory()->create(['profesional_id' => $this->profesional->id]);
});

it('lista solo los financiadores del profesional logueado', function () {
    $mio = Financiador::factory()->for($this->profesional)->create(['nombre' => 'Propia OS']);
    $ajeno = Financiador::factory()->create(['nombre' => 'Ajena OS']);

    Livewire::actingAs($this->user)
        ->test(Index::class)
        ->assertSee($mio->nombre)
        ->assertDontSee($ajeno->nombre);
});

it('crea un financiador y le asigna el profesional del user logueado', function () {
    Livewire::actingAs($this->user)
        ->test(Form::class)
        ->set('nombre', 'Swiss Medical')
        ->set('tipo', 'prepaga')
        ->call('save')
        ->assertRedirect(route('financiadores.index'));

    $financiador = Financiador::withoutGlobalScopes()->firstWhere('nombre', 'Swiss Medical');

    expect($financiador)->not->toBeNull()
        ->and($financiador->profesional_id)->toBe($this->profesional->id)
        ->and($financiador->tipo)->toBe('prepaga')
        ->and($financiador->activo)->toBeTrue();
});

it('valida nombre obligatorio y tipo valido', function () {
    Livewire::actingAs($this->user)
        ->test(Form::class)
        ->set('nombre', '')
        ->set('tipo', 'inexistente')
        ->call('save')
        ->assertHasErrors(['nombre' => 'required', 'tipo' => 'in']);
});

it('no deja editar un financiador de otro profesional (404)', function () {
    $ajeno = Financiador::factory()->create();

    $this->actingAs($this->user)
        ->get(route('financiadores.editar', $ajeno))
        ->assertNotFound();
});

it('archiva un financiador propio con baja logica', function () {
    $financiador = Financiador::factory()->for($this->profesional)->create(['activo' => true]);

    Livewire::actingAs($this->user)
        ->test(Index::class)
        ->call('archivar', $financiador->id);

    expect($financiador->refresh()->activo)->toBeFalse();
});
