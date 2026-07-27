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

/*
|--------------------------------------------------------------------------
| Plazos de cobro (D-025, 2a): esquema de pago + normalizacion al guardar
|--------------------------------------------------------------------------
*/

it('guarda el esquema dias_fijos con su plazo y dia limite', function () {
    Livewire::actingAs($this->user)
        ->test(Form::class)
        ->set('nombre', 'OSDE')
        ->set('tipo', 'obra_social')
        ->set('esquema_pago', 'dias_fijos')
        ->set('plazo_dias', 45)
        ->set('dia_limite_presentacion', 10)
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('financiadores.index'));

    $f = Financiador::withoutGlobalScopes()->firstWhere('nombre', 'OSDE');

    expect($f->esquema_pago)->toBe('dias_fijos')
        ->and($f->plazo_dias)->toBe(45)
        ->and($f->dia_limite_presentacion)->toBe(10);
});

it('mes_vencido limpia el plazo_dias aunque venga cargado', function () {
    Livewire::actingAs($this->user)
        ->test(Form::class)
        ->set('nombre', 'IOMA')
        ->set('tipo', 'obra_social')
        ->set('esquema_pago', 'mes_vencido')
        ->set('plazo_dias', 30) // colgado del esquema anterior: debe quedar en null
        ->call('save')
        ->assertHasNoErrors();

    $f = Financiador::withoutGlobalScopes()->firstWhere('nombre', 'IOMA');

    expect($f->esquema_pago)->toBe('mes_vencido')
        ->and($f->plazo_dias)->toBeNull();
});

it('sin esquema limpia el dia limite de presentacion', function () {
    Livewire::actingAs($this->user)
        ->test(Form::class)
        ->set('nombre', 'Particular')
        ->set('tipo', 'otro')
        ->set('esquema_pago', '')
        ->set('dia_limite_presentacion', 15) // sin esquema no aplica: null
        ->call('save')
        ->assertHasNoErrors();

    $f = Financiador::withoutGlobalScopes()->firstWhere('nombre', 'Particular');

    expect($f->esquema_pago)->toBeNull()
        ->and($f->dia_limite_presentacion)->toBeNull();
});

it('dias_fijos exige el plazo en dias', function () {
    Livewire::actingAs($this->user)
        ->test(Form::class)
        ->set('nombre', 'OSDE')
        ->set('tipo', 'obra_social')
        ->set('esquema_pago', 'dias_fijos')
        ->set('plazo_dias', null)
        ->call('save')
        ->assertHasErrors(['plazo_dias' => 'required_if']);
});
