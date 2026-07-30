<?php

use App\Livewire\Presentaciones\Index;
use App\Models\Cobro;
use App\Models\Financiador;
use App\Models\Paciente;
use App\Models\Presentacion;
use App\Models\Profesional;
use App\Models\Sesion;
use App\Models\User;
use Livewire\Livewire;

/*
|--------------------------------------------------------------------------
| Visualizador de presentaciones (solo lectura)
|--------------------------------------------------------------------------
|
| La pestaña no arma ni mueve nada: lista los lotes de todos los pacientes con un
| buscador y filtros, y despliega el detalle de sesiones en un modal. No recalcula
| plata —el monto se deriva de los cobros que agrupa—, asi que estos tests solo
| blindan que la query (withSum + whereHas) y el modal no se rompan.
|
*/

beforeEach(function () {
    $this->profesional = Profesional::factory()->create();
    $this->user = User::factory()->create(['profesional_id' => $this->profesional->id]);
    $this->actingAs($this->user);
});

/** Una presentación de un paciente/financiador con un cobro institucional colgado. */
function presentacionCon(Profesional $prof, Paciente $paciente, Financiador $fin, string $estado, int $monto): Presentacion
{
    $presentacion = Presentacion::factory()->create([
        'profesional_id' => $prof->id,
        'paciente_id' => $paciente->id,
        'financiador_id' => $fin->id,
        'estado' => $estado,
    ]);

    $sesion = Sesion::factory()->for($paciente)->create(['profesional_id' => $prof->id]);

    Cobro::factory()->create([
        'profesional_id' => $prof->id,
        'sesion_id' => $sesion->id,
        'financiador_id' => $fin->id,
        'monto' => $monto,
        'estado' => 'pendiente',
        'presentacion_id' => $presentacion->id,
    ]);

    return $presentacion;
}

it('lista las presentaciones de todos los pacientes con su monto derivado', function () {
    $fin = Financiador::factory()->create(['profesional_id' => $this->profesional->id, 'nombre' => 'OSDE']);
    $ana = Paciente::factory()->for($this->profesional)->create(['apellido' => 'Álvarez']);
    $beto = Paciente::factory()->for($this->profesional)->create(['apellido' => 'Bianchi']);

    presentacionCon($this->profesional, $ana, $fin, 'creada', 14000);
    presentacionCon($this->profesional, $beto, $fin, 'presentada', 20000);

    Livewire::test(Index::class)
        ->assertSee('Álvarez')
        ->assertSee('Bianchi')
        ->assertSee('14.000')
        ->assertSee('20.000');
});

it('filtra por estado', function () {
    $fin = Financiador::factory()->create(['profesional_id' => $this->profesional->id]);
    $ana = Paciente::factory()->for($this->profesional)->create(['apellido' => 'Álvarez']);
    $beto = Paciente::factory()->for($this->profesional)->create(['apellido' => 'Bianchi']);

    presentacionCon($this->profesional, $ana, $fin, 'creada', 14000);
    presentacionCon($this->profesional, $beto, $fin, 'cobrada', 20000);

    Livewire::test(Index::class)
        ->set('estado', 'cobrada')
        ->assertSee('Bianchi')
        ->assertDontSee('Álvarez');
});

it('busca por paciente o financiador', function () {
    $osde = Financiador::factory()->create(['profesional_id' => $this->profesional->id, 'nombre' => 'OSDE']);
    $swiss = Financiador::factory()->create(['profesional_id' => $this->profesional->id, 'nombre' => 'Swiss Medical']);
    $ana = Paciente::factory()->for($this->profesional)->create(['apellido' => 'Álvarez']);
    $beto = Paciente::factory()->for($this->profesional)->create(['apellido' => 'Bianchi']);

    presentacionCon($this->profesional, $ana, $osde, 'creada', 14000);
    presentacionCon($this->profesional, $beto, $swiss, 'creada', 20000);

    Livewire::test(Index::class)
        ->set('busqueda', 'Swiss')
        ->assertSee('Bianchi')
        ->assertDontSee('Álvarez');
});

it('el "ver más" despliega el detalle de sesiones', function () {
    $fin = Financiador::factory()->create(['profesional_id' => $this->profesional->id]);
    $ana = Paciente::factory()->for($this->profesional)->create(['apellido' => 'Álvarez']);
    $presentacion = presentacionCon($this->profesional, $ana, $fin, 'creada', 14000);

    Livewire::test(Index::class)
        ->assertSet('verId', null)
        ->call('verDetalle', $presentacion->id)
        ->assertSet('verId', $presentacion->id)
        ->assertSee('Total')
        ->call('cerrarDetalle')
        ->assertSet('verId', null);
});
