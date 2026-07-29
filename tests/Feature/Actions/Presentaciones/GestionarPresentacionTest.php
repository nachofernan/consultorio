<?php

use App\Actions\Presentaciones\GestionarPresentacion;
use App\Models\Factura;
use App\Models\Financiador;
use App\Models\Paciente;
use App\Models\Pago;
use App\Models\Presentacion;
use App\Models\Sesion;
use App\Services\CuentaCorriente;

/*
|--------------------------------------------------------------------------
| Gestionar presentacion / circuito de fechas + cobro (D-025, paso 2c)
|--------------------------------------------------------------------------
|
| La Action avanza el estado_gestion del lote y carga sus fechas. Solo un paso
| toca la plata —registrarCobro crea el Pago origen=financiador que baja
| pendienteInstitucion—; el resto es seguimiento. Se prueban las transiciones,
| las guardas de orden, el cobro (total y parcial) y el guardrail de plata: el
| cobro no rompe la invariante saldo == deudaPaciente + pendienteInstitucion.
|
*/

beforeEach(function () {
    $this->gestionar = app(GestionarPresentacion::class);
    $this->cc = app(CuentaCorriente::class);

    $this->paciente = Paciente::factory()->create();
    $this->financiador = Financiador::factory()->create([
        'profesional_id' => $this->paciente->profesional_id,
        'tipo' => 'obra_social',
    ]);
    $this->presentacion = Presentacion::factory()->create([
        'profesional_id' => $this->paciente->profesional_id,
        'financiador_id' => $this->financiador->id,
        'paciente_id' => $this->paciente->id,
    ]);
});

/**
 * Una sesion realizada del lote, obra social (copago 0 = todo a cargo de la institucion),
 * para que la parte institucional sea el valor entero y pendienteInstitucion la cuente.
 */
function sesionCobrable(Presentacion $presentacion, int $valor): Sesion
{
    return Sesion::factory()->conEstado('realizada', $valor)->create([
        'paciente_id' => $presentacion->paciente_id,
        'profesional_id' => $presentacion->profesional_id,
        'presentacion_id' => $presentacion->id,
        'copago_snapshot' => 0,
    ]);
}

it('facturar crea la factura, linkea las sesiones y avanza a facturado', function () {
    $sesion = sesionCobrable($this->presentacion, 10000);

    $this->gestionar->facturar($this->presentacion, now(), 'A-0001-00012345');

    $p = $this->presentacion->fresh();
    expect($p->estado_gestion)->toBe('facturado')
        ->and($p->factura_id)->not->toBeNull()
        ->and($p->factura->numero)->toBe('A-0001-00012345')
        ->and($p->factura->financiador_id)->toBe($this->financiador->id)
        ->and($p->factura->fecha_emision)->not->toBeNull()
        ->and($sesion->fresh()->factura_id)->toBe($p->factura_id);
});

it('re-facturar corrige el nro sin duplicar la factura', function () {
    $this->gestionar->facturar($this->presentacion, now(), 'MAL');
    $facturaId = $this->presentacion->fresh()->factura_id;

    $this->gestionar->facturar($this->presentacion, now(), 'BIEN');

    $p = $this->presentacion->fresh();
    expect($p->factura_id)->toBe($facturaId)
        ->and($p->factura->numero)->toBe('BIEN')
        ->and($p->estado_gestion)->toBe('facturado')
        ->and(Factura::count())->toBe(1);
});

it('presentar carga la fecha y avanza a presentado', function () {
    $this->gestionar->facturar($this->presentacion, now(), 'A-1');
    $this->gestionar->presentar($this->presentacion, now());

    $p = $this->presentacion->fresh();
    expect($p->estado_gestion)->toBe('presentado')
        ->and($p->fecha_presentacion)->not->toBeNull();
});

it('presentar sin facturar se bloquea', function () {
    expect(fn () => $this->gestionar->presentar($this->presentacion, now()))
        ->toThrow(RuntimeException::class);
});

it('registrar cobro crea el pago institucional y baja el pendiente', function () {
    sesionCobrable($this->presentacion, 10000); // institucion 10000
    $this->gestionar->facturar($this->presentacion, now(), 'A-1');
    expect($this->cc->pendienteInstitucion($this->paciente))->toBe(10000);

    $pago = $this->gestionar->registrarCobro($this->presentacion, 10000, now());

    expect($pago)->toBeInstanceOf(Pago::class)
        ->and($pago->origen)->toBe('financiador')
        ->and($pago->presentacion_id)->toBe($this->presentacion->id)
        ->and($pago->sesion_id)->toBeNull()
        ->and($this->presentacion->fresh()->estado_gestion)->toBe('cobrado')
        ->and($this->presentacion->fresh()->fecha_cobro_real)->not->toBeNull()
        ->and($this->cc->pendienteInstitucion($this->paciente))->toBe(0);
})->skip('IN-BETWEEN D-029 (Etapa 2->3): registrarCobro escribe un `pago` institucional, que ya '
    .'no mueve el pendiente (el saldo se deriva de los cobros). El circuito de OS se rehace sobre '
    .'cobros en la Etapa 3.');

it('un cobro parcial deja el resto pendiente', function () {
    sesionCobrable($this->presentacion, 10000);
    $this->gestionar->facturar($this->presentacion, now(), 'A-1');

    $this->gestionar->registrarCobro($this->presentacion, 6000, now());

    // La plata que baja el pendiente es la que entro (6000), no la facturada (10000).
    expect($this->cc->pendienteInstitucion($this->paciente))->toBe(4000);
})->skip('IN-BETWEEN D-029 (Etapa 2->3): registrarCobro escribe un `pago` institucional, que ya '
    .'no mueve el pendiente (el saldo se deriva de los cobros). El circuito de OS se rehace sobre '
    .'cobros en la Etapa 3.');

it('el cobro no rompe la invariante saldo == deuda + pendiente', function () {
    sesionCobrable($this->presentacion, 10000);
    $this->gestionar->facturar($this->presentacion, now(), 'A-1');
    $this->gestionar->registrarCobro($this->presentacion, 10000, now());

    $saldo = $this->cc->saldo($this->paciente);
    $deuda = $this->cc->deudaPaciente($this->paciente);
    $pendiente = $this->cc->pendienteInstitucion($this->paciente);

    expect($deuda + $pendiente)->toBe($saldo);
});

it('cobrar sin facturar se bloquea', function () {
    expect(fn () => $this->gestionar->registrarCobro($this->presentacion, 10000, now()))
        ->toThrow(RuntimeException::class);
});

it('cobrar un lote rechazado se bloquea', function () {
    $this->gestionar->facturar($this->presentacion, now(), 'A-1');
    $this->gestionar->rechazar($this->presentacion);

    expect(fn () => $this->gestionar->registrarCobro($this->presentacion, 10000, now()))
        ->toThrow(RuntimeException::class);
});

it('rechazar marca el estado y no mueve la plata', function () {
    sesionCobrable($this->presentacion, 10000);
    $this->gestionar->facturar($this->presentacion, now(), 'A-1');
    $pendienteAntes = $this->cc->pendienteInstitucion($this->paciente);

    $this->gestionar->rechazar($this->presentacion, 'documentación incompleta');

    $p = $this->presentacion->fresh();
    expect($p->estado_gestion)->toBe('rechazado')
        ->and($p->observaciones)->toBe('documentación incompleta')
        ->and($this->cc->pendienteInstitucion($this->paciente))->toBe($pendienteAntes);
});

it('rechazar un lote cobrado se bloquea', function () {
    sesionCobrable($this->presentacion, 10000);
    $this->gestionar->facturar($this->presentacion, now(), 'A-1');
    $this->gestionar->registrarCobro($this->presentacion, 10000, now());

    expect(fn () => $this->gestionar->rechazar($this->presentacion))
        ->toThrow(RuntimeException::class);
});
