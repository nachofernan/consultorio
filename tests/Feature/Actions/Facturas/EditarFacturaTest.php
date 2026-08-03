<?php

use App\Actions\Facturas\EditarFactura;
use App\Actions\Facturas\EmitirFactura;
use App\Models\Cobro;
use App\Models\Factura;
use App\Models\Paciente;
use App\Models\Sesion;
use App\Services\CuentaCorriente;

/*
|--------------------------------------------------------------------------
| Editar una factura de paciente ya emitida (D-028)
|--------------------------------------------------------------------------
|
| El Action re-sincroniza qué bloques del paciente agrupa la factura (soltando los viejos y
| re-etiquetando los de las sesiones elegidas ahora) y actualiza sus campos fiscales. Es un
| satelite: no toca la plata. Se prueba la edicion de campos, la re-sincronizacion (sacar una
| sesion y agregar otra), el monto libre divergente, la guarda de no robarle un bloque a otra
| factura, el borrado que suelta las etiquetas, y el guardrail sagrado —ni editar ni borrar
| mueven el saldo ni la invariante—.
|
| El bloque del paciente de cada sesion se crea a mano (D-034: la sesion realizada es una deuda,
| los bloques se crean despues); la factura de arranque se emite con EmitirFactura.
|
*/

beforeEach(function () {
    $this->editar = app(EditarFactura::class);
    $this->emitir = app(EmitirFactura::class);
    $this->cc = app(CuentaCorriente::class);
});

/** Una sesion realizada del paciente con su bloque del paciente (particular: todo el valor). */
function sesionConBloque(Paciente $paciente, int $valor): Sesion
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

it('edita los campos de la factura', function () {
    $paciente = Paciente::factory()->create();
    $sesion = sesionConBloque($paciente, 10000);
    $factura = $this->emitir->ejecutar($paciente, now(), 'B-1', collect([$sesion]));

    $this->editar->ejecutar(
        $factura,
        now()->addDay(),
        'B-0001-00000099',
        collect([$sesion]),
        12000,
        'A',
        'reemite con otro numero',
    );

    $factura->refresh();
    expect($factura->numero)->toBe('B-0001-00000099')
        ->and($factura->monto)->toBe(12000)
        ->and($factura->tipo)->toBe('A')
        ->and($factura->observaciones)->toBe('reemite con otro numero');
});

it('re-sincroniza las sesiones: saca una y agrega otra', function () {
    $paciente = Paciente::factory()->create();
    $a = sesionConBloque($paciente, 10000);
    $b = sesionConBloque($paciente, 8000);
    $c = sesionConBloque($paciente, 5000);

    // Arranca con a + b.
    $factura = $this->emitir->ejecutar($paciente, now(), 'B-1', collect([$a, $b]));

    // Se edita a a + c: sale b, entra c.
    $this->editar->ejecutar($factura, now(), 'B-1', collect([$a, $c]), 15000);

    $bloque = fn (Sesion $s) => Cobro::where('sesion_id', $s->id)->whereNull('financiador_id')->first();

    expect($bloque($a)->factura_id)->toBe($factura->id)
        ->and($bloque($c)->factura_id)->toBe($factura->id)
        // b quedo suelta: vuelve a estar facturable.
        ->and($bloque($b)->factura_id)->toBeNull();
});

it('guarda el monto libre aunque no coincida con los bloques', function () {
    $paciente = Paciente::factory()->create();
    $sesion = sesionConBloque($paciente, 20000);
    $factura = $this->emitir->ejecutar($paciente, now(), 'B-1', collect([$sesion]));

    // La OS reconoce hasta 15.000: el comprobante dice 15.000 aunque la sesion valga 20.000.
    $this->editar->ejecutar($factura, now(), 'B-1', collect([$sesion]), 15000);

    expect($factura->refresh()->monto)->toBe(15000);
});

it('rechaza una sesion de otro paciente al editar', function () {
    $paciente = Paciente::factory()->create();
    $otro = Paciente::factory()->create(['profesional_id' => $paciente->profesional_id]);
    $propia = sesionConBloque($paciente, 10000);
    $ajena = sesionConBloque($otro, 5000);
    $factura = $this->emitir->ejecutar($paciente, now(), 'B-1', collect([$propia]));

    expect(fn () => $this->editar->ejecutar($factura, now(), 'B-1', collect([$propia, $ajena]), 15000))
        ->toThrow(InvalidArgumentException::class);
});

it('no le roba un bloque a otro comprobante', function () {
    $paciente = Paciente::factory()->create();
    $a = sesionConBloque($paciente, 10000);
    $b = sesionConBloque($paciente, 8000);

    // Dos facturas: una tiene a, la otra tiene b.
    $facturaA = $this->emitir->ejecutar($paciente, now(), 'B-1', collect([$a]));
    $facturaB = $this->emitir->ejecutar($paciente, now(), 'B-2', collect([$b]));

    // Se intenta editar la A para que agarre tambien la sesion b (que ya factura la B).
    $this->editar->ejecutar($facturaA, now(), 'B-1', collect([$a, $b]), 18000);

    $bloqueB = Cobro::where('sesion_id', $b->id)->whereNull('financiador_id')->first();

    // El bloque de b sigue en su factura original: no se lo robo la A.
    expect($bloqueB->factura_id)->toBe($facturaB->id);
});

it('eliminar suelta las etiquetas y borra la factura', function () {
    $paciente = Paciente::factory()->create();
    $sesion = sesionConBloque($paciente, 10000);
    $factura = $this->emitir->ejecutar($paciente, now(), 'B-1', collect([$sesion]));

    $this->editar->borrar($factura);

    $bloque = Cobro::where('sesion_id', $sesion->id)->whereNull('financiador_id')->first();

    expect(Factura::find($factura->id))->toBeNull()
        // El bloque sigue vivo, solo perdio el comprobante: vuelve a estar facturable.
        ->and($bloque->factura_id)->toBeNull();
});

it('edita el estado cuando se le pasa uno', function () {
    $paciente = Paciente::factory()->create();
    $sesion = sesionConBloque($paciente, 10000);
    $factura = $this->emitir->ejecutar($paciente, now(), 'B-1', collect([$sesion]));

    expect($factura->estado)->toBe('creada');

    $this->editar->ejecutar($factura, now(), 'B-1', collect([$sesion]), 10000, null, null, 'presentada');

    expect($factura->refresh()->estado)->toBe('presentada');
});

it('no toca el estado cuando no se le pasa uno', function () {
    $paciente = Paciente::factory()->create();
    $sesion = sesionConBloque($paciente, 10000);
    $factura = $this->emitir->ejecutar($paciente, now(), 'B-1', collect([$sesion]));

    $factura->update(['estado' => 'presentada']);

    $this->editar->ejecutar($factura, now(), 'B-1', collect([$sesion]), 10000);

    // Sin $estado explicito, el edit no lo pisa de vuelta a nada.
    expect($factura->refresh()->estado)->toBe('presentada');
});

it('no mueve el saldo ni la invariante del paciente al editar ni al borrar', function () {
    $paciente = Paciente::factory()->create();
    $a = sesionConBloque($paciente, 10000);
    $b = sesionConBloque($paciente, 8000);
    $factura = $this->emitir->ejecutar($paciente, now(), 'B-1', collect([$a, $b]));

    $saldoAntes = $this->cc->saldo($paciente);
    $deudaAntes = $this->cc->deudaPaciente($paciente);

    // Editar (con monto divergente y sacando una sesion) no mueve el saldo real.
    $this->editar->ejecutar($factura, now(), 'B-1', collect([$a]), 3000);

    expect($this->cc->saldo($paciente))->toBe($saldoAntes)
        ->and($this->cc->deudaPaciente($paciente))->toBe($deudaAntes);

    // Borrar tampoco.
    $this->editar->borrar($factura);

    expect($this->cc->saldo($paciente))->toBe($saldoAntes)
        ->and($this->cc->deudaPaciente($paciente))->toBe($deudaAntes)
        ->and($this->cc->saldo($paciente))
        ->toBe($this->cc->deudaPaciente($paciente) + $this->cc->pendienteInstitucion($paciente));
});
