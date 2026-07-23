<?php

use App\Actions\Sesiones\AgendarSesionesEnSerie;
use App\Models\Paciente;
use Carbon\Carbon;

/*
|--------------------------------------------------------------------------
| Alta en serie de la agenda liviana (D-017)
|--------------------------------------------------------------------------
|
| El Action materializa N sesiones 'programada' espaciadas segun la frecuencia.
| No toca la plata: ninguna sesion nace con valor ni genera saldo. Se prueba la
| cantidad, el espaciado de las tres frecuencias, la duracion y el aislamiento
| por tenant.
|
*/

beforeEach(function () {
    $this->agendar = fn (...$args) => app(AgendarSesionesEnSerie::class)->ejecutar(...$args);
    $this->paciente = Paciente::factory()->create();
});

it('crea la cantidad de sesiones pedida', function () {
    $sesiones = ($this->agendar)($this->paciente, Carbon::parse('2026-08-04 15:00'), 50, 'semanal', 4);

    expect($sesiones)->toHaveCount(4);
    expect($this->paciente->sesiones()->count())->toBe(4);
});

it('espacia las sesiones segun la frecuencia', function (string $frecuencia, array $offsetsEnDias) {
    $inicio = Carbon::parse('2026-08-04 15:00');

    $sesiones = ($this->agendar)($this->paciente, $inicio, 50, $frecuencia, count($offsetsEnDias));

    $fechas = $sesiones->pluck('fecha_hora')->map->format('Y-m-d H:i')->all();
    $esperadas = collect($offsetsEnDias)
        ->map(fn (int $dias) => $inicio->copy()->addDays($dias)->format('Y-m-d H:i'))
        ->all();

    expect($fechas)->toBe($esperadas);
})->with([
    'semanal' => ['semanal', [0, 7, 14]],
    'quincenal' => ['quincenal', [0, 14, 28]],
    // mensual son meses calendario: ago-04, sep-04, oct-04 (0, 31 y 61 dias desde ago-04).
    'mensual' => ['mensual', [0, 31, 61]],
]);

it('crea todas las sesiones programada, sin valor y sin generar saldo', function () {
    $sesiones = ($this->agendar)($this->paciente, Carbon::parse('2026-08-04 15:00'), 50, 'semanal', 3);

    $sesiones->each(function ($sesion) {
        expect($sesion->estado)->toBe('programada');
        expect($sesion->valor_snapshot)->toBeNull();
        expect($sesion->generaSaldo())->toBeFalse();
    });
});

it('les pone la duracion indicada', function () {
    $sesiones = ($this->agendar)($this->paciente, Carbon::parse('2026-08-04 15:00'), 45, 'semanal', 2);

    $sesiones->each(fn ($sesion) => expect($sesion->duracion_minutos)->toBe(45));
});

it('crea las sesiones en el profesional del paciente', function () {
    $sesiones = ($this->agendar)($this->paciente, Carbon::parse('2026-08-04 15:00'), 50, 'semanal', 2);

    $sesiones->each(fn ($sesion) => expect($sesion->profesional_id)->toBe($this->paciente->profesional_id));
});
