<?php

use App\Actions\Facturas\FacturarPresentacion;
use App\Actions\Presentaciones\EditarPresentacion;
use App\Models\Cobro;
use App\Models\Financiador;
use App\Models\Paciente;
use App\Models\Presentacion;
use App\Models\Sesion;

/*
|--------------------------------------------------------------------------
| Editar una presentacion: sincroniza el estado de su factura (D-028)
|--------------------------------------------------------------------------
|
| EFECTO EN CASCADA: si el lote tiene factura (FacturarPresentacion), mover el estado del lote
| sincroniza el de esa factura -la institucional no tiene su propio circuito, copia el del
| lote (D-028, "por ahora se asocia de a partes"). 'rechazada' no tiene equivalente en
| Factura::ESTADOS: si el lote cae ahi, la factura no se toca. No hay test previo de
| EditarPresentacion en el repo; este cubre puntualmente el efecto nuevo.
|
*/

beforeEach(function () {
    $this->action = new EditarPresentacion;
    $this->facturar = app(FacturarPresentacion::class);
});

function loteFacturableConCobro(Paciente $paciente, Financiador $financiador, int $monto): Presentacion
{
    $presentacion = Presentacion::factory()->create([
        'profesional_id' => $paciente->profesional_id,
        'paciente_id' => $paciente->id,
        'financiador_id' => $financiador->id,
        'estado' => 'creada',
    ]);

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

    return $presentacion;
}

it('sincroniza el estado de la factura del lote si tiene una', function () {
    $paciente = Paciente::factory()->create();
    $financiador = Financiador::factory()->create(['profesional_id' => $paciente->profesional_id]);
    $lote = loteFacturableConCobro($paciente, $financiador, 10000);
    $factura = $this->facturar->ejecutar($lote, now(), 'A-1');

    expect($factura->estado)->toBe('creada');

    $sesiones = $lote->cobros()->with('sesion')->get()->pluck('sesion');

    $this->action->ejecutar($lote, null, 'presentada', $sesiones);

    expect($factura->refresh()->estado)->toBe('presentada');

    $this->action->ejecutar($lote, null, 'cobrada', $sesiones);

    expect($factura->refresh()->estado)->toBe('cobrada');
});

it('no rompe si el lote no tiene factura', function () {
    $paciente = Paciente::factory()->create();
    $financiador = Financiador::factory()->create(['profesional_id' => $paciente->profesional_id]);
    $lote = loteFacturableConCobro($paciente, $financiador, 10000);

    $sesiones = $lote->cobros()->with('sesion')->get()->pluck('sesion');

    $this->action->ejecutar($lote, null, 'presentada', $sesiones);

    expect($lote->refresh()->estado)->toBe('presentada');
});

it('una presentacion rechazada no le pisa el estado a su factura', function () {
    $paciente = Paciente::factory()->create();
    $financiador = Financiador::factory()->create(['profesional_id' => $paciente->profesional_id]);
    $lote = loteFacturableConCobro($paciente, $financiador, 10000);
    $factura = $this->facturar->ejecutar($lote, now(), 'A-1');
    $factura->update(['estado' => 'presentada']);

    $sesiones = $lote->cobros()->with('sesion')->get()->pluck('sesion');

    $this->action->ejecutar($lote, null, 'rechazada', $sesiones);

    // 'rechazada' no existe en Factura::ESTADOS: la factura queda como estaba.
    expect($factura->refresh()->estado)->toBe('presentada');
});
