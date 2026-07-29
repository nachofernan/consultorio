<?php

use App\Livewire\Pacientes\Show;
use App\Models\Paciente;
use App\Models\Pago;
use App\Models\Profesional;
use App\Models\Sesion;
use App\Models\User;
use App\Services\CuentaCorriente;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Livewire\Livewire;

/*
|--------------------------------------------------------------------------
| Cableado de la ficha con la plata (D-021)
|--------------------------------------------------------------------------
|
| La ficha no calcula nada —de eso se ocupan CuentaCorriente y
| ActualizarSesionAction, ya testeados—, pero es la que decide QUE le pasa a
| cada Action: a que sesion se imputa el pago, que campo se corrige, con que
| numero. Un error de cableado ahi cobra mal aunque el Action este perfecto.
| Estos tests cubren ese pegamento, no la logica de dominio de nuevo.
|
*/

beforeEach(function () {
    $this->profesional = Profesional::factory()->create();
    $this->user = User::factory()->create(['profesional_id' => $this->profesional->id]);
    $this->paciente = Paciente::factory()->for($this->profesional)->create(['arancel' => 30000]);
    $this->saldo = fn () => (new CuentaCorriente)->saldo($this->paciente);
});

it('cobrar desde la fila imputa el pago a esa sesion y prefillea su pendiente', function () {
    $vieja = Sesion::factory()->conEstado('realizada', 30000)->for($this->paciente)->create([
        'profesional_id' => $this->profesional->id,
        'fecha_hora' => now()->subWeek(),
    ]);
    $nueva = Sesion::factory()->conEstado('realizada', 30000)->for($this->paciente)->create([
        'profesional_id' => $this->profesional->id,
        'fecha_hora' => now(),
    ]);

    Livewire::actingAs($this->user)
        ->test(Show::class, ['paciente' => $this->paciente])
        // Se cobra la NUEVA, no la mas antigua: la sesion sale del contexto de la fila.
        ->call('abrirCobro', $nueva->id)
        ->assertSet('pagoSesionId', $nueva->id)
        ->assertSet('monto_pago', '30000')
        ->call('guardarPago')
        ->assertSet('mostrarPago', false);

    expect($nueva->pagos()->sum('monto'))->toBe(30000);
    expect($vieja->pagos()->count())->toBe(0);
    expect(($this->saldo)())->toBe(30000);
})->skip('IN-BETWEEN D-029 (Etapa 2->3): cobrar desde la ficha escribe un `pago`, que ya no mueve '
    .'el saldo (el saldo se deriva de los cobros). La UI de plata se rehace sobre cobros en la Etapa 3.');

it('el cobro deja registrar menos que el pendiente', function () {
    $sesion = Sesion::factory()->conEstado('realizada', 30000)->for($this->paciente)->create([
        'profesional_id' => $this->profesional->id,
    ]);

    Livewire::actingAs($this->user)
        ->test(Show::class, ['paciente' => $this->paciente])
        ->call('abrirCobro', $sesion->id)
        ->set('monto_pago', '10000')
        ->call('guardarPago');

    expect(($this->saldo)())->toBe(20000);
})->skip('IN-BETWEEN D-029 (Etapa 2->3): cobrar desde la ficha escribe un `pago`, que ya no mueve '
    .'el saldo (el saldo se deriva de los cobros). La UI de plata se rehace sobre cobros en la Etapa 3.');

it('un pago sin asociar queda como anticipo', function () {
    Livewire::actingAs($this->user)
        ->test(Show::class, ['paciente' => $this->paciente])
        ->call('abrirAnticipo')
        ->assertSet('pagoSesionId', null)
        ->set('monto_pago', '15000')
        ->call('guardarPago');

    expect($this->paciente->pagos()->whereNull('sesion_id')->sum('monto'))->toBe(15000);
    expect(($this->saldo)())->toBe(-15000);
})->skip('IN-BETWEEN D-029 (Etapa 2->3): el anticipo escribe un `pago` sin sesion, que ya no mueve '
    .'el saldo; ademas el adelanto/saldo a favor esta diferido (sin cobro de adelanto no hay saldo '
    .'negativo). Vuelve con esa cabeza en la Etapa 3 (ver D-029).');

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

it('el lapiz del valor abre con el previsto derivado y corrige el numero', function () {
    $sesion = Sesion::factory()->programada()->for($this->paciente)->create([
        'profesional_id' => $this->profesional->id,
    ]);

    Livewire::actingAs($this->user)
        ->test(Show::class, ['paciente' => $this->paciente])
        ->call('editarCelda', $sesion->id, 'valor')
        // Abre con el arancel derivado, que es el numero que se ve en pantalla (D-019).
        ->assertSet('valorInline', '30000')
        ->set('valorInline', '18000')
        ->call('guardarCelda');

    expect($sesion->fresh()->valor_snapshot)->toBe(18000);
    // Sigue sin cobrar: corregir el valor no cambia el estado (axioma 6).
    expect(($this->saldo)())->toBe(0);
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

it('editar un pago desde el sub-row abre el modal, lo corrige y mueve el saldo', function () {
    $sesion = Sesion::factory()->conEstado('realizada', 30000)->for($this->paciente)->create([
        'profesional_id' => $this->profesional->id,
    ]);
    // Un cero de mas: 50000 en vez de 5000. El pendiente muestra $0 y esconde el excedente.
    $pago = Pago::factory()->for($this->paciente)->create([
        'profesional_id' => $this->profesional->id,
        'sesion_id' => $sesion->id,
        'monto' => 50000,
        'medio_pago' => 'efectivo',
    ]);

    Livewire::actingAs($this->user)
        ->test(Show::class, ['paciente' => $this->paciente])
        ->call('editarPago', $pago->id)
        ->assertSet('mostrarPago', true)
        ->assertSet('monto_pago', '50000')
        ->set('monto_pago', '5000')
        ->call('guardarPago')
        ->assertSet('pagoEditandoId', null)
        ->assertSet('mostrarPago', false);

    expect($pago->fresh()->monto)->toBe(5000);
    expect(($this->saldo)())->toBe(25000);
})->skip('IN-BETWEEN D-029 (Etapa 2->3): editar un `pago` desde la ficha ya no mueve el saldo (el '
    .'saldo se deriva de los cobros). La UI de plata se rehace sobre cobros en la Etapa 3.');

it('borrar un pago desde el sub-row lo elimina y el paciente vuelve a deber', function () {
    $sesion = Sesion::factory()->conEstado('realizada', 30000)->for($this->paciente)->create([
        'profesional_id' => $this->profesional->id,
    ]);
    $pago = Pago::factory()->for($this->paciente)->create([
        'profesional_id' => $this->profesional->id,
        'sesion_id' => $sesion->id,
        'monto' => 30000,
    ]);

    expect(($this->saldo)())->toBe(0);

    Livewire::actingAs($this->user)
        ->test(Show::class, ['paciente' => $this->paciente])
        ->call('borrarPago', $pago->id);

    expect(Pago::whereKey($pago->id)->exists())->toBeFalse();
    expect(($this->saldo)())->toBe(30000);
})->skip('IN-BETWEEN D-029 (Etapa 2->3): borrar un `pago` desde la ficha ya no mueve el saldo (el '
    .'saldo se deriva de los cobros). La UI de plata se rehace sobre cobros en la Etapa 3.');

it('no se puede tocar la sesion de un paciente ajeno desde esta ficha', function () {
    // La sesion de otro paciente (y otro profesional). Todo el componente busca por
    // $paciente->sesiones(), asi que un id ajeno no resuelve y corta antes de tocar plata.
    $ajena = Sesion::factory()->conEstado('realizada', 50000)->create();

    // Un pago ajeno (de la sesion de otro): editarPago/borrarPago buscan por $paciente->pagos().
    $pagoAjeno = Pago::factory()->create(['sesion_id' => $ajena->id, 'monto' => 50000]);

    $componente = Livewire::actingAs($this->user)->test(Show::class, ['paciente' => $this->paciente]);

    expect(fn () => $componente->call('abrirCobro', $ajena->id))->toThrow(ModelNotFoundException::class);
    expect(fn () => $componente->call('editarCelda', $ajena->id, 'valor'))->toThrow(ModelNotFoundException::class);
    expect(fn () => $componente->call('abrirDetalleSesion', $ajena->id))->toThrow(ModelNotFoundException::class);
    expect(fn () => $componente->call('abrirEdicionSesion', $ajena->id))->toThrow(ModelNotFoundException::class);
    expect(fn () => $componente->call('editarPago', $pagoAjeno->id))->toThrow(ModelNotFoundException::class);
    expect(fn () => $componente->call('borrarPago', $pagoAjeno->id))->toThrow(ModelNotFoundException::class);

    expect($ajena->fresh()->valor_snapshot)->toBe(50000);
    expect($pagoAjeno->fresh()->monto)->toBe(50000);
});
