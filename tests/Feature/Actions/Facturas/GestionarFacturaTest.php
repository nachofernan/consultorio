<?php

use App\Actions\Cobros\RegistrarCobro;
use App\Actions\Facturas\EmitirFactura;
use App\Actions\Facturas\GestionarFactura;
use App\Models\Cobro;
use App\Models\Paciente;
use App\Models\RegistroAuditoria;
use App\Models\Sesion;
use App\Services\CuentaCorriente;

/*
|--------------------------------------------------------------------------
| Gestionar una factura particular: saldar sus cobros pendientes (D-028)
|--------------------------------------------------------------------------
|
| El estado-etiqueta de la factura (creada -> presentada -> cobrada) se mueve en el modal de
| edicion (EditarFactura) y NO toca plata. Aca vive lo que si la toca: saldar() da vuelta
| —opcional, nunca automatico— los cobros PENDIENTES que agrupa la factura via el embudo real
| RegistrarCobro (baja el saldo, audita). Gemelo de GestionarPresentacionTest. Se prueba contra
| el saldo real.
|
*/

beforeEach(function () {
    $this->action = new GestionarFactura;
    $this->emitir = app(EmitirFactura::class);
    $this->registrar = new RegistrarCobro;
    $this->cc = app(CuentaCorriente::class);
});

/** Una sesion realizada del paciente con su bloque del paciente en el estado pedido. */
function sesionConBloqueEnEstado(Paciente $paciente, int $monto, string $estado): Sesion
{
    $sesion = Sesion::factory()->conEstado('realizada', $monto)->create([
        'paciente_id' => $paciente->id,
        'profesional_id' => $paciente->profesional_id,
    ]);

    Cobro::factory()->create([
        'profesional_id' => $paciente->profesional_id,
        'sesion_id' => $sesion->id,
        'financiador_id' => null,
        'monto' => $monto,
        'estado' => $estado,
        'medio_pago' => $estado === 'cobrado' ? 'transferencia' : null,
        'fecha_cobro' => $estado === 'cobrado' ? '2026-06-01' : null,
    ]);

    return $sesion;
}

it('saldar la factura cobra solo los pendientes y baja el saldo', function () {
    $paciente = Paciente::factory()->create();
    $a = sesionConBloqueEnEstado($paciente, 10000, 'pendiente');
    $b = sesionConBloqueEnEstado($paciente, 15000, 'pendiente');
    // Un condonado en la misma factura: ya esta fuera de la deuda y saldar NO debe tocarlo.
    $condonada = sesionConBloqueEnEstado($paciente, 5000, 'condonado');

    $factura = $this->emitir->ejecutar($paciente, now(), 'B-1', collect([$a, $b, $condonada]));

    $bloque = fn (Sesion $s) => Cobro::where('sesion_id', $s->id)->whereNull('financiador_id')->first();

    // Deuda 30000 (10+15+5) menos lo condonado 5000 = 25000 (los dos pendientes).
    expect($this->cc->saldo($paciente))->toBe(25000);

    $saldados = $this->action->saldar($factura, 'transferencia', '2026-07-25', $this->registrar);

    expect($saldados)->toBe(2)
        ->and($bloque($a)->estado)->toBe('cobrado')
        ->and($bloque($a)->medio_pago)->toBe('transferencia')
        ->and($bloque($a)->fecha_cobro->format('Y-m-d'))->toBe('2026-07-25')
        ->and($bloque($b)->estado)->toBe('cobrado')
        // El condonado sigue intacto: ni estado ni fecha se pisan.
        ->and($bloque($condonada)->estado)->toBe('condonado')
        // Entraron los dos pendientes: la deuda queda saldada.
        ->and($this->cc->saldo($paciente))->toBe(0);

    // Cada pendiente saldado deja su rastro de estado (el embudo audita).
    expect(RegistroAuditoria::where('campo', 'estado')->where('valor_nuevo', 'cobrado')->count())->toBe(2);
});

it('saldar una factura sin pendientes no mueve nada', function () {
    $paciente = Paciente::factory()->create();
    $cobrada = sesionConBloqueEnEstado($paciente, 10000, 'cobrado');
    $condonada = sesionConBloqueEnEstado($paciente, 5000, 'condonado');

    $factura = $this->emitir->ejecutar($paciente, now(), 'B-1', collect([$cobrada, $condonada]));

    // 15000 de deuda, 15000 ya resueltos (cobrado + condonado): al dia.
    expect($this->cc->saldo($paciente))->toBe(0);

    $saldados = $this->action->saldar($factura, 'transferencia', '2026-07-25', $this->registrar);

    expect($saldados)->toBe(0)
        ->and($this->cc->saldo($paciente))->toBe(0)
        // No hubo movimiento de estado: nada que auditar.
        ->and(RegistroAuditoria::where('campo', 'estado')->count())->toBe(0);
});
