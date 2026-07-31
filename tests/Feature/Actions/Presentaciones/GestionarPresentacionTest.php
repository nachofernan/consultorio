<?php

use App\Actions\Cobros\RegistrarCobro;
use App\Actions\Presentaciones\GestionarPresentacion;
use App\Models\Cobro;
use App\Models\Financiador;
use App\Models\Paciente;
use App\Models\Presentacion;
use App\Models\Profesional;
use App\Models\RegistroAuditoria;
use App\Models\Sesion;
use App\Models\User;
use App\Services\CuentaCorriente;

/*
|--------------------------------------------------------------------------
| Gestionar una presentacion: borrar el lote y saldar sus cobros (D-033)
|--------------------------------------------------------------------------
|
| El estado-etiqueta del lote se mueve en el modal de edicion (EditarPresentacion) y NO toca
| plata. Aca vive lo que si la toca: saldar() da vuelta —opcional, nunca automatico— los cobros
| PENDIENTES del lote via el embudo real RegistrarCobro (baja el saldo, audita). eliminar()
| suelta la etiqueta y borra la fila sin mover un peso. Se prueba contra el saldo real.
|
*/

beforeEach(function () {
    $this->profesional = Profesional::factory()->create();
    $this->actingAs(User::factory()->create(['profesional_id' => $this->profesional->id]));
    $this->action = new GestionarPresentacion;
    $this->registrar = new RegistrarCobro;
    $this->saldo = fn (Paciente $p) => app(CuentaCorriente::class)->saldo($p);
});

/**
 * Un cobro institucional (a cargo de $financiador) sobre una sesion realizada del paciente,
 * ya etiquetado en el lote $presentacion, en el estado pedido. La sesion vale lo mismo que el
 * cobro (imputacion entera de esa deuda a la institucion).
 */
function cobroEnLote(Paciente $paciente, Financiador $financiador, Presentacion $presentacion, int $monto, string $estado): Cobro
{
    $sesion = Sesion::factory()->conEstado('realizada', $monto)->create([
        'paciente_id' => $paciente->id,
        'profesional_id' => $paciente->profesional_id,
    ]);

    return Cobro::factory()->create([
        'sesion_id' => $sesion->id,
        'profesional_id' => $paciente->profesional_id,
        'financiador_id' => $financiador->id,
        'presentacion_id' => $presentacion->id,
        'monto' => $monto,
        'estado' => $estado,
        'medio_pago' => $estado === 'cobrado' ? 'transferencia' : null,
        'fecha_cobro' => $estado === 'cobrado' ? '2026-06-01' : null,
    ]);
}

function loteDe(Paciente $paciente, Financiador $financiador): Presentacion
{
    return Presentacion::factory()->create([
        'profesional_id' => $paciente->profesional_id,
        'paciente_id' => $paciente->id,
        'financiador_id' => $financiador->id,
    ]);
}

it('saldar el lote cobra solo los pendientes y baja el saldo', function () {
    $paciente = Paciente::factory()->create(['profesional_id' => $this->profesional->id]);
    $financiador = Financiador::factory()->create(['profesional_id' => $this->profesional->id]);
    $lote = loteDe($paciente, $financiador);

    $p1 = cobroEnLote($paciente, $financiador, $lote, 10000, 'pendiente');
    $p2 = cobroEnLote($paciente, $financiador, $lote, 15000, 'pendiente');
    // Un condonado en el mismo lote: ya esta fuera de la deuda y saldar NO debe tocarlo.
    $condonado = cobroEnLote($paciente, $financiador, $lote, 5000, 'condonado');

    // Deuda 30000 (10+15+5) menos lo condonado 5000 = 25000 (los dos pendientes).
    expect(($this->saldo)($paciente))->toBe(25000);

    $saldados = $this->action->saldar($lote, 'transferencia', '2026-07-25', $this->registrar);

    expect($saldados)->toBe(2)
        ->and($p1->fresh()->estado)->toBe('cobrado')
        ->and($p1->fresh()->medio_pago)->toBe('transferencia')
        ->and($p1->fresh()->fecha_cobro->format('Y-m-d'))->toBe('2026-07-25')
        ->and($p2->fresh()->estado)->toBe('cobrado')
        // El condonado sigue intacto: ni estado ni fecha se pisan.
        ->and($condonado->fresh()->estado)->toBe('condonado')
        // Entraron los dos pendientes: la deuda queda saldada.
        ->and(($this->saldo)($paciente))->toBe(0);

    // Cada pendiente saldado deja su rastro de estado (el embudo audita).
    expect(RegistroAuditoria::where('campo', 'estado')->where('valor_nuevo', 'cobrado')->count())->toBe(2);
});

it('saldar un lote sin pendientes no mueve nada', function () {
    $paciente = Paciente::factory()->create(['profesional_id' => $this->profesional->id]);
    $financiador = Financiador::factory()->create(['profesional_id' => $this->profesional->id]);
    $lote = loteDe($paciente, $financiador);

    cobroEnLote($paciente, $financiador, $lote, 10000, 'cobrado');
    cobroEnLote($paciente, $financiador, $lote, 5000, 'condonado');

    // 15000 de deuda, 15000 ya resueltos (cobrado + condonado): al dia.
    expect(($this->saldo)($paciente))->toBe(0);

    $saldados = $this->action->saldar($lote, 'transferencia', '2026-07-25', $this->registrar);

    expect($saldados)->toBe(0)
        ->and(($this->saldo)($paciente))->toBe(0)
        // No hubo movimiento de estado: nada que auditar.
        ->and(RegistroAuditoria::where('campo', 'estado')->count())->toBe(0);
});

it('borrar un lote suelta sus cobros y no mueve el saldo', function () {
    $paciente = Paciente::factory()->create(['profesional_id' => $this->profesional->id]);
    $financiador = Financiador::factory()->create(['profesional_id' => $this->profesional->id]);
    $lote = loteDe($paciente, $financiador);

    $pendiente = cobroEnLote($paciente, $financiador, $lote, 10000, 'pendiente');
    $cobrado = cobroEnLote($paciente, $financiador, $lote, 8000, 'cobrado');

    // Deuda 18000 menos 8000 cobrado = 10000.
    expect(($this->saldo)($paciente))->toBe(10000);

    $this->action->eliminar($lote);

    expect(Presentacion::find($lote->id))->toBeNull()
        // Los cobros siguen existiendo, solo se les cae la etiqueta.
        ->and($pendiente->fresh()->presentacion_id)->toBeNull()
        ->and($pendiente->fresh()->estado)->toBe('pendiente')
        ->and($cobrado->fresh()->presentacion_id)->toBeNull()
        ->and($cobrado->fresh()->estado)->toBe('cobrado')
        // Borrar la etiqueta no mueve un peso.
        ->and(($this->saldo)($paciente))->toBe(10000);
});
