<?php

use App\Models\Financiador;
use App\Services\CalculadorVencimiento;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;

/*
|--------------------------------------------------------------------------
| CalculadorVencimiento: la fecha estimada de cobro de una presentacion (D-025, 2a)
|--------------------------------------------------------------------------
|
| Proyeccion BLANDA, no plata: no toca saldo ni base. Por eso el Financiador se
| arma en memoria (new, sin persistir) — el calculo solo lee esquema y plazo.
|
| Se prueban los dos esquemas, sus anclas faltantes (que dan null, no error) y los
| bordes de fecha de 'mes_vencido': dia 31 que no debe desbordar, febrero corto y
| el cruce de año dic -> ene.
|
*/

beforeEach(function () {
    $this->calc = new CalculadorVencimiento;
});

/** Financiador en memoria con el esquema y plazo que pida el test. */
function financiador(?string $esquema, ?int $plazoDias = null): Financiador
{
    return new Financiador([
        'esquema_pago' => $esquema,
        'plazo_dias' => $plazoDias,
    ]);
}

it('dias_fijos: suma el plazo a la fecha de presentacion', function () {
    $fecha = $this->calc->estimarCobro(
        financiador('dias_fijos', 30),
        fechaPresentacion: Carbon::create(2026, 7, 10),
    );

    expect($fecha)->toBeInstanceOf(CarbonImmutable::class)
        ->and($fecha->toDateString())->toBe('2026-08-09');
});

it('dias_fijos: normaliza la hora de la presentacion a inicio del dia', function () {
    $fecha = $this->calc->estimarCobro(
        financiador('dias_fijos', 15),
        fechaPresentacion: Carbon::create(2026, 7, 10, 18, 45),
    );

    expect($fecha->toDateTimeString())->toBe('2026-07-25 00:00:00');
});

it('dias_fijos: sin fecha de presentacion no hay ancla, devuelve null', function () {
    expect($this->calc->estimarCobro(financiador('dias_fijos', 30)))->toBeNull();
});

it('dias_fijos: sin plazo cargado devuelve null', function () {
    $fecha = $this->calc->estimarCobro(
        financiador('dias_fijos', null),
        fechaPresentacion: Carbon::create(2026, 7, 10),
    );

    expect($fecha)->toBeNull();
});

it('mes_vencido: cae a fin del mes siguiente al periodo', function () {
    $fecha = $this->calc->estimarCobro(
        financiador('mes_vencido'),
        periodo: Carbon::create(2026, 7, 15),
    );

    expect($fecha->toDateString())->toBe('2026-08-31');
});

it('mes_vencido: un periodo cargado el dia 31 no desborda el mes destino', function () {
    // Julio tiene 31; sin normalizar a inicio de mes, addMonth saltaria a septiembre.
    $fecha = $this->calc->estimarCobro(
        financiador('mes_vencido'),
        periodo: Carbon::create(2026, 7, 31),
    );

    expect($fecha->toDateString())->toBe('2026-08-31');
});

it('mes_vencido: el mes siguiente a enero es febrero corto', function () {
    $fecha = $this->calc->estimarCobro(
        financiador('mes_vencido'),
        periodo: Carbon::create(2026, 1, 20),
    );

    expect($fecha->toDateString())->toBe('2026-02-28');
});

it('mes_vencido: un periodo de diciembre cruza al año siguiente', function () {
    $fecha = $this->calc->estimarCobro(
        financiador('mes_vencido'),
        periodo: Carbon::create(2026, 12, 5),
    );

    expect($fecha->toDateString())->toBe('2027-01-31');
});

it('mes_vencido: sin periodo no hay ancla, devuelve null', function () {
    expect($this->calc->estimarCobro(financiador('mes_vencido')))->toBeNull();
});

it('sin esquema definido no proyecta nada', function () {
    $fecha = $this->calc->estimarCobro(
        financiador(null),
        fechaPresentacion: Carbon::create(2026, 7, 10),
        periodo: Carbon::create(2026, 7, 10),
    );

    expect($fecha)->toBeNull();
});

/*
|--------------------------------------------------------------------------
| CalculadorVencimiento: la fecha limite de presentacion (D-025, 2d)
|--------------------------------------------------------------------------
|
| Tope para presentar la documentacion: dia_limite_presentacion del financiador,
| anclado en el mes SIGUIENTE al periodo (hipotesis D-026). Independiente del
| esquema de pago. Se prueba el dia normal, el recorte cuando el mes destino es
| mas corto, el cruce de año y las dos anclas faltantes que dan null.
|
*/

/** Financiador en memoria con el dia limite que pida el test. */
function financiadorConLimite(?int $diaLimite): Financiador
{
    return new Financiador([
        'dia_limite_presentacion' => $diaLimite,
    ]);
}

it('fecha limite: cae el dia limite del mes siguiente al periodo', function () {
    $fecha = $this->calc->fechaLimitePresentacion(
        financiadorConLimite(10),
        Carbon::create(2026, 7, 15),
    );

    // Se atiende en julio, se presenta lo de julio hasta el 10 de agosto.
    expect($fecha)->toBeInstanceOf(CarbonImmutable::class)
        ->and($fecha->toDateString())->toBe('2026-08-10');
});

it('fecha limite: recorta el dia al fin de un mes mas corto', function () {
    // dia_limite 31 sobre el periodo de enero cae en febrero, que no tiene 31.
    $fecha = $this->calc->fechaLimitePresentacion(
        financiadorConLimite(31),
        Carbon::create(2026, 1, 20),
    );

    expect($fecha->toDateString())->toBe('2026-02-28');
});

it('fecha limite: un periodo de diciembre cruza al año siguiente', function () {
    $fecha = $this->calc->fechaLimitePresentacion(
        financiadorConLimite(15),
        Carbon::create(2026, 12, 5),
    );

    expect($fecha->toDateString())->toBe('2027-01-15');
});

it('fecha limite: sin dia limite cargado devuelve null', function () {
    expect($this->calc->fechaLimitePresentacion(
        financiadorConLimite(null),
        Carbon::create(2026, 7, 15),
    ))->toBeNull();
});

it('fecha limite: sin periodo devuelve null', function () {
    expect($this->calc->fechaLimitePresentacion(financiadorConLimite(10), null))->toBeNull();
});
