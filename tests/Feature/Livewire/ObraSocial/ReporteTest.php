<?php

use App\Livewire\ObraSocial\Reporte;
use App\Models\Factura;
use App\Models\Financiador;
use App\Models\Paciente;
use App\Models\Pago;
use App\Models\Presentacion;
use App\Models\Profesional;
use App\Models\Sesion;
use App\Models\User;
use App\Services\CuentaCorriente;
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

/*
|--------------------------------------------------------------------------
| Cableado del cobro: el único punto de plata de este componente
|--------------------------------------------------------------------------
|
| El resto del circuito (facturar, presentar, rechazar) es orquestación cerrada de
| GestionarPresentacion, ya testeada como Action. El cobro es el único paso donde un
| monto/fecha mal cableados por la UI registrarían plata mal, así que se prueba que
| el botón "Cobrar" del componente crea el Pago institucional correcto y baja el
| pendiente del paciente.
|
*/

it('el cobro disparado desde el componente crea el pago institucional y baja el pendiente', function () {
    $profesional = Profesional::factory()->create();
    $user = User::factory()->create(['profesional_id' => $profesional->id]);
    $financiador = Financiador::factory()->create([
        'profesional_id' => $profesional->id,
        'tipo' => 'obra_social',
    ]);
    $paciente = Paciente::factory()->create(['profesional_id' => $profesional->id]);
    $factura = Factura::factory()->create([
        'profesional_id' => $profesional->id,
        'financiador_id' => $financiador->id,
        'paciente_id' => null,
        'fecha_emision' => now()->subDays(10),
    ]);
    $presentacion = Presentacion::factory()->create([
        'profesional_id' => $profesional->id,
        'financiador_id' => $financiador->id,
        'paciente_id' => $paciente->id,
        'estado_gestion' => 'presentado',
        'factura_id' => $factura->id,
        'fecha_presentacion' => now()->subDays(5),
    ]);
    Sesion::factory()->conEstado('realizada', 10000)->create([
        'profesional_id' => $profesional->id,
        'paciente_id' => $paciente->id,
        'presentacion_id' => $presentacion->id,
        'copago_snapshot' => 0,
    ]);

    $cc = app(CuentaCorriente::class);
    expect($cc->pendienteInstitucion($paciente))->toBe(10000);

    Livewire::actingAs($user)
        ->test(Reporte::class)
        ->call('abrirCobrar', $presentacion->id)
        ->set('monto_cobro', '10000')
        ->set('fecha_cobro', now()->format('Y-m-d'))
        ->set('medio_cobro', 'transferencia')
        ->call('cobrar')
        ->assertHasNoErrors();

    $pago = Pago::where('presentacion_id', $presentacion->id)->first();

    expect($pago)->not->toBeNull()
        ->and($pago->origen)->toBe('financiador')
        ->and($pago->monto)->toBe(10000)
        ->and($cc->pendienteInstitucion($paciente))->toBe(0);
})->skip('IN-BETWEEN D-029 (Etapa 2->3): el cobro del reporte escribe un `pago` institucional, que '
    .'ya no mueve el pendiente (el saldo se deriva de los cobros). El circuito de OS se rehace sobre '
    .'cobros en la Etapa 3.');
