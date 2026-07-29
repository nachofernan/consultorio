<?php

use App\Models\Cobro;
use App\Models\Financiador;
use App\Models\Paciente;
use App\Models\Sesion;
use App\Services\CuentaCorriente;

/*
|--------------------------------------------------------------------------
| Calculo de saldo del paciente (axioma 2, D-029 Etapa 2)
|--------------------------------------------------------------------------
|
| El saldo dejo de derivarse de valor_snapshot menos los pagos: ahora sale de los
| COBROS (bloques de imputacion). Una sesion realizada es una deuda partida en cobros,
| y el saldo es la plata que todavia no entro:
|
|   saldo = Σ monto de los cobros 'pendiente' del paciente
|   deudaPaciente        = idem, financiador_id NULL     (lo paga el propio paciente)
|   pendienteInstitucion = idem, financiador_id NO-NULL  (lo espera de una institucion)
|
| La plata es sagrada: se prueba el caso feliz y el feo (parcial = split de dos cobros,
| obra social pura, prepaga con copago, condonado que baja la deuda sin plata, y el
| invariante deuda + pendiente == saldo). Todo sin Livewire: cobros armados a mano.
|
| DIFERIDO: los tests de anticipo / saldo a favor ('un pago sin sesion resta igual', 'un
| pago sin ninguna sesion deja saldo a favor negativo') se retiraron con D-029: un cobro
| sin sesion (adelanto) esta diferido hasta que se modele la cabeza del adelanto, asi que
| el saldo ya no puede ser negativo. Vuelven cuando exista esa cabeza.
|
*/

beforeEach(function () {
    $this->saldo = fn (Paciente $p) => app(CuentaCorriente::class)->saldo($p);
    $this->deuda = fn (Paciente $p) => app(CuentaCorriente::class)->deudaPaciente($p);
    $this->pendiente = fn (Paciente $p) => app(CuentaCorriente::class)->pendienteInstitucion($p);
    $this->paciente = Paciente::factory()->create();
});

/**
 * Una sesion realizada del paciente del test, con su valor congelado. Es el ancla de la
 * que cuelgan los cobros; el saldo se deriva de los cobros, no de este valor.
 */
function sesionRealizadaDe(Paciente $paciente, ?int $valor): Sesion
{
    return Sesion::factory()->conEstado('realizada', $valor)->create([
        'paciente_id' => $paciente->id,
        'profesional_id' => $paciente->profesional_id,
    ]);
}

/**
 * Un cobro (bloque de imputacion, D-029) colgado de una sesion. financiador_id null = lo
 * paga el propio paciente; no-null = una institucion. Estado 'pendiente' por default.
 */
function cobroDe(Sesion $sesion, ?int $financiadorId, int $monto, string $estado = 'pendiente'): Cobro
{
    return Cobro::factory()->create([
        'sesion_id' => $sesion->id,
        'profesional_id' => $sesion->profesional_id,
        'financiador_id' => $financiadorId,
        'monto' => $monto,
        'estado' => $estado,
    ]);
}

/**
 * Un financiador cualquiera bajo el mismo profesional que el paciente del test. Sirve para
 * imputar la parte institucional de un cobro; CuentaCorriente no discrimina cual es.
 */
function financiadorDe(Paciente $paciente): Financiador
{
    return Financiador::factory()->create(['profesional_id' => $paciente->profesional_id]);
}

it('un paciente sin sesiones ni cobros tiene saldo 0', function () {
    expect(($this->saldo)($this->paciente))->toBe(0);
});

it('las sesiones realizada suman a la deuda via sus cobros', function () {
    cobroDe(sesionRealizadaDe($this->paciente, 10000), null, 10000);
    cobroDe(sesionRealizadaDe($this->paciente, 5000), null, 5000);

    expect(($this->saldo)($this->paciente))->toBe(15000);
});

it('una sesion sin cobros no suma al saldo', function () {
    // Cancelada/ausente no arma cobros (el Action no corre): sin cobros, no hay saldo.
    sesionRealizadaDe($this->paciente, 10000); // realizada pero sin cobros armados

    expect(($this->saldo)($this->paciente))->toBe(0);
});

it('un cobro cobrado no suma al saldo', function () {
    // La plata ya entro: el cobrado no es saldo pendiente.
    cobroDe(sesionRealizadaDe($this->paciente, 10000), null, 10000, 'cobrado');

    expect(($this->saldo)($this->paciente))->toBe(0);
});

it('un cobro condonado no suma al saldo', function () {
    // Se dio de baja la deuda sin plata: tampoco es saldo.
    cobroDe(sesionRealizadaDe($this->paciente, 10000), null, 10000, 'condonado');

    expect(($this->saldo)($this->paciente))->toBe(0);
});

it('un pago parcial es un split de dos cobros: uno cobrado y uno pendiente', function () {
    // En D-029 el parcial no es "medio pago": es partir la deuda en un cobro que entro y
    // otro que queda pendiente. El saldo es solo el pendiente.
    $sesion = sesionRealizadaDe($this->paciente, 10000);
    cobroDe($sesion, null, 7000, 'cobrado');
    cobroDe($sesion, null, 3000, 'pendiente');

    expect(($this->saldo)($this->paciente))->toBe(3000);
});

it('dos cobros cobrados saldan la sesion completa', function () {
    $sesion = sesionRealizadaDe($this->paciente, 10000);
    cobroDe($sesion, null, 7000, 'cobrado');
    cobroDe($sesion, null, 3000, 'cobrado');

    expect(($this->saldo)($this->paciente))->toBe(0);
});

/*
|--------------------------------------------------------------------------
| Split paciente/institución (D-029): deudaPaciente y pendienteInstitucion
|--------------------------------------------------------------------------
|
| El saldo total se corta en dos por el financiador_id del cobro: null = lo debe el
| propio paciente; no-null = lo espera de una institución (cualquiera). No hay tercer
| lado. Invariante: deudaPaciente + pendienteInstitucion == saldo.
|
*/

it('para un particular toda la deuda es del paciente y no hay pendiente institucional', function () {
    cobroDe(sesionRealizadaDe($this->paciente, 10000), null, 10000);

    expect(($this->deuda)($this->paciente))->toBe(10000)
        ->and(($this->pendiente)($this->paciente))->toBe(0);
});

it('para un prepaga la deuda del paciente es el copago y el resto queda pendiente de la institucion', function () {
    $prepaga = financiadorDe($this->paciente);
    $sesion = sesionRealizadaDe($this->paciente, 10000);
    cobroDe($sesion, null, 3000);            // copago al paciente
    cobroDe($sesion, $prepaga->id, 7000);    // resto a la institucion

    expect(($this->deuda)($this->paciente))->toBe(3000)
        ->and(($this->pendiente)($this->paciente))->toBe(7000);
});

it('para una obra social todo queda pendiente de la institucion y el paciente no debe nada', function () {
    $os = financiadorDe($this->paciente);
    cobroDe(sesionRealizadaDe($this->paciente, 10000), $os->id, 10000);

    expect(($this->deuda)($this->paciente))->toBe(0)
        ->and(($this->pendiente)($this->paciente))->toBe(10000);
});

it('un cobro institucional cobrado deja de contar como pendiente', function () {
    $os = financiadorDe($this->paciente);
    cobroDe(sesionRealizadaDe($this->paciente, 10000), $os->id, 10000, 'cobrado');

    expect(($this->pendiente)($this->paciente))->toBe(0)
        ->and(($this->saldo)($this->paciente))->toBe(0);
});

it('un cobro condonado baja la deuda del paciente sin plata que entre', function () {
    $sesion = sesionRealizadaDe($this->paciente, 10000);
    cobroDe($sesion, null, 10000, 'condonado');

    expect(($this->deuda)($this->paciente))->toBe(0)
        ->and(($this->saldo)($this->paciente))->toBe(0);
});

it('la deuda del paciente y el pendiente de institucion suman el saldo total', function () {
    $institucion = financiadorDe($this->paciente);

    $s1 = sesionRealizadaDe($this->paciente, 10000);
    cobroDe($s1, null, 3000);                 // paciente pendiente
    cobroDe($s1, $institucion->id, 7000);     // institucion pendiente

    $s2 = sesionRealizadaDe($this->paciente, 5000);
    cobroDe($s2, null, 5000);                 // particular puro pendiente

    $s3 = sesionRealizadaDe($this->paciente, 8000);
    cobroDe($s3, null, 8000, 'cobrado');      // ya entro: no cuenta
    cobroDe($s3, $institucion->id, 2000, 'condonado'); // condonado: no cuenta

    $deuda = ($this->deuda)($this->paciente);
    $pendiente = ($this->pendiente)($this->paciente);
    $saldo = ($this->saldo)($this->paciente);

    // paciente pendiente: 3000+5000 = 8000 ; institucion pendiente: 7000 ; total 15000
    expect($deuda)->toBe(8000)
        ->and($pendiente)->toBe(7000)
        ->and($deuda + $pendiente)->toBe($saldo)
        ->and($saldo)->toBe(15000);
});
