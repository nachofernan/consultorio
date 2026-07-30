<?php

use App\Actions\Facturas\EmitirFactura;
use App\Models\Cobro;
use App\Models\Financiador;
use App\Models\Paciente;
use App\Models\Sesion;
use App\Services\CuentaCorriente;

/*
|--------------------------------------------------------------------------
| Emitir factura a particular desde la ficha (D-028, D-029 Etapa 4)
|--------------------------------------------------------------------------
|
| El Action crea el comprobante del paciente y le ETIQUETA los bloques del paciente
| (financiador null) de las sesiones indicadas. Es un satelite: no toca la plata. Se
| prueba el etiquetado, que NO toca el bloque institucional de una sesion con copago
| (ese va en la factura de la OS), la guarda contra sesiones de otro paciente y el
| guardrail sagrado —emitir no mueve el saldo ni la invariante—.
|
| El bloque no nace con la sesion (D-034: la sesion realizada es una deuda, el usuario crea
| los bloques despues), asi que el helper crea a mano el bloque del paciente de cada sesion.
|
*/

beforeEach(function () {
    $this->emitir = app(EmitirFactura::class);
    $this->cc = app(CuentaCorriente::class);
});

/** Una sesion realizada del paciente con su bloque del paciente (particular: todo el valor). */
function sesionParticular(Paciente $paciente, int $valor): Sesion
{
    $sesion = Sesion::factory()->conEstado('realizada', $valor)->create([
        'paciente_id' => $paciente->id,
        'profesional_id' => $paciente->profesional_id,
    ]);
    Cobro::factory()->create([
        'profesional_id' => $paciente->profesional_id,
        'sesion_id' => $sesion->id,
        'financiador_id' => null,
        'monto' => $valor,
        'estado' => 'pendiente',
    ]);

    return $sesion;
}

it('emite la factura al paciente con sus bloques del paciente linkeados', function () {
    $paciente = Paciente::factory()->create();
    $a = sesionParticular($paciente, 10000);
    $b = sesionParticular($paciente, 8000);

    $factura = $this->emitir->ejecutar($paciente, now(), 'B-0001-00000042', collect([$a, $b]));

    expect($factura->paciente_id)->toBe($paciente->id)
        ->and($factura->financiador_id)->toBeNull()
        ->and($factura->numero)->toBe('B-0001-00000042')
        ->and($factura->monto())->toBe(18000);

    // Los bloques del paciente de esas sesiones quedaron etiquetados.
    expect(Cobro::where('sesion_id', $a->id)->whereNull('financiador_id')->first()->factura_id)->toBe($factura->id)
        ->and(Cobro::where('sesion_id', $b->id)->whereNull('financiador_id')->first()->factura_id)->toBe($factura->id);
});

it('no etiqueta el bloque institucional de una sesion con copago', function () {
    $paciente = Paciente::factory()->create();
    $financiador = Financiador::factory()->create([
        'profesional_id' => $paciente->profesional_id,
        'tipo' => 'obra_social',
    ]);
    $sesion = Sesion::factory()->conEstado('realizada', 20000)->create([
        'paciente_id' => $paciente->id,
        'profesional_id' => $paciente->profesional_id,
    ]);
    // Copago: bloque del paciente 6.000 + bloque institucional 14.000.
    $bloquePaciente = Cobro::factory()->create([
        'profesional_id' => $paciente->profesional_id,
        'sesion_id' => $sesion->id,
        'financiador_id' => null,
        'monto' => 6000,
        'estado' => 'pendiente',
    ]);
    $bloqueInstitucion = Cobro::factory()->create([
        'profesional_id' => $paciente->profesional_id,
        'sesion_id' => $sesion->id,
        'financiador_id' => $financiador->id,
        'monto' => 14000,
        'estado' => 'pendiente',
    ]);

    $factura = $this->emitir->ejecutar($paciente, now(), 'B-1', collect([$sesion]));

    expect($bloquePaciente->fresh()->factura_id)->toBe($factura->id)
        ->and($bloqueInstitucion->fresh()->factura_id)->toBeNull()
        // La factura del paciente solo suma la parte del paciente.
        ->and($factura->monto())->toBe(6000);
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
