<?php

use App\Actions\Facturas\EmitirFactura;
use App\Models\Paciente;
use App\Models\Sesion;
use App\Services\CuentaCorriente;

/*
|--------------------------------------------------------------------------
| Emitir factura a particular desde la ficha (D-028)
|--------------------------------------------------------------------------
|
| El Action crea el comprobante del paciente y le linkea sus sesiones. Es un
| satelite: no toca la plata. Se prueba el linkeo, la guarda contra sesiones de
| otro paciente y el guardrail sagrado —emitir no mueve el saldo ni la invariante
| saldo == deudaPaciente + pendienteInstitucion—.
|
*/

beforeEach(function () {
    $this->emitir = app(EmitirFactura::class);
    $this->cc = app(CuentaCorriente::class);
});

function sesionParticular(Paciente $paciente, int $valor): Sesion
{
    // Sin copago: el particular paga todo (partePaciente = valor via fallback).
    return Sesion::factory()->conEstado('realizada', $valor)->create([
        'paciente_id' => $paciente->id,
        'profesional_id' => $paciente->profesional_id,
    ]);
}

it('emite la factura al paciente con sus sesiones linkeadas', function () {
    $paciente = Paciente::factory()->create();
    $a = sesionParticular($paciente, 10000);
    $b = sesionParticular($paciente, 8000);

    $factura = $this->emitir->ejecutar($paciente, now(), 'B-0001-00000042', collect([$a, $b]));

    expect($factura->paciente_id)->toBe($paciente->id)
        ->and($factura->financiador_id)->toBeNull()
        ->and($factura->numero)->toBe('B-0001-00000042')
        ->and($a->fresh()->factura_id)->toBe($factura->id)
        ->and($b->fresh()->factura_id)->toBe($factura->id)
        ->and($factura->monto())->toBe(18000);
});

it('rechaza una sesion de otro paciente', function () {
    $paciente = Paciente::factory()->create();
    $otro = Paciente::factory()->create(['profesional_id' => $paciente->profesional_id]);
    $ajena = sesionParticular($otro, 5000);

    expect(fn () => $this->emitir->ejecutar($paciente, now(), 'X', collect([$ajena])))
        ->toThrow(InvalidArgumentException::class);
});

it('no mueve el saldo ni la invariante del paciente al emitir', function () {
    $paciente = Paciente::factory()->create();
    $sesion = sesionParticular($paciente, 10000);

    $saldoAntes = $this->cc->saldo($paciente);
    $deudaAntes = $this->cc->deudaPaciente($paciente);

    $this->emitir->ejecutar($paciente, now(), 'B-1', collect([$sesion]));

    expect($this->cc->saldo($paciente))->toBe($saldoAntes)
        ->and($this->cc->deudaPaciente($paciente))->toBe($deudaAntes)
        ->and($this->cc->saldo($paciente))
        ->toBe($this->cc->deudaPaciente($paciente) + $this->cc->pendienteInstitucion($paciente));
});
