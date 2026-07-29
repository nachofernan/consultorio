<?php

use App\Actions\Presentaciones\ArmarPresentacion;
use App\Models\Cobro;
use App\Models\Financiador;
use App\Models\Paciente;
use App\Models\Presentacion;
use App\Models\Sesion;
use App\Services\CuentaCorriente;
use Illuminate\Support\Collection;

/*
|--------------------------------------------------------------------------
| Armar presentacion / lote de facturacion de obra social (D-025 / D-029 Etapa 5)
|--------------------------------------------------------------------------
|
| La Action etiqueta los BLOQUES institucionales de unas sesiones bajo un
| (financiador, paciente, periodo) y NO toca la plata: el guardrail de diseno
| es que armar el lote deja el saldo y la invariante (saldo == deudaPaciente +
| pendienteInstitucion) exactamente como estaban. Se prueba el armado, el
| etiquetado de los bloques, el guard de atribucion y ese guardrail.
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
 * Una sesion realizada del paciente del test con un bloque institucional (cobro con
 * financiador, pendiente) por $institucion pesos —lo que ArmarPresentacion tiene que
 * etiquetar—. Si $paciente_ > 0, ademas cuelga el bloque del paciente (financiador null)
 * que el lote NO debe tocar. Devuelve la sesion.
 */
function sesionConBloque(Paciente $paciente, Financiador $financiador, int $institucion, int $delPaciente = 0): Sesion
{
    $sesion = Sesion::factory()->conEstado('realizada', $institucion + $delPaciente)->create([
        'paciente_id' => $paciente->id,
        'profesional_id' => $paciente->profesional_id,
        'copago_snapshot' => $delPaciente,
    ]);

    Cobro::factory()->create([
        'profesional_id' => $paciente->profesional_id,
        'sesion_id' => $sesion->id,
        'financiador_id' => $financiador->id,
        'monto' => $institucion,
        'estado' => 'pendiente',
    ]);

    if ($delPaciente > 0) {
        Cobro::factory()->create([
            'profesional_id' => $paciente->profesional_id,
            'sesion_id' => $sesion->id,
            'financiador_id' => null,
            'monto' => $delPaciente,
            'estado' => 'pendiente',
        ]);
    }

    return $sesion;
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
        ->and($presentacion->factura_id)->toBeNull();
});

it('etiqueta los bloques institucionales de las sesiones indicadas', function () {
    $a = sesionConBloque($this->paciente, $this->financiador, 10000);
    $b = sesionConBloque($this->paciente, $this->financiador, 8000);

    $presentacion = ($this->armar)(
        $this->financiador,
        $this->paciente,
        now(),
        collect([$a, $b]),
    );

    expect($a->cobros()->first()->presentacion_id)->toBe($presentacion->id)
        ->and($b->cobros()->first()->presentacion_id)->toBe($presentacion->id)
        ->and($presentacion->cobros()->count())->toBe(2)
        ->and($presentacion->monto())->toBe(18000);
});

it('no etiqueta el bloque del paciente de una sesion con copago', function () {
    // Prepaga: la sesion tiene un bloque institucional (7000) y uno del paciente (3000).
    $sesion = sesionConBloque($this->paciente, $this->financiador, 7000, 3000);

    $presentacion = ($this->armar)(
        $this->financiador,
        $this->paciente,
        now(),
        collect([$sesion]),
    );

    $institucional = $sesion->cobros()->whereNotNull('financiador_id')->first();
    $delPaciente = $sesion->cobros()->whereNull('financiador_id')->first();

    expect($institucional->presentacion_id)->toBe($presentacion->id)
        ->and($delPaciente->presentacion_id)->toBeNull()
        ->and($presentacion->monto())->toBe(7000);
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
    $sesionAjena = sesionConBloque($ajeno, $this->financiador, 10000);

    expect(fn () => ($this->armar)(
        $this->financiador,
        $this->paciente,
        now(),
        collect([$sesionAjena]),
    ))->toThrow(InvalidArgumentException::class);

    // Y no dejo nada a medio armar: el bloque de la sesion ajena sigue sin lote.
    expect($sesionAjena->cobros()->first()->presentacion_id)->toBeNull();
});

it('no mueve el saldo ni la invariante del paciente', function () {
    $cc = app(CuentaCorriente::class);
    $a = sesionConBloque($this->paciente, $this->financiador, 10000); // obra social: todo institucion
    $b = sesionConBloque($this->paciente, $this->financiador, 8000);

    $saldoAntes = $cc->saldo($this->paciente);
    $deudaAntes = $cc->deudaPaciente($this->paciente);
    $pendienteAntes = $cc->pendienteInstitucion($this->paciente);

    ($this->armar)($this->financiador, $this->paciente, now(), collect([$a, $b]));

    expect($cc->saldo($this->paciente))->toBe($saldoAntes)
        ->and($cc->deudaPaciente($this->paciente))->toBe($deudaAntes)
        ->and($cc->pendienteInstitucion($this->paciente))->toBe($pendienteAntes)
        ->and($deudaAntes + $pendienteAntes)->toBe($saldoAntes);
});
