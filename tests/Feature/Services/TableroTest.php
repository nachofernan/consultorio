<?php

use App\Models\Cobro;
use App\Models\Financiador;
use App\Models\Paciente;
use App\Models\Pago;
use App\Models\Profesional;
use App\Models\Sesion;
use App\Models\User;
use App\Services\Tablero;
use Illuminate\Support\Carbon;

/*
|--------------------------------------------------------------------------
| Tablero: la plata agregada de todos los pacientes (axiomas 1 y 2, D-029)
|--------------------------------------------------------------------------
|
| Flujos del mes (cobrado/facturado) + acumulados de cuenta corriente (me deben /
| pendiente de instituciones) + lista de deudores. La cuenta corriente se apoya en
| CuentaCorriente, que desde la Etapa 2 deriva el saldo de los COBROS 'pendiente'
| (D-029), no de sesiones+pagos. Por eso los escenarios se arman con cobros.
|
| Sin auth el global scope no filtra (opera sobre todos los tenants a proposito),
| asi que cada test crea solo sus filas; el aislamiento se prueba aparte con actingAs.
|
| DIFERIDO: los tests del saldo A FAVOR por ANTICIPO estan skippeados: el cobro sin sesion
| no se modela todavia (y estos dos aun arman el viejo Pago, ya borrado). El a-favor por
| SOBREPAGO de una sesion SI es real (imputar de mas deja el saldo negativo, D-035; cubierto
| en CuentaCorrienteTest); lo diferido es solo la via anticipo. Vuelve con la cabeza del
| adelanto (ver D-029).
|
*/

beforeEach(function () {
    $this->tablero = app(Tablero::class);
    $this->mes = Carbon::create(2026, 7, 15);
});

/**
 * Crea un paciente que DEBE `$debe` a traves de una sesion realizada partida en cobros
 * (D-029): un cobro 'cobrado' por lo que ya entro y un cobro 'pendiente' por el resto,
 * como el split de un parcial. Fechas dentro del mes del test.
 */
function pacienteConMovimiento(int $valorSesion, ?int $pagado = null): Paciente
{
    $paciente = Paciente::factory()->create();

    $sesion = Sesion::factory()->conEstado('realizada', $valorSesion)->create([
        'paciente_id' => $paciente->id,
        'profesional_id' => $paciente->profesional_id,
        'fecha_hora' => Carbon::create(2026, 7, 10, 12),
    ]);

    $pagado ??= 0;

    if ($pagado > 0) {
        Cobro::factory()->create([
            'profesional_id' => $paciente->profesional_id,
            'sesion_id' => $sesion->id,
            'monto' => $pagado,
            'estado' => 'cobrado',
        ]);
    }

    $pendiente = $valorSesion - $pagado;
    if ($pendiente > 0) {
        Cobro::factory()->create([
            'profesional_id' => $paciente->profesional_id,
            'sesion_id' => $sesion->id,
            'monto' => $pendiente,
            'estado' => 'pendiente',
        ]);
    }

    return $paciente;
}

it('cobrado del mes suma solo los cobros de ese mes', function () {
    $sesion = Sesion::factory()->conEstado('realizada', 200000)->create([
        'fecha_hora' => Carbon::create(2026, 7, 3, 9),
    ]);

    Cobro::factory()->create([
        'profesional_id' => $sesion->profesional_id,
        'sesion_id' => $sesion->id,
        'monto' => 8000,
        'estado' => 'cobrado',
        'fecha_cobro' => '2026-07-05',
    ]);
    Cobro::factory()->create([
        'profesional_id' => $sesion->profesional_id,
        'sesion_id' => $sesion->id,
        'monto' => 2000,
        'estado' => 'cobrado',
        'fecha_cobro' => '2026-07-28',
    ]);
    // Fuera del mes: no cuenta.
    Cobro::factory()->create([
        'profesional_id' => $sesion->profesional_id,
        'sesion_id' => $sesion->id,
        'monto' => 99000,
        'estado' => 'cobrado',
        'fecha_cobro' => '2026-06-30',
    ]);
    // Pendiente dentro del mes: todavia no entro, no cuenta.
    Cobro::factory()->create([
        'profesional_id' => $sesion->profesional_id,
        'sesion_id' => $sesion->id,
        'monto' => 50000,
        'estado' => 'pendiente',
        'fecha_cobro' => null,
    ]);

    expect($this->tablero->cobradoEnMes($this->mes))->toBe(10000);
});

it('facturado del mes suma solo las sesiones con saldo de ese mes', function () {
    $paciente = Paciente::factory()->create();

    Sesion::factory()->conEstado('realizada', 10000)->create([
        'paciente_id' => $paciente->id,
        'profesional_id' => $paciente->profesional_id,
        'fecha_hora' => Carbon::create(2026, 7, 3, 9),
    ]);
    Sesion::factory()->conEstado('realizada', 5000)->create([
        'paciente_id' => $paciente->id,
        'profesional_id' => $paciente->profesional_id,
        'fecha_hora' => Carbon::create(2026, 7, 20, 9),
    ]);
    // Programada: no genera saldo, no se factura.
    Sesion::factory()->conEstado('programada', null)->create([
        'paciente_id' => $paciente->id,
        'profesional_id' => $paciente->profesional_id,
        'fecha_hora' => Carbon::create(2026, 7, 22, 9),
    ]);
    // Realizada pero de otro mes: no cuenta.
    Sesion::factory()->conEstado('realizada', 99000)->create([
        'paciente_id' => $paciente->id,
        'profesional_id' => $paciente->profesional_id,
        'fecha_hora' => Carbon::create(2026, 6, 28, 9),
    ]);

    expect($this->tablero->facturadoEnMes($this->mes))->toBe(15000);
});

it('me deben suma solo los saldos deudores', function () {
    pacienteConMovimiento(10000, 4000); // debe 6000
    pacienteConMovimiento(8000, 8000);  // al dia
    pacienteConMovimiento(5000);        // debe 5000

    $panorama = $this->tablero->panorama($this->mes);

    expect($panorama['deudaTotal'])->toBe(11000);
});

it('a favor suma los saldos negativos', function () {
    pacienteConMovimiento(10000, 4000); // debe 6000
    // Anticipo puro: pago sin sesion que genere saldo -> saldo a favor.
    $anticipador = Paciente::factory()->create();
    Pago::factory()->create([
        'paciente_id' => $anticipador->id,
        'profesional_id' => $anticipador->profesional_id,
        'monto' => 3000,
        'fecha' => '2026-07-08',
    ]);

    $panorama = $this->tablero->panorama($this->mes);

    expect($panorama['aFavorTotal'])->toBe(3000);
})->skip('DIFERIDO a-favor por ANTICIPO: el cobro sin sesion no se modela aun (este test aun arma '
    .'un Pago, ya borrado). El a-favor por sobrepago de una sesion si es real (D-035); vuelve la via '
    .'anticipo con la cabeza del adelanto, que colisiona con el ciclo sesion<->cobro (ver D-029).');

it('un saldo a favor no descuenta de la deuda total', function () {
    pacienteConMovimiento(10000); // debe 10000
    // Otro paciente con 3000 a favor: NO debe bajar la deuda del primero.
    $anticipador = Paciente::factory()->create();
    Pago::factory()->create([
        'paciente_id' => $anticipador->id,
        'profesional_id' => $anticipador->profesional_id,
        'monto' => 3000,
        'fecha' => '2026-07-08',
    ]);

    $panorama = $this->tablero->panorama($this->mes);

    expect($panorama['deudaTotal'])->toBe(10000)
        ->and($panorama['aFavorTotal'])->toBe(3000);
})->skip('DIFERIDO a-favor por ANTICIPO: el cobro sin sesion no se modela aun (este test aun arma '
    .'un Pago, ya borrado). El a-favor por sobrepago de una sesion si es real (D-035). Vuelve la via '
    .'anticipo con la cabeza del adelanto (ver D-029).');

it('los deudores salen ordenados de mayor a menor', function () {
    pacienteConMovimiento(5000);  // debe 5000
    pacienteConMovimiento(20000); // debe 20000
    pacienteConMovimiento(8000, 8000); // al dia: no aparece
    pacienteConMovimiento(12000); // debe 12000

    $deudores = $this->tablero->panorama($this->mes)['deudores'];

    expect($deudores)->toHaveCount(3)
        ->and($deudores->pluck('saldo')->all())->toBe([20000, 12000, 5000]);
});

it('el pendiente de instituciones suma la parte institucional de las sesiones', function () {
    $paciente = Paciente::factory()->create();
    $institucion = Financiador::factory()->create(['profesional_id' => $paciente->profesional_id]);
    // Sesión partida en dos cobros (D-029): 3000 pendiente del paciente, 7000 pendiente
    // de la institución.
    $sesion = Sesion::factory()->conEstado('realizada', 10000)->create([
        'paciente_id' => $paciente->id,
        'profesional_id' => $paciente->profesional_id,
        'fecha_hora' => Carbon::create(2026, 7, 10, 12),
    ]);
    Cobro::factory()->create([
        'profesional_id' => $paciente->profesional_id,
        'sesion_id' => $sesion->id,
        'financiador_id' => null,
        'monto' => 3000,
        'estado' => 'pendiente',
    ]);
    Cobro::factory()->create([
        'profesional_id' => $paciente->profesional_id,
        'sesion_id' => $sesion->id,
        'financiador_id' => $institucion->id,
        'monto' => 7000,
        'estado' => 'pendiente',
    ]);

    $panorama = $this->tablero->panorama($this->mes);

    // "Me deben los pacientes" cuenta solo la parte del paciente; el resto va al pendiente
    // institucional.
    expect($panorama['deudaTotal'])->toBe(3000)
        ->and($panorama['pendienteInstituciones'])->toBe(7000);
});

it('el panorama no cuenta pacientes de otro profesional', function () {
    // Profesional propio, con un deudor de 10000.
    $profesional = Profesional::factory()->create();
    $user = User::factory()->create(['profesional_id' => $profesional->id]);
    $mio = Paciente::factory()->create(['profesional_id' => $profesional->id]);
    $sesionMia = Sesion::factory()->conEstado('realizada', 10000)->create([
        'paciente_id' => $mio->id,
        'profesional_id' => $mio->profesional_id,
        'fecha_hora' => Carbon::create(2026, 7, 10, 12),
    ]);
    Cobro::factory()->create([
        'profesional_id' => $mio->profesional_id,
        'sesion_id' => $sesionMia->id,
        'monto' => 10000,
        'estado' => 'pendiente',
    ]);

    // Paciente ajeno con una deuda enorme: no debe filtrarse.
    $ajeno = Paciente::factory()->create();
    $sesionAjena = Sesion::factory()->conEstado('realizada', 99000)->create([
        'paciente_id' => $ajeno->id,
        'profesional_id' => $ajeno->profesional_id,
        'fecha_hora' => Carbon::create(2026, 7, 10, 12),
    ]);
    Cobro::factory()->create([
        'profesional_id' => $ajeno->profesional_id,
        'sesion_id' => $sesionAjena->id,
        'monto' => 99000,
        'estado' => 'pendiente',
    ]);

    $this->actingAs($user);
    $panorama = $this->tablero->panorama($this->mes);

    // Ojo: el global scope filtra por el user logueado. Con actingAs, solo el propio.
    expect($panorama['deudaTotal'])->toBe(10000)
        ->and($panorama['deudores'])->toHaveCount(1);
});
