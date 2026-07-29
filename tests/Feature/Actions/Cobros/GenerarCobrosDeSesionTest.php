<?php

use App\Actions\Cobros\GenerarCobrosDeSesion;
use App\Actions\Sesiones\ActualizarSesionAction;
use App\Actions\Sesiones\AgendarSesionesEnSerie;
use App\Models\Cobro;
use App\Models\Financiador;
use App\Models\Paciente;
use App\Models\Profesional;
use App\Models\Sesion;
use Carbon\Carbon;

/*
|--------------------------------------------------------------------------
| Cobros por defecto de una sesion realizada (D-029, Etapa 1)
|--------------------------------------------------------------------------
|
| Una sesion realizada es una deuda por su valor, y esa deuda se divide en
| bloques de imputacion (cobros). GenerarCobrosDeSesion arma el "hueco seguro"
| por defecto a partir del split ya congelado en la sesion (partePaciente /
| parteInstitucion, D-023): un cobro por cada parte con monto > 0, todos
| 'pendiente', y la suma iguala EXACTO la deuda de la sesion.
|
| Nucleo financiero: se prueba el Action sin HTTP ni Livewire (arma la sesion
| con snapshots explicitos, que es de donde sale el split). Al final, dos hooks:
| que la sesion arme cobros al pasar a realizada, y que una que NO llega a
| realizada no arme nada.
|
*/

beforeEach(function () {
    $this->generar = fn (Sesion $sesion) => (new GenerarCobrosDeSesion)->ejecutar($sesion);
    $this->profesional = Profesional::factory()->create();

    // Una sesion 'realizada' con su split ya congelado en los snapshots, como queda tras
    // congelarValor(). El Action deriva las partes de aca, no del pagador vivo.
    $this->sesionRealizada = fn (Paciente $paciente, ?int $valor, ?int $copago) => Sesion::factory()
        ->for($paciente)
        ->create([
            'profesional_id' => $paciente->profesional_id,
            'estado' => 'realizada',
            'valor_snapshot' => $valor,
            'copago_snapshot' => $copago,
        ]);
});

it('un particular puro arma un solo cobro al paciente por el valor total', function () {
    $paciente = Paciente::factory()->for($this->profesional)->create(['cobertura_financiador_id' => null]);
    // Particular: el paciente paga todo (copago_snapshot == valor), sin parte institucion.
    $sesion = ($this->sesionRealizada)($paciente, 20000, 20000);

    $cobros = ($this->generar)($sesion);

    expect($cobros)->toHaveCount(1);
    expect($cobros->first())
        ->financiador_id->toBeNull()
        ->monto->toBe(20000)
        ->estado->toBe('pendiente')
        ->sesion_id->toBe($sesion->id)
        ->profesional_id->toBe($this->profesional->id);
    expect($sesion->cobros()->count())->toBe(1);
});

it('una prepaga con copago arma dos cobros con los montos del split', function () {
    $prepaga = Financiador::factory()->for($this->profesional)->create(['tipo' => 'prepaga']);
    // La parte institucional apunta al PAGADOR (D-023): de ahi salio el split.
    $paciente = Paciente::factory()->for($this->profesional)->create(['pagador_financiador_id' => $prepaga->id]);
    // Prepaga: el paciente paga el copago (6.000), la prepaga el resto (14.000).
    $sesion = ($this->sesionRealizada)($paciente, 20000, 6000);

    $cobros = ($this->generar)($sesion);

    expect($cobros)->toHaveCount(2);

    $delPaciente = $cobros->firstWhere('financiador_id', null);
    $deInstitucion = $cobros->firstWhere('financiador_id', $prepaga->id);

    expect($delPaciente)->monto->toBe(6000)->estado->toBe('pendiente');
    expect($deInstitucion)->monto->toBe(14000)->estado->toBe('pendiente');
});

it('una obra social pura arma un solo cobro a la institucion', function () {
    $os = Financiador::factory()->for($this->profesional)->create(['tipo' => 'obra_social']);
    // La parte institucional apunta al PAGADOR (D-023): aca cobertura y pagador coinciden.
    $paciente = Paciente::factory()->for($this->profesional)->create(['pagador_financiador_id' => $os->id]);
    // Obra social: el paciente no paga nada (copago_snapshot 0), la OS paga todo. No se
    // arma un cobro de $0 al paciente: solo el bloque de la institucion, que es la deuda.
    $sesion = ($this->sesionRealizada)($paciente, 20000, 0);

    $cobros = ($this->generar)($sesion);

    expect($cobros)->toHaveCount(1);
    expect($cobros->first())
        ->financiador_id->toBe($os->id)
        ->monto->toBe(20000)
        ->estado->toBe('pendiente');
});

it('la suma de los cobros iguala la deuda de la sesion', function (int $valor, int $copago) {
    $prepaga = Financiador::factory()->for($this->profesional)->create(['tipo' => 'prepaga']);
    $paciente = Paciente::factory()->for($this->profesional)->create(['pagador_financiador_id' => $prepaga->id]);
    $sesion = ($this->sesionRealizada)($paciente, $valor, $copago);

    $cobros = ($this->generar)($sesion);

    // La deuda de la sesion es su valor_snapshot; el split nunca la cambia, solo la reparte.
    expect($cobros->sum('monto'))->toBe($valor);
})->with([
    'particular (paga todo)' => [20000, 20000],
    'prepaga con copago' => [20000, 6000],
    'obra social (no paga nada)' => [20000, 0],
]);

it('una sesion realizada sin valor congelado no arma cobros', function () {
    // Paciente sin arancel: la sesion quedo realizada pero sin valor (valorPrevisto null).
    // No hay deuda que imputar todavia, asi que no se arma ningun cobro.
    $paciente = Paciente::factory()->for($this->profesional)->create(['arancel' => null]);
    $sesion = ($this->sesionRealizada)($paciente, null, null);

    $cobros = ($this->generar)($sesion);

    expect($cobros)->toHaveCount(0);
    expect($sesion->cobros()->count())->toBe(0);
});

/*
|--------------------------------------------------------------------------
| Hooks: cuando la sesion cruza a 'realizada'
|--------------------------------------------------------------------------
|
| Los cobros se arman en los dos puntos donde una sesion pasa a realizada y
| congela su valor: el alta directa (AgendarSesionesEnSerie) y la transicion de
| una ya creada (ActualizarSesionAction::cambiarEstado). Una sesion que no llega
| a realizada no arma nada.
|
*/

it('crear una sesion realizada arma sus cobros por defecto', function () {
    $paciente = Paciente::factory()->for($this->profesional)->create(['arancel' => 27000, 'pagador_financiador_id' => null]);

    app(AgendarSesionesEnSerie::class)->ejecutar($paciente, Carbon::parse('2026-08-04 15:00'), 50, 'semanal', 1, 'realizada');

    $sesion = $paciente->sesiones()->sole();
    expect($sesion->cobros()->count())->toBe(1);
    expect($sesion->cobros()->sum('monto'))->toBe(27000);
});

it('crear una sesion programada no arma cobros', function () {
    $paciente = Paciente::factory()->for($this->profesional)->create(['arancel' => 27000]);

    app(AgendarSesionesEnSerie::class)->ejecutar($paciente, Carbon::parse('2026-08-04 15:00'), 50, 'semanal', 1, 'programada');

    expect(Cobro::count())->toBe(0);
});

it('la transicion de programada a realizada arma sus cobros', function () {
    $paciente = Paciente::factory()->for($this->profesional)->create(['arancel' => 27000]);
    $sesion = Sesion::factory()->for($paciente)->programada()->create(['profesional_id' => $paciente->profesional_id]);

    app(ActualizarSesionAction::class)->cambiarEstado($sesion, 'realizada');

    expect($sesion->cobros()->count())->toBe(1);
    expect($sesion->cobros()->sum('monto'))->toBe(27000);
});

it('un cancel y despues realizar no duplica los cobros', function () {
    $paciente = Paciente::factory()->for($this->profesional)->create(['arancel' => 27000]);
    $sesion = Sesion::factory()->for($paciente)->programada()->create(['profesional_id' => $paciente->profesional_id]);
    $action = app(ActualizarSesionAction::class);

    $action->cambiarEstado($sesion, 'realizada'); // arma 1 cobro
    $action->cambiarEstado($sesion, 'cancelada'); // Etapa 1 no toca cobros
    $action->cambiarEstado($sesion, 'realizada'); // el valor ya estaba congelado: no recongela, no duplica

    expect($sesion->cobros()->count())->toBe(1);
});
