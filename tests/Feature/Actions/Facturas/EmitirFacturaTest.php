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
| (financiador null) de las sesiones indicadas. Es un satelite: no toca la plata. Su monto
| es libre (D-028 revisado): se prueba que sin monto explicito lo precarga con la Σ de los
| bloques, y que con uno lo guarda tal cual aunque no coincida. Ademas: el etiquetado, que
| NO toca el bloque institucional de una sesion con copago (ese va en la factura de la OS),
| la guarda contra sesiones de otro paciente y el guardrail sagrado —emitir, incluso con un
| monto divergente, no mueve el saldo ni la invariante—.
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
        ->and($factura->numero)->toBe('B-0001-00000042');

    // Los bloques del paciente de esas sesiones quedaron etiquetados.
    expect(Cobro::where('sesion_id', $a->id)->whereNull('financiador_id')->first()->factura_id)->toBe($factura->id)
        ->and(Cobro::where('sesion_id', $b->id)->whereNull('financiador_id')->first()->factura_id)->toBe($factura->id);
});

it('precarga el monto con la suma de los bloques cuando no se pasa uno', function () {
    $paciente = Paciente::factory()->create();
    $a = sesionParticular($paciente, 10000);
    $b = sesionParticular($paciente, 8000);

    // Sin $monto: el Action lo precarga con la Σ de los bloques del paciente que etiqueta.
    $factura = $this->emitir->ejecutar($paciente, now(), null, collect([$a, $b]));

    expect($factura->monto)->toBe(18000);
});

it('guarda el monto libre que se le pasa aunque no coincida con los bloques', function () {
    $paciente = Paciente::factory()->create();
    $sesion = sesionParticular($paciente, 20000);

    // La OS le devuelve al paciente hasta 15.000: el comprobante dice 15.000 aunque la sesion
    // valga 20.000. Satelite: guarda lo que el usuario escribe, no la suma.
    $factura = $this->emitir->ejecutar($paciente, now(), 'B-1', collect([$sesion]), 15000);

    expect($factura->monto)->toBe(15000);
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
        // La factura del paciente solo precarga la parte del paciente (el copago), no el total.
        ->and($factura->monto)->toBe(6000);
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

    // Incluso con un monto divergente (la factura "miente" 3.000 sobre una sesion de 10.000),
    // el saldo real —que sale de sesiones y cobros, no de la factura— no se mueve.
    $this->emitir->ejecutar($paciente, now(), 'B-1', collect([$sesion]), 3000);

    expect($this->cc->saldo($paciente))->toBe($saldoAntes)
        ->and($this->cc->deudaPaciente($paciente))->toBe($deudaAntes)
        ->and($this->cc->saldo($paciente))
        ->toBe($this->cc->deudaPaciente($paciente) + $this->cc->pendienteInstitucion($paciente));
});
