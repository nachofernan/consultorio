<?php

use App\Actions\Presentaciones\GestionarPresentacion;
use App\Models\Cobro;
use App\Models\Factura;
use App\Models\Financiador;
use App\Models\Paciente;
use App\Models\Presentacion;
use App\Models\Sesion;
use App\Services\CuentaCorriente;

/*
|--------------------------------------------------------------------------
| Gestionar presentacion / circuito de fechas + cobro (D-025 2c, Etapa 3 de D-029)
|--------------------------------------------------------------------------
|
| La Action avanza el estado_gestion del lote y carga sus fechas. Solo un paso
| toca la plata —registrarCobro da vuelta los COBROS institucionales del lote a
| 'cobrado', bajando pendienteInstitucion—; el resto es seguimiento. Se prueban las
| transiciones, las guardas de orden, el cobro (entero) y el guardrail de plata: el
| cobro no rompe la invariante saldo == deudaPaciente + pendienteInstitucion.
|
| CABLE COLGADO: el cobro parcial de la OS no se modela (el bloque es atomico); su
| test queda skippeado hasta el cierre del circuito de OS (Etapa 5, D-029).
|
*/

beforeEach(function () {
    $this->gestionar = app(GestionarPresentacion::class);
    $this->cc = app(CuentaCorriente::class);

    $this->paciente = Paciente::factory()->create();
    $this->financiador = Financiador::factory()->create([
        'profesional_id' => $this->paciente->profesional_id,
        'tipo' => 'obra_social',
    ]);
    $this->presentacion = Presentacion::factory()->create([
        'profesional_id' => $this->paciente->profesional_id,
        'financiador_id' => $this->financiador->id,
        'paciente_id' => $this->paciente->id,
    ]);
});

/**
 * Una sesion realizada del lote, obra social (copago 0 = todo a cargo de la institucion),
 * para que la parte institucional sea el valor entero y pendienteInstitucion la cuente.
 */
function sesionCobrable(Presentacion $presentacion, int $valor): Sesion
{
    $sesion = Sesion::factory()->conEstado('realizada', $valor)->create([
        'paciente_id' => $presentacion->paciente_id,
        'profesional_id' => $presentacion->profesional_id,
        'copago_snapshot' => 0,
    ]);

    // La parte institucional como bloque pendiente (obra social: todo el valor), YA etiquetado
    // con el lote (D-029 Etapa 5: la presentacion agrupa cobros, no sesiones). Es lo que
    // registrarCobro da vuelta a 'cobrado' y lo que pendienteInstitucion cuenta.
    Cobro::factory()->create([
        'profesional_id' => $presentacion->profesional_id,
        'sesion_id' => $sesion->id,
        'financiador_id' => $presentacion->financiador_id,
        'presentacion_id' => $presentacion->id,
        'monto' => $valor,
        'estado' => 'pendiente',
    ]);

    return $sesion;
}

it('facturar crea la factura, etiqueta los bloques institucionales y avanza a facturado', function () {
    $sesion = sesionCobrable($this->presentacion, 10000);

    $this->gestionar->facturar($this->presentacion, now(), 'A-0001-00012345');

    $p = $this->presentacion->fresh();
    expect($p->estado_gestion)->toBe('facturado')
        ->and($p->factura_id)->not->toBeNull()
        ->and($p->factura->numero)->toBe('A-0001-00012345')
        ->and($p->factura->financiador_id)->toBe($this->financiador->id)
        ->and($p->factura->fecha_emision)->not->toBeNull();

    // El bloque institucional de la sesion quedo etiquetado con la factura del lote (D-029 Etapa 4).
    $bloque = Cobro::where('sesion_id', $sesion->id)->whereNotNull('financiador_id')->first();
    expect($bloque->factura_id)->toBe($p->factura_id)
        ->and($p->factura->monto())->toBe(10000);
});

it('re-facturar corrige el nro sin duplicar la factura', function () {
    $this->gestionar->facturar($this->presentacion, now(), 'MAL');
    $facturaId = $this->presentacion->fresh()->factura_id;

    $this->gestionar->facturar($this->presentacion, now(), 'BIEN');

    $p = $this->presentacion->fresh();
    expect($p->factura_id)->toBe($facturaId)
        ->and($p->factura->numero)->toBe('BIEN')
        ->and($p->estado_gestion)->toBe('facturado')
        ->and(Factura::count())->toBe(1);
});

it('presentar carga la fecha y avanza a presentado', function () {
    $this->gestionar->facturar($this->presentacion, now(), 'A-1');
    $this->gestionar->presentar($this->presentacion, now());

    $p = $this->presentacion->fresh();
    expect($p->estado_gestion)->toBe('presentado')
        ->and($p->fecha_presentacion)->not->toBeNull();
});

it('presentar sin facturar se bloquea', function () {
    expect(fn () => $this->gestionar->presentar($this->presentacion, now()))
        ->toThrow(RuntimeException::class);
});

it('registrar cobro salda los bloques institucionales y baja el pendiente', function () {
    sesionCobrable($this->presentacion, 10000); // institucion 10000
    $this->gestionar->facturar($this->presentacion, now(), 'A-1');
    expect($this->cc->pendienteInstitucion($this->paciente))->toBe(10000);

    $resultado = $this->gestionar->registrarCobro($this->presentacion, now());

    expect($resultado)->toBeInstanceOf(Presentacion::class)
        ->and($this->presentacion->fresh()->estado_gestion)->toBe('cobrado')
        ->and($this->presentacion->fresh()->fecha_cobro_real)->not->toBeNull()
        // Los bloques institucionales del lote quedaron cobrados: el pendiente cae a 0.
        ->and($this->cc->pendienteInstitucion($this->paciente))->toBe(0)
        ->and(Cobro::where('estado', 'cobrado')->whereNotNull('financiador_id')->count())->toBe(1);
});

it('un cobro parcial deja el resto pendiente', function () {
    // El bloque institucional es atomico: el lote se salda entero, no a medias.
})->skip('CABLE COLGADO cobro parcial de OS (Etapa 3, D-029): registrarCobro salda el lote entero '
    .'—el bloque no se cobra a medias—. Se rehace partiendo el bloque en el cierre del circuito de '
    .'OS (Etapa 5).');

it('el cobro no rompe la invariante saldo == deuda + pendiente', function () {
    sesionCobrable($this->presentacion, 10000);
    $this->gestionar->facturar($this->presentacion, now(), 'A-1');
    $this->gestionar->registrarCobro($this->presentacion, now());

    $saldo = $this->cc->saldo($this->paciente);
    $deuda = $this->cc->deudaPaciente($this->paciente);
    $pendiente = $this->cc->pendienteInstitucion($this->paciente);

    expect($deuda + $pendiente)->toBe($saldo);
});

it('cobrar sin facturar se bloquea', function () {
    expect(fn () => $this->gestionar->registrarCobro($this->presentacion, now()))
        ->toThrow(RuntimeException::class);
});

it('cobrar un lote rechazado se bloquea', function () {
    $this->gestionar->facturar($this->presentacion, now(), 'A-1');
    $this->gestionar->rechazar($this->presentacion);

    expect(fn () => $this->gestionar->registrarCobro($this->presentacion, now()))
        ->toThrow(RuntimeException::class);
});

it('rechazar marca el estado y no mueve la plata', function () {
    sesionCobrable($this->presentacion, 10000);
    $this->gestionar->facturar($this->presentacion, now(), 'A-1');
    $pendienteAntes = $this->cc->pendienteInstitucion($this->paciente);

    $this->gestionar->rechazar($this->presentacion, 'documentación incompleta');

    $p = $this->presentacion->fresh();
    expect($p->estado_gestion)->toBe('rechazado')
        ->and($p->observaciones)->toBe('documentación incompleta')
        ->and($this->cc->pendienteInstitucion($this->paciente))->toBe($pendienteAntes);
});

it('rechazar un lote cobrado se bloquea', function () {
    sesionCobrable($this->presentacion, 10000);
    $this->gestionar->facturar($this->presentacion, now(), 'A-1');
    $this->gestionar->registrarCobro($this->presentacion, now());

    expect(fn () => $this->gestionar->rechazar($this->presentacion))
        ->toThrow(RuntimeException::class);
});
