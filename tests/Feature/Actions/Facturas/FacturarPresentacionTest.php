<?php

use App\Actions\Facturas\FacturarPresentacion;
use App\Models\Cobro;
use App\Models\Factura;
use App\Models\Financiador;
use App\Models\Paciente;
use App\Models\Presentacion;
use App\Models\Sesion;
use App\Services\CuentaCorriente;

/*
|--------------------------------------------------------------------------
| Facturar una presentacion (lote de OS) al financiador (D-028, D-029)
|--------------------------------------------------------------------------
|
| El Action emite el comprobante del lote: receptor = financiador, colgado del lote por
| presentacion_id. Es satelite: no toca la plata. Su monto es libre —sin uno, precarga con el
| monto del lote (los "rangos"); con uno, lo guarda aunque diverja—. Se prueba la precarga, el
| monto libre, la guarda de "una sola factura por lote", que NO re-etiqueta los cobros y el
| guardrail sagrado —facturar no mueve el saldo, la invariante ni el estado del lote—.
|
*/

beforeEach(function () {
    $this->facturar = app(FacturarPresentacion::class);
    $this->cc = app(CuentaCorriente::class);
});

/**
 * Un lote (presentacion) del $paciente al $financiador con un cobro institucional por cada
 * monto de $montos, sobre una sesion realizada que vale lo mismo (imputacion entera a la OS).
 *
 * @param  list<int>  $montos
 */
function loteConCobros(Paciente $paciente, Financiador $financiador, array $montos): Presentacion
{
    $presentacion = Presentacion::factory()->create([
        'profesional_id' => $paciente->profesional_id,
        'paciente_id' => $paciente->id,
        'financiador_id' => $financiador->id,
        'estado' => 'creada',
    ]);

    foreach ($montos as $monto) {
        $sesion = Sesion::factory()->conEstado('realizada', $monto)->create([
            'paciente_id' => $paciente->id,
            'profesional_id' => $paciente->profesional_id,
        ]);
        Cobro::factory()->create([
            'profesional_id' => $paciente->profesional_id,
            'sesion_id' => $sesion->id,
            'financiador_id' => $financiador->id,
            'presentacion_id' => $presentacion->id,
            'monto' => $monto,
            'estado' => 'pendiente',
        ]);
    }

    return $presentacion;
}

it('factura la presentacion al financiador y precarga el monto del lote', function () {
    $paciente = Paciente::factory()->create();
    $financiador = Financiador::factory()->create([
        'profesional_id' => $paciente->profesional_id,
        'tipo' => 'obra_social',
    ]);
    $lote = loteConCobros($paciente, $financiador, [12000, 8000]);

    // Sin $monto: precarga con el monto del lote (Σ de sus cobros institucionales).
    $factura = $this->facturar->ejecutar($lote, now(), 'A-0001-00000007');

    expect($factura->financiador_id)->toBe($financiador->id)
        ->and($factura->paciente_id)->toBeNull()
        ->and($factura->presentacion_id)->toBe($lote->id)
        ->and($factura->numero)->toBe('A-0001-00000007')
        ->and($factura->monto)->toBe(20000);
});

it('guarda el monto libre que se le pasa aunque no coincida con el lote', function () {
    $paciente = Paciente::factory()->create();
    $financiador = Financiador::factory()->create([
        'profesional_id' => $paciente->profesional_id,
        'tipo' => 'obra_social',
    ]);
    $lote = loteConCobros($paciente, $financiador, [20000]);

    // La OS reconoce hasta 15.000: el comprobante dice 15.000 aunque el lote valga 20.000.
    $factura = $this->facturar->ejecutar($lote, now(), 'A-1', 15000);

    expect($factura->monto)->toBe(15000);
});

it('rechaza facturar dos veces la misma presentacion', function () {
    $paciente = Paciente::factory()->create();
    $financiador = Financiador::factory()->create([
        'profesional_id' => $paciente->profesional_id,
        'tipo' => 'obra_social',
    ]);
    $lote = loteConCobros($paciente, $financiador, [10000]);

    $this->facturar->ejecutar($lote, now(), 'A-1');

    expect(fn () => $this->facturar->ejecutar($lote, now(), 'A-2'))
        ->toThrow(InvalidArgumentException::class);
});

it('no re-etiqueta los cobros del lote', function () {
    $paciente = Paciente::factory()->create();
    $financiador = Financiador::factory()->create([
        'profesional_id' => $paciente->profesional_id,
        'tipo' => 'obra_social',
    ]);
    $lote = loteConCobros($paciente, $financiador, [10000]);

    $this->facturar->ejecutar($lote, now(), 'A-1');

    // La factura cuelga del lote por presentacion_id; los cobros siguen sin factura_id.
    expect(Cobro::where('presentacion_id', $lote->id)->whereNotNull('factura_id')->count())->toBe(0);
});

it('la factura nace reflejando el estado actual de la presentacion', function () {
    $paciente = Paciente::factory()->create();
    $financiador = Financiador::factory()->create([
        'profesional_id' => $paciente->profesional_id,
        'tipo' => 'obra_social',
    ]);
    $lote = loteConCobros($paciente, $financiador, [10000]);
    $lote->update(['estado' => 'presentada']);

    $factura = $this->facturar->ejecutar($lote, now(), 'A-1');

    // No arranca atras de la realidad: si el lote ya esta 'presentada', el comprobante nace asi.
    expect($factura->estado)->toBe('presentada');
});

it('una presentacion rechazada factura en creada', function () {
    $paciente = Paciente::factory()->create();
    $financiador = Financiador::factory()->create([
        'profesional_id' => $paciente->profesional_id,
        'tipo' => 'obra_social',
    ]);
    $lote = loteConCobros($paciente, $financiador, [10000]);
    $lote->update(['estado' => 'rechazada']);

    $factura = $this->facturar->ejecutar($lote, now(), 'A-1');

    // 'rechazada' no tiene equivalente en Factura::ESTADOS: la factura no hereda un estado invalido.
    expect($factura->estado)->toBe('creada');
});

it('no mueve el saldo ni la invariante ni el estado del lote al facturar', function () {
    $paciente = Paciente::factory()->create();
    $financiador = Financiador::factory()->create([
        'profesional_id' => $paciente->profesional_id,
        'tipo' => 'obra_social',
    ]);
    $lote = loteConCobros($paciente, $financiador, [10000]);

    $saldoAntes = $this->cc->saldo($paciente);
    $pendienteAntes = $this->cc->pendienteInstitucion($paciente);

    // Con un monto divergente, para probar que ni "mintiendo" mueve la plata.
    $this->facturar->ejecutar($lote, now(), 'A-1', 3000);

    expect($this->cc->saldo($paciente))->toBe($saldoAntes)
        ->and($this->cc->pendienteInstitucion($paciente))->toBe($pendienteAntes)
        ->and($this->cc->saldo($paciente))
        ->toBe($this->cc->deudaPaciente($paciente) + $this->cc->pendienteInstitucion($paciente))
        // El estado del lote es su propio eje: facturar no lo toca.
        ->and($lote->fresh()->estado)->toBe('creada');
});
