<?php

use App\Livewire\Pacientes\Show;
use App\Models\Cobro;
use App\Models\Paciente;
use App\Models\Profesional;
use App\Models\Sesion;
use App\Models\User;
use App\Services\CuentaCorriente;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Livewire\Livewire;

/*
|--------------------------------------------------------------------------
| Cableado de la ficha con la plata (D-021, Etapa 3 de D-029)
|--------------------------------------------------------------------------
|
| La ficha no calcula nada —de eso se ocupan CuentaCorriente, RegistrarCobro y
| ActualizarSesionAction, ya testeados—, pero es la que decide QUE le pasa a cada
| Action: que bloque se cobra o condona, que campo se corrige, con que numero. Un
| error de cableado ahi mueve la plata mal aunque el Action este perfecto. Estos
| tests cubren ese pegamento, no la logica de dominio de nuevo.
|
| Un cobro se opera por bloque: no nacen con la sesion (D-034: la sesion realizada es una
| deuda, el usuario crea los bloques despues), asi que cada test que cobra crea a mano el
| bloque pendiente.
|
*/

beforeEach(function () {
    $this->profesional = Profesional::factory()->create();
    $this->user = User::factory()->create(['profesional_id' => $this->profesional->id]);
    $this->paciente = Paciente::factory()->for($this->profesional)->create(['arancel' => 30000]);
    $this->saldo = fn () => (new CuentaCorriente)->saldo($this->paciente);
});

/** Un bloque pendiente a cargo del paciente, colgado de una sesion de la ficha. */
function bloquePendiente(Sesion $sesion, int $monto): Cobro
{
    return Cobro::factory()->create([
        'profesional_id' => $sesion->profesional_id,
        'sesion_id' => $sesion->id,
        'financiador_id' => null,
        'monto' => $monto,
        'estado' => 'pendiente',
    ]);
}

it('agregar un cobro desde la ficha crea el bloque colgado de la sesion', function () {
    $sesion = Sesion::factory()->conEstado('realizada', 30000)->for($this->paciente)->create([
        'profesional_id' => $this->profesional->id,
    ]);

    // Sesion realizada sin bloques: debe su valor entero. El alta manual imputa una tajada.
    expect(($this->saldo)())->toBe(30000);

    Livewire::actingAs($this->user)
        ->test(Show::class, ['paciente' => $this->paciente])
        // El modal prefillea el monto con lo que falta asignar (todo el valor, aca).
        ->call('abrirNuevoCobro', $sesion->id)
        ->assertSet('sesionParaCobroId', $sesion->id)
        ->assertSet('nuevoMonto', '30000')
        // El usuario parte la deuda: cobra 20000 al paciente ahora, deja el resto sin asignar.
        ->set('nuevoMonto', '20000')
        ->set('nuevoEstadoCobro', 'cobrado')
        ->set('nuevoMedio', 'efectivo')
        ->set('nuevaFechaCobro', '2026-07-25')
        ->call('guardarNuevoCobro')
        ->assertSet('mostrarNuevoCobro', false);

    $cobro = $sesion->cobros()->sole();
    expect($cobro->monto)->toBe(20000)
        ->and($cobro->estado)->toBe('cobrado')
        ->and($cobro->financiador_id)->toBeNull()
        ->and($cobro->medio_pago)->toBe('efectivo');

    // Entró 20000 de una deuda de 30000: quedan 10000 (el bloque cobrado + lo sin asignar).
    expect(($this->saldo)())->toBe(10000);
});

it('cobrar un bloque desde el sub-row da vuelta el bloque y baja el saldo', function () {
    $sesion = Sesion::factory()->conEstado('realizada', 30000)->for($this->paciente)->create([
        'profesional_id' => $this->profesional->id,
    ]);
    $cobro = bloquePendiente($sesion, 30000);

    expect(($this->saldo)())->toBe(30000);

    Livewire::actingAs($this->user)
        ->test(Show::class, ['paciente' => $this->paciente])
        // El botón "Cobrar" del sub-row abre el modal directo sobre ese bloque.
        ->call('abrirCobro', $cobro->id)
        ->assertSet('cobroId', $cobro->id)
        ->assertSet('mostrarCobro', true)
        ->set('fecha_cobro', '2026-07-20')
        ->set('medio_cobro', 'efectivo')
        ->call('guardarCobro')
        ->assertSet('mostrarCobro', false);

    expect($cobro->fresh()->estado)->toBe('cobrado')
        ->and($cobro->fresh()->medio_pago)->toBe('efectivo');
    expect(($this->saldo)())->toBe(0);
});

it('condonar un bloque desde el sub-row baja el saldo sin plata', function () {
    $sesion = Sesion::factory()->conEstado('realizada', 30000)->for($this->paciente)->create([
        'profesional_id' => $this->profesional->id,
    ]);
    $cobro = bloquePendiente($sesion, 30000);

    Livewire::actingAs($this->user)
        ->test(Show::class, ['paciente' => $this->paciente])
        ->call('condonarCobro', $cobro->id);

    expect($cobro->fresh()->estado)->toBe('condonado');
    expect(($this->saldo)())->toBe(0);
});

it('revertir un bloque cobrado lo devuelve a pendiente y el paciente vuelve a deber', function () {
    $sesion = Sesion::factory()->conEstado('realizada', 30000)->for($this->paciente)->create([
        'profesional_id' => $this->profesional->id,
    ]);
    $cobro = Cobro::factory()->cobrado()->create([
        'profesional_id' => $this->profesional->id,
        'sesion_id' => $sesion->id,
        'financiador_id' => null,
        'monto' => 30000,
    ]);

    expect(($this->saldo)())->toBe(0);

    Livewire::actingAs($this->user)
        ->test(Show::class, ['paciente' => $this->paciente])
        ->call('revertirCobro', $cobro->id);

    expect($cobro->fresh()->estado)->toBe('pendiente');
    expect(($this->saldo)())->toBe(30000);
});

it('eliminar un cobro desde el editar lo borra y el monto vuelve a sin asignar', function () {
    $sesion = Sesion::factory()->conEstado('realizada', 30000)->for($this->paciente)->create([
        'profesional_id' => $this->profesional->id,
    ]);
    $cobro = Cobro::factory()->cobrado()->create([
        'profesional_id' => $this->profesional->id,
        'sesion_id' => $sesion->id,
        'financiador_id' => null,
        'monto' => 30000,
    ]);

    // El bloque cobrado tapaba toda la deuda: al dia.
    expect(($this->saldo)())->toBe(0);

    Livewire::actingAs($this->user)
        ->test(Show::class, ['paciente' => $this->paciente])
        ->call('abrirEditarCobro', $cobro->id)
        ->assertSet('cobroEditandoId', $cobro->id)
        ->call('eliminarCobro')
        ->assertSet('mostrarEditarCobro', false);

    // Borrado el bloque, la sesion vuelve a deber sus 30000 (sin asignar).
    expect(Cobro::find($cobro->id))->toBeNull();
    expect(($this->saldo)())->toBe(30000);
});

it('el lapiz del estado marca la sesion como realizada y congela el arancel', function () {
    $sesion = Sesion::factory()->programada()->for($this->paciente)->create([
        'profesional_id' => $this->profesional->id,
    ]);

    Livewire::actingAs($this->user)
        ->test(Show::class, ['paciente' => $this->paciente])
        ->call('editarCelda', $sesion->id, 'estado')
        ->assertSet('valorInline', 'programada')
        ->set('valorInline', 'realizada')
        ->call('guardarCelda')
        ->assertSet('filaEditando', null);

    expect($sesion->fresh()->valor_snapshot)->toBe(30000);
    expect(($this->saldo)())->toBe(30000);
});

it('la unica celda editable inline del row es el estado', function () {
    // D-036: el valor dejo de editarse desde el row (vive en el modal "Ver más"). editarCelda
    // solo abre el estado; cualquier otro campo es un no-op que no abre ninguna fila.
    $sesion = Sesion::factory()->programada()->for($this->paciente)->create([
        'profesional_id' => $this->profesional->id,
    ]);

    Livewire::actingAs($this->user)
        ->test(Show::class, ['paciente' => $this->paciente])
        ->call('editarCelda', $sesion->id, 'valor')
        ->assertSet('filaEditando', null)
        ->assertSet('campoEditando', null);
});

it('ver mas abre la sesion en modo lectura y el boton editar pasa a inputs', function () {
    $sesion = Sesion::factory()->conEstado('realizada', 30000)->for($this->paciente)->create([
        'profesional_id' => $this->profesional->id,
    ]);

    Livewire::actingAs($this->user)
        ->test(Show::class, ['paciente' => $this->paciente])
        ->call('abrirDetalleSesion', $sesion->id)
        ->assertSet('mostrarSesion', true)
        ->assertSet('sesionModalEdit', false)
        ->assertSet('sesionModalId', $sesion->id)
        ->call('pasarAEdicionSesion')
        ->assertSet('sesionModalEdit', true)
        // El form ya venia precargado: el salto a edicion no recarga nada.
        ->assertSet('valor_sesion', '30000');
});

it('el modal de edicion manda cada campo por su camino', function () {
    $sesion = Sesion::factory()->programada()->for($this->paciente)->create([
        'profesional_id' => $this->profesional->id,
        'fecha_hora' => now()->setTime(9, 0),
    ]);

    Livewire::actingAs($this->user)
        ->test(Show::class, ['paciente' => $this->paciente])
        ->call('abrirEdicionSesion', $sesion->id)
        ->assertSet('valor_sesion', '30000')
        ->set('fecha_hora_sesion', now()->setTime(11, 30)->format('Y-m-d\TH:i'))
        ->set('estado_sesion', 'realizada')
        ->set('valor_sesion', '42000')
        ->call('guardarSesion')
        ->assertSet('mostrarSesion', false);

    $fresca = $sesion->fresh();
    expect($fresca->fecha_hora->format('H:i'))->toBe('11:30')
        ->and($fresca->estado)->toBe('realizada')
        ->and($fresca->valor_snapshot)->toBe(42000);
    expect(($this->saldo)())->toBe(42000);
});

it('no se puede tocar la sesion ni el cobro de un paciente ajeno desde esta ficha', function () {
    // La sesion de otro paciente (y otro profesional). Todo el componente busca por
    // $paciente->sesiones() / $paciente->cobros(), asi que un id ajeno no resuelve y corta
    // antes de tocar plata.
    $ajena = Sesion::factory()->conEstado('realizada', 50000)->create();
    $cobroAjeno = Cobro::factory()->create([
        'profesional_id' => $ajena->profesional_id,
        'sesion_id' => $ajena->id,
        'monto' => 50000,
        'estado' => 'pendiente',
    ]);

    $componente = Livewire::actingAs($this->user)->test(Show::class, ['paciente' => $this->paciente]);

    expect(fn () => $componente->call('abrirNuevoCobro', $ajena->id))->toThrow(ModelNotFoundException::class);
    expect(fn () => $componente->call('editarCelda', $ajena->id, 'estado'))->toThrow(ModelNotFoundException::class);
    expect(fn () => $componente->call('abrirDetalleSesion', $ajena->id))->toThrow(ModelNotFoundException::class);
    expect(fn () => $componente->call('abrirEdicionSesion', $ajena->id))->toThrow(ModelNotFoundException::class);
    expect(fn () => $componente->call('abrirCobro', $cobroAjeno->id))->toThrow(ModelNotFoundException::class);
    expect(fn () => $componente->call('abrirEditarCobro', $cobroAjeno->id))->toThrow(ModelNotFoundException::class);
    expect(fn () => $componente->call('condonarCobro', $cobroAjeno->id))->toThrow(ModelNotFoundException::class);
    expect(fn () => $componente->call('revertirCobro', $cobroAjeno->id))->toThrow(ModelNotFoundException::class);

    expect($ajena->fresh()->valor_snapshot)->toBe(50000);
    expect($cobroAjeno->fresh()->estado)->toBe('pendiente');
});
