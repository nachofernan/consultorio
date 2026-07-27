<?php

use App\Actions\Presentaciones\ArmarPresentacion;
use App\Models\Financiador;
use App\Models\Paciente;
use App\Models\Presentacion;
use App\Models\Sesion;
use App\Services\CuentaCorriente;
use Illuminate\Support\Collection;

/*
|--------------------------------------------------------------------------
| Armar presentacion / lote de facturacion de obra social (D-025, paso 2b)
|--------------------------------------------------------------------------
|
| La Action agrupa sesiones ya congeladas bajo un (financiador, paciente,
| periodo) y NO toca la plata: el guardrail de diseno es que armar el lote
| deja el saldo y la invariante (saldo == deudaPaciente + pendienteInstitucion)
| exactamente como estaban. Se prueba el armado, el link, el guard de
| atribucion y ese guardrail.
|
*/

beforeEach(function () {
    $this->armar = fn (...$args) => app(ArmarPresentacion::class)->ejecutar(...$args);

    // Un solo tenant compartido por financiador, paciente y sesiones.
    $this->paciente = Paciente::factory()->create();
    $this->financiador = Financiador::factory()->create([
        'profesional_id' => $this->paciente->profesional_id,
        'tipo' => 'obra_social',
    ]);
});

/**
 * Una sesion realizada del paciente del test con su parte a cargo del paciente
 * (copago_snapshot) ya congelada, sin pasar por el congelamiento (eso se prueba aparte).
 * copago 0 = obra social (todo institucion).
 */
function sesionRealizada(Paciente $paciente, int $valor, int $copago = 0): Sesion
{
    return Sesion::factory()->conEstado('realizada', $valor)->create([
        'paciente_id' => $paciente->id,
        'profesional_id' => $paciente->profesional_id,
        'copago_snapshot' => $copago,
    ]);
}

it('arma el lote con financiador, paciente y periodo en pendiente_facturacion', function () {
    $presentacion = ($this->armar)(
        $this->financiador,
        $this->paciente,
        now(),
        new Collection,
    );

    expect($presentacion)->toBeInstanceOf(Presentacion::class)
        ->and($presentacion->financiador_id)->toBe($this->financiador->id)
        ->and($presentacion->paciente_id)->toBe($this->paciente->id)
        ->and($presentacion->estado_gestion)->toBe('pendiente_facturacion')
        ->and($presentacion->nro_factura)->toBeNull()
        ->and($presentacion->fecha_facturacion)->toBeNull();
});

it('linkea las sesiones indicadas al lote', function () {
    $a = sesionRealizada($this->paciente, 10000);
    $b = sesionRealizada($this->paciente, 8000);

    $presentacion = ($this->armar)(
        $this->financiador,
        $this->paciente,
        now(),
        collect([$a, $b]),
    );

    expect($a->fresh()->presentacion_id)->toBe($presentacion->id)
        ->and($b->fresh()->presentacion_id)->toBe($presentacion->id)
        ->and($presentacion->sesiones()->count())->toBe(2);
});

it('normaliza el periodo al primer dia del mes', function () {
    $presentacion = ($this->armar)(
        $this->financiador,
        $this->paciente,
        now()->setDate(2026, 7, 18),
        new Collection,
    );

    expect($presentacion->periodo->toDateString())->toBe('2026-07-01');
});

it('queda en el profesional del paciente', function () {
    $presentacion = ($this->armar)(
        $this->financiador,
        $this->paciente,
        now(),
        new Collection,
    );

    expect($presentacion->profesional_id)->toBe($this->paciente->profesional_id);
});

it('rechaza una sesion de otro paciente para no atribuir plata mal', function () {
    $ajeno = Paciente::factory()->create([
        'profesional_id' => $this->paciente->profesional_id,
    ]);
    $sesionAjena = sesionRealizada($ajeno, 10000);

    expect(fn () => ($this->armar)(
        $this->financiador,
        $this->paciente,
        now(),
        collect([$sesionAjena]),
    ))->toThrow(InvalidArgumentException::class);

    // Y no dejo nada a medio armar: la sesion ajena sigue sin lote.
    expect($sesionAjena->fresh()->presentacion_id)->toBeNull();
});

it('no mueve el saldo ni la invariante del paciente', function () {
    $cc = app(CuentaCorriente::class);
    $a = sesionRealizada($this->paciente, 10000); // obra social: todo institucion
    $b = sesionRealizada($this->paciente, 8000);

    $saldoAntes = $cc->saldo($this->paciente);
    $deudaAntes = $cc->deudaPaciente($this->paciente);
    $pendienteAntes = $cc->pendienteInstitucion($this->paciente);

    ($this->armar)($this->financiador, $this->paciente, now(), collect([$a, $b]));

    expect($cc->saldo($this->paciente))->toBe($saldoAntes)
        ->and($cc->deudaPaciente($this->paciente))->toBe($deudaAntes)
        ->and($cc->pendienteInstitucion($this->paciente))->toBe($pendienteAntes)
        ->and($deudaAntes + $pendienteAntes)->toBe($saldoAntes);
});
