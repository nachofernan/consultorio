<?php

use App\Models\Factura;
use App\Models\Financiador;
use App\Models\Paciente;
use App\Models\Sesion;

/*
|--------------------------------------------------------------------------
| Factura: comprobante fiscal satelite (D-028)
|--------------------------------------------------------------------------
|
| La factura no guarda plata: deriva su monto de la PARTE DEL RECEPTOR de las
| sesiones que agrupa (partePaciente si es a un paciente, parteInstitucion si es
| a un financiador), filtrando las que generan saldo. Se prueba que suma la parte
| correcta segun el receptor y que ignora lo que no genera saldo.
|
*/

it('el monto de una factura a particular suma la parte del paciente', function () {
    $paciente = Paciente::factory()->create();
    $factura = Factura::factory()->create([
        'profesional_id' => $paciente->profesional_id,
        'paciente_id' => $paciente->id,
        'financiador_id' => null,
    ]);

    // Particular: sin copago, paga todo (partePaciente = valor via fallback).
    Sesion::factory()->conEstado('realizada', 10000)->create([
        'paciente_id' => $paciente->id,
        'profesional_id' => $paciente->profesional_id,
        'factura_id' => $factura->id,
    ]);
    Sesion::factory()->conEstado('realizada', 8000)->create([
        'paciente_id' => $paciente->id,
        'profesional_id' => $paciente->profesional_id,
        'factura_id' => $factura->id,
    ]);

    expect($factura->monto())->toBe(18000);
});

it('el monto de una factura a financiador suma la parte institucional', function () {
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

    // Obra social: copago 0 => toda la sesion es parte institucional.
    Sesion::factory()->conEstado('realizada', 12000)->create([
        'paciente_id' => $paciente->id,
        'profesional_id' => $paciente->profesional_id,
        'copago_snapshot' => 0,
        'factura_id' => $factura->id,
    ]);

    expect($factura->monto())->toBe(12000);
});

it('una sesion sin saldo no suma al monto de la factura', function () {
    $paciente = Paciente::factory()->create();
    $factura = Factura::factory()->create([
        'profesional_id' => $paciente->profesional_id,
        'paciente_id' => $paciente->id,
        'financiador_id' => null,
    ]);

    Sesion::factory()->conEstado('realizada', 10000)->create([
        'paciente_id' => $paciente->id,
        'profesional_id' => $paciente->profesional_id,
        'factura_id' => $factura->id,
    ]);
    // Programada: no genera saldo, no debe sumar aunque este linkeada.
    Sesion::factory()->programada()->create([
        'paciente_id' => $paciente->id,
        'profesional_id' => $paciente->profesional_id,
        'factura_id' => $factura->id,
    ]);

    expect($factura->monto())->toBe(10000);
});
