<?php

use App\Livewire\ObraSocial\Reporte;
use App\Models\Financiador;
use App\Models\Paciente;
use App\Models\Presentacion;
use App\Models\Profesional;
use App\Models\Sesion;
use App\Models\User;
use Livewire\Livewire;

/*
|--------------------------------------------------------------------------
| Reporte (Livewire): la vista "Pendiente por obra social" (D-025, paso 2d)
|--------------------------------------------------------------------------
|
| Smoke test de cableado: el componente solo pide el panorama al service (ya
| testeado) y lo renderiza. Se prueba que la vista compila y muestra un lote
| pendiente; el calculo esta cubierto en ReporteObraSocialTest.
|
*/

it('muestra un lote pendiente en el reporte', function () {
    $profesional = Profesional::factory()->create();
    $user = User::factory()->create(['profesional_id' => $profesional->id]);
    $financiador = Financiador::factory()->diasFijos()->create([
        'profesional_id' => $profesional->id,
        'nombre' => 'OSDE',
    ]);
    $paciente = Paciente::factory()->create([
        'profesional_id' => $profesional->id,
        'apellido' => 'Pérez',
    ]);
    $presentacion = Presentacion::factory()->create([
        'profesional_id' => $profesional->id,
        'financiador_id' => $financiador->id,
        'paciente_id' => $paciente->id,
        'estado_gestion' => 'facturado',
    ]);
    Sesion::factory()->conEstado('realizada', 10000)->create([
        'profesional_id' => $profesional->id,
        'paciente_id' => $paciente->id,
        'presentacion_id' => $presentacion->id,
        'copago_snapshot' => 0,
    ]);

    Livewire::actingAs($user)
        ->test(Reporte::class)
        ->assertOk()
        ->assertSee('OSDE')
        ->assertSee('Pérez');
});

it('muestra el vacío cuando no hay nada pendiente', function () {
    $user = User::factory()->create(['profesional_id' => Profesional::factory()->create()->id]);

    Livewire::actingAs($user)
        ->test(Reporte::class)
        ->assertOk()
        ->assertSee('No hay nada pendiente de obras sociales.');
});
