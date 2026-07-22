<?php

use App\Models\Financiador;
use App\Models\Profesional;
use App\Models\User;

/*
|--------------------------------------------------------------------------
| Aislamiento multi-tenant del Financiador (axioma 4)
|--------------------------------------------------------------------------
|
| Igual que el Paciente: un profesional jamas puede ver ni tocar los
| financiadores de otro. Estos tests fijan ese contrato sobre el global
| scope + el autocompletado de profesional_id (trait BelongsToProfesional).
|
*/

it('acota las consultas al profesional del user logueado', function () {
    $mio = Profesional::factory()->create();
    $ajeno = Profesional::factory()->create();

    Financiador::factory()->count(2)->create(['profesional_id' => $mio->id]);
    Financiador::factory()->count(3)->create(['profesional_id' => $ajeno->id]);

    $this->actingAs(User::factory()->create(['profesional_id' => $mio->id]));

    expect(Financiador::count())->toBe(2)
        ->and(Financiador::pluck('profesional_id')->unique()->all())->toBe([$mio->id]);
});

it('autocompleta el profesional_id del user logueado al crear', function () {
    $profesional = Profesional::factory()->create();
    $this->actingAs(User::factory()->create(['profesional_id' => $profesional->id]));

    $financiador = Financiador::create([
        'nombre' => 'IOMA',
        'tipo' => 'obra_social',
    ]);

    expect($financiador->profesional_id)->toBe($profesional->id);
});
