<?php

use App\Models\Cobro;
use App\Models\Factura;
use App\Models\Financiador;
use App\Models\Paciente;
use App\Models\Sesion;

/*
|--------------------------------------------------------------------------
| Factura: comprobante fiscal satelite, ETIQUETA de bloques (D-028, D-029 Etapa 4)
|--------------------------------------------------------------------------
|
| La factura no guarda plata: deriva su monto de la Σ de los COBROS (bloques) que
| etiqueta via cobros.factura_id. Cada bloque ya es plata de un solo receptor —el del
| comprobante—, asi que sumar sus montos ES el monto. Se prueba que suma sus bloques
| (del paciente o institucionales) y que un bloque de otra factura no cuenta.
|
*/

/** Un bloque colgado de una sesion, opcionalmente ya etiquetado con una factura. */
function bloqueConFactura(Sesion $sesion, ?int $financiadorId, int $monto, ?int $facturaId): Cobro
{
    return Cobro::factory()->create([
        'profesional_id' => $sesion->profesional_id,
        'sesion_id' => $sesion->id,
        'financiador_id' => $financiadorId,
        'monto' => $monto,
        'estado' => 'pendiente',
        'factura_id' => $facturaId,
    ]);
}

it('el monto de una factura a particular suma sus bloques del paciente', function () {
    $paciente = Paciente::factory()->create();
    $factura = Factura::factory()->create([
        'profesional_id' => $paciente->profesional_id,
        'paciente_id' => $paciente->id,
        'financiador_id' => null,
    ]);

    $s1 = Sesion::factory()->conEstado('realizada', 10000)->create([
        'paciente_id' => $paciente->id,
        'profesional_id' => $paciente->profesional_id,
    ]);
    $s2 = Sesion::factory()->conEstado('realizada', 8000)->create([
        'paciente_id' => $paciente->id,
        'profesional_id' => $paciente->profesional_id,
    ]);
    bloqueConFactura($s1, null, 10000, $factura->id);
    bloqueConFactura($s2, null, 8000, $factura->id);

    expect($factura->monto())->toBe(18000);
});

it('el monto de una factura a financiador suma sus bloques institucionales', function () {
    $paciente = Paciente::factory()->create();
    $financiador = Financiador::factory()->create([
        'profesional_id' => $paciente->profesional_id,
        'tipo' => 'obra_social',
    ]);
    $factura = Factura::factory()->create([
        'profesional_id' => $paciente->profesional_id,
        'paciente_id' => null,
        'financiador_id' => $financiador->id,
    ]);

    $s = Sesion::factory()->conEstado('realizada', 12000)->create([
        'paciente_id' => $paciente->id,
        'profesional_id' => $paciente->profesional_id,
    ]);
    bloqueConFactura($s, $financiador->id, 12000, $factura->id);

    expect($factura->monto())->toBe(12000);
});

it('un bloque de otra factura no suma', function () {
    $paciente = Paciente::factory()->create();
    $factura = Factura::factory()->create([
        'profesional_id' => $paciente->profesional_id,
        'paciente_id' => $paciente->id,
        'financiador_id' => null,
    ]);

    $s = Sesion::factory()->conEstado('realizada', 10000)->create([
        'paciente_id' => $paciente->id,
        'profesional_id' => $paciente->profesional_id,
    ]);
    bloqueConFactura($s, null, 10000, $factura->id);
    // Un bloque sin comprobante no pertenece a esta factura: no suma.
    bloqueConFactura($s, null, 5000, null);

    expect($factura->monto())->toBe(10000);
});
