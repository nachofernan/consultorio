<?php

namespace Database\Seeders;

use App\Models\Cobro;
use App\Models\Factura;
use App\Models\Financiador;
use App\Models\Paciente;
use App\Models\Presentacion;
use App\Models\Profesional;
use App\Models\Sesion;
use App\Models\User;
use App\Services\CuentaCorriente;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     *
     * MVP unipersonal (D-008): un unico Profesional (el tenant) y un unico User
     * vinculado a el via profesional_id. La contrasena se hashea sola por el cast
     * 'hashed' del modelo User.
     *
     * El dataset arma escenarios explicitos de las cuatro modalidades (particular /
     * obra social / prepaga / IPROSS) con sus sesiones y COBROS (D-029, Etapa 2), para
     * que la ficha, el tablero y el split paciente/institucion muestren datos reales tras
     * un migrate:fresh --seed, mas una cola de particulares al azar para dar volumen.
     *
     * El saldo se deriva de los cobros 'pendiente' ({@see CuentaCorriente}),
     * no de los pagos: por eso aca se siembran cobros, no pagos. Como el seeder crea las
     * sesiones con factory directa + WithoutModelEvents, el hook que arma los cobros por
     * defecto NO dispara: los cobros se crean a mano con el helper $cobro, uno por bloque
     * de imputacion, para poder modelar parciales (split), condonados y pendientes.
     */
    public function run(): void
    {
        $profesional = Profesional::create([
            'nombre' => 'Catalina Arnal',
            'email' => 'cata@cata.com',
        ]);

        User::create([
            'profesional_id' => $profesional->id,
            'name' => 'Catalina Arnal',
            'email' => 'cata@cata.com',
            'password' => 'password',
        ]);

        // Catalogo de financiadores de ejemplo (Capa 0). El profesional_id va
        // explicito (WithoutModelEvents apaga el autocompletado del trait).
        $obraSocial = Financiador::create([
            'profesional_id' => $profesional->id,
            'nombre' => 'OSDE Discapacidad',
            'tipo' => 'obra_social',
        ]);
        $prepaga = Financiador::create([
            'profesional_id' => $profesional->id,
            'nombre' => 'Swiss Medical',
            'tipo' => 'prepaga',
        ]);
        $ipross = Financiador::create([
            'profesional_id' => $profesional->id,
            'nombre' => 'IPROSS',
            'tipo' => 'ipross',
        ]);

        // --- Helpers ---------------------------------------------------------

        // Crea una sesion del paciente. Si es 'realizada' congela el valor y la parte
        // del paciente (D-023, misma regla que montoACargoDelPaciente); el resto de los
        // estados quedan sin valor. profesional_id explicito (WithoutModelEvents).
        $sesion = function (Paciente $p, Carbon $cuando, string $estado, ?int $valor) use ($profesional): Sesion {
            $realizada = $estado === 'realizada' && $valor !== null;

            return Sesion::factory()->create([
                'paciente_id' => $p->id,
                'profesional_id' => $profesional->id,
                'fecha_hora' => $cuando,
                'duracion_minutos' => 50,
                'estado' => $estado,
                'valor_snapshot' => $realizada ? $valor : null,
                'copago_snapshot' => $realizada ? $p->montoACargoDelPaciente($valor) : null,
            ]);
        };

        // Crea un cobro (bloque de imputacion, D-029) sobre una sesion. financiador_id
        // null = lo paga el propio paciente; no-null = esa institucion. medio_pago y
        // fecha_cobro se llenan solo cuando el cobro esta 'cobrado' (la plata entro).
        // Reemplaza al viejo helper $pago: la fuente del saldo ahora es el cobro.
        $cobro = function (Sesion $s, ?int $financiadorId, int $monto, string $estado, ?Carbon $fecha = null) use ($profesional): Cobro {
            return Cobro::factory()->create([
                'profesional_id' => $profesional->id,
                'sesion_id' => $s->id,
                'financiador_id' => $financiadorId,
                'monto' => $monto,
                'estado' => $estado,
                'medio_pago' => $estado === 'cobrado' ? 'transferencia' : null,
                'fecha_cobro' => $estado === 'cobrado' ? ($fecha ?? now())->format('Y-m-d') : null,
            ]);
        };

        // Crea una PRESENTACION (lote de obra social, etiqueta pura D-029) y le pega su id a los
        // cobros institucionales que agrupa. NO mueve plata: solo setea presentacion_id, el monto
        // se deriva de los cobros. Las fechas del circuito son opcionales segun el estado.
        //
        // @param  list<Cobro>  $cobros
        $presentacion = function (Paciente $p, Financiador $f, Carbon $periodo, string $estado, array $cobros, ?Carbon $presentada = null, ?Carbon $cobrada = null) use ($profesional): Presentacion {
            $pres = Presentacion::factory()->create([
                'profesional_id' => $profesional->id,
                'paciente_id' => $p->id,
                'financiador_id' => $f->id,
                'periodo' => $periodo->copy()->startOfMonth(),
                'estado' => $estado,
                'fecha_presentacion' => $presentada?->format('Y-m-d'),
                'fecha_cobro_real' => $cobrada?->format('Y-m-d'),
            ]);
            foreach ($cobros as $c) {
                $c->update(['presentacion_id' => $pres->id]);
            }

            return $pres;
        };

        // Crea una FACTURA (comprobante, etiqueta pura D-029) y le pega su id a los cobros que
        // etiqueta. Receptor = paciente (financiador null) o institucion. NO mueve plata: setea
        // factura_id, el monto se deriva de los cobros.
        //
        // @param  list<Cobro>  $cobros
        $factura = function (Paciente $p, ?Financiador $f, string $numero, Carbon $emision, array $cobros) use ($profesional): Factura {
            $fac = Factura::factory()->create([
                'profesional_id' => $profesional->id,
                'paciente_id' => $f === null ? $p->id : null,
                'financiador_id' => $f?->id,
                'numero' => $numero,
                'fecha_emision' => $emision->format('Y-m-d'),
            ]);
            foreach ($cobros as $c) {
                $c->update(['factura_id' => $fac->id]);
            }

            return $fac;
        };

        // --- Escenarios nombrados -------------------------------------------

        // 1) Particular con deuda: tres realizadas. Una cobrada, una parcial (split de
        //    dos cobros), una pendiente. Saldo del paciente: 12000 + 22000 = 34000.
        $laura = Paciente::factory()->for($profesional)->create([
            'nombre' => 'Laura', 'apellido' => 'Benitez', 'arancel' => 22000,
        ]);
        $s = $sesion($laura, now()->subWeeks(3), 'realizada', 22000);
        $cLauraCobrado = $cobro($s, null, 22000, 'cobrado', now()->subWeeks(3));
        $s = $sesion($laura, now()->subWeeks(2), 'realizada', 22000);
        $cobro($s, null, 10000, 'cobrado', now()->subWeek()); // el parcial: parte que entro
        $cobro($s, null, 12000, 'pendiente');                 //  + parte que quedo pendiente
        $s = $sesion($laura, now()->subWeeks(1), 'realizada', 22000);
        $cobro($s, null, 22000, 'pendiente'); // impaga
        $sesion($laura, now()->addWeek(), 'programada', null); // proximo turno

        // 2) Particular al dia: dos realizadas, ambas cobradas. Saldo 0.
        $martin = Paciente::factory()->for($profesional)->create([
            'nombre' => 'Martin', 'apellido' => 'Acosta', 'arancel' => 18000,
        ]);
        foreach ([3, 1] as $semanas) {
            $s = $sesion($martin, now()->subWeeks($semanas), 'realizada', 18000);
            $cobro($s, null, 18000, 'cobrado', now()->subWeeks($semanas));
        }
        $sesion($martin, now()->addWeek(), 'programada', null);

        // (Sofia salio del seeder: era el saldo a favor por anticipo sin sesion, que en
        //  D-029 esta diferido hasta modelar la cabeza del adelanto.)

        // 3) Prepaga (Swiss Medical): copago del paciente + resto de la institucion. El
        //    cobro institucional apunta al PAGADOR (Swiss), no a la cobertura (ipross). El
        //    copago siempre entra; la parte de la prepaga queda pendiente salvo una vieja.
        //    Saldo: deuda paciente 0, pendiente institucion 14000 + 14000 = 28000.
        $diego = Paciente::factory()->for($profesional)->create([
            'nombre' => 'Diego', 'apellido' => 'Rossi',
            'cobertura_financiador_id' => $ipross->id,
            'pagador_financiador_id' => $prepaga->id,
            'arancel' => 20000, 'copago' => 6000,
        ]);
        // Sesion vieja: copago cobrado y la prepaga ya ingreso su parte.
        $s = $sesion($diego, now()->subWeeks(5), 'realizada', 20000);
        $cobro($s, null, 6000, 'cobrado', now()->subWeeks(5));
        $cSwissVieja = $cobro($s, $prepaga->id, 14000, 'cobrado', now()->subWeeks(2));
        // Dos recientes: copago cobrado, la prepaga todavia no pago (pendiente institucion).
        $cSwiss = [];
        foreach ([2, 1] as $semanas) {
            $s = $sesion($diego, now()->subWeeks($semanas), 'realizada', 20000);
            $cobro($s, null, 6000, 'cobrado', now()->subWeeks($semanas));
            $cSwiss[] = $cobro($s, $prepaga->id, 14000, 'pendiente');
        }
        $sesion($diego, now()->addWeek(), 'programada', null);

        // 4) Obra social (OSDE): paga todo la institucion (cobertura = pagador). Una ya
        //    ingreso, dos pendientes. Pendiente institucion: 25000 + 25000 = 50000.
        $elena = Paciente::factory()->for($profesional)->create([
            'nombre' => 'Elena', 'apellido' => 'Ferreyra',
            'cobertura_financiador_id' => $obraSocial->id,
            'pagador_financiador_id' => $obraSocial->id,
            'arancel' => 25000,
        ]);
        $s = $sesion($elena, now()->subMonths(2), 'realizada', 25000);
        $cOsdeVieja = $cobro($s, $obraSocial->id, 25000, 'cobrado', now()->subWeeks(3)); // mes vencido, ya cobro
        $s = $sesion($elena, now()->subWeeks(2), 'realizada', 25000);
        $cOsde1 = $cobro($s, $obraSocial->id, 25000, 'pendiente'); // pendiente OS
        $s = $sesion($elena, now()->subWeeks(1), 'realizada', 25000);
        $cOsde2 = $cobro($s, $obraSocial->id, 25000, 'pendiente'); // pendiente OS
        $sesion($elena, now()->addDays(5), 'programada', null);

        // 5) IPROSS: paga la familia (mes vencido), asi que debe como un particular (el
        //    pagador ipross => montoACargoDelPaciente = valor entero). Dos realizadas
        //    impagas => dos cobros del paciente pendientes. Deuda paciente: 17000*2 = 34000.
        $carla = Paciente::factory()->for($profesional)->create([
            'nombre' => 'Carla', 'apellido' => 'Ibarra',
            'cobertura_financiador_id' => $ipross->id,
            'pagador_financiador_id' => $ipross->id,
            'arancel' => 17000,
        ]);
        foreach ([2, 1] as $semanas) {
            $s = $sesion($carla, now()->subWeeks($semanas), 'realizada', 17000);
            $cobro($s, null, 17000, 'pendiente'); // impaga, la paga el paciente
        }

        // 6) Marta: tiene obra social de cobertura pero paga particular (pagador null,
        //    ejes independientes, D-016). Debe como particular: un cobro del paciente.
        $marta = Paciente::factory()->for($profesional)->create([
            'nombre' => 'Marta', 'apellido' => 'Gimenez',
            'cobertura_financiador_id' => $obraSocial->id,
            'pagador_financiador_id' => null,
            'arancel' => 21000,
        ]);
        $s = $sesion($marta, now()->subWeeks(1), 'realizada', 21000);
        $cobro($s, null, 21000, 'pendiente'); // debe
        // Una cancelada (no cobra) y una ausente (no-show, hoy no cobra): sin cobros.
        $sesion($marta, now()->subDays(4), 'cancelada', null);
        $sesion($marta, now()->subDays(2), 'ausente', null);

        // 7) Nora: particular con una sesion CONDONADA (deuda perdonada, sin plata). El
        //    cobro existe en estado 'condonado' para que la data lo muestre; no suma saldo.
        $nora = Paciente::factory()->for($profesional)->create([
            'nombre' => 'Nora', 'apellido' => 'Vega', 'arancel' => 19000,
        ]);
        $s = $sesion($nora, now()->subWeeks(1), 'realizada', 19000);
        $cobro($s, null, 19000, 'condonado'); // se decidio no cobrarla

        // 8) Paciente con un lote rechazado por la obra social. Institucional pendiente que
        //    quedo etiquetado 'rechazada' (la OS reboto el lote): la etiqueta no mueve plata,
        //    el cobro sigue pendiente. Deuda institucion +25000.
        $raul = Paciente::factory()->for($profesional)->create([
            'nombre' => 'Raul', 'apellido' => 'Sosa',
            'cobertura_financiador_id' => $obraSocial->id,
            'pagador_financiador_id' => $obraSocial->id,
            'arancel' => 25000,
        ]);
        $s = $sesion($raul, now()->subMonths(1), 'realizada', 25000);
        $cRaul = $cobro($s, $obraSocial->id, 25000, 'pendiente');

        // --- Etiquetas: presentaciones y facturas ---------------------------
        // Etiquetas puras (D-029) sobre los cobros ya creados: no mueven plata, el monto se
        // deriva. Cubren los cuatro estados del lote y las dos caras del comprobante para que
        // los visualizadores /presentaciones y /facturas muestren datos tras un migrate:fresh.

        // Presentaciones (una por paciente + financiador + periodo), los cuatro ESTADOS:
        // - Elena/OSDE mes vencido: ya cobrada (el institucional viejo).
        $presentacion($elena, $obraSocial, now()->subMonths(2), 'cobrada', [$cOsdeVieja], now()->subMonths(2)->addWeek(), now()->subWeeks(3));
        // - Elena/OSDE del mes: presentada, esperando el pago de la OS.
        $presentacion($elena, $obraSocial, now(), 'presentada', [$cOsde1, $cOsde2], now()->subDays(6));
        // - Diego/Swiss mes viejo: cobrada (la prepaga ya ingreso).
        $presentacion($diego, $prepaga, now()->subWeeks(5), 'cobrada', [$cSwissVieja], now()->subWeeks(4), now()->subWeeks(2));
        // - Diego/Swiss del mes: recien armada, todavia sin presentar.
        $presentacion($diego, $prepaga, now(), 'creada', $cSwiss);
        // - Raul/OSDE: rechazada.
        $presentacion($raul, $obraSocial, now()->subMonths(1), 'rechazada', [$cRaul], now()->subWeeks(3));

        // Facturas: una a particular (Laura) y una institucional al lote de OSDE de Elena. La
        // institucional etiqueta los mismos cobros que la presentacion 'presentada' (se factura
        // y se presenta el mismo lote): son ejes independientes sobre el cobro.
        $factura($laura, null, 'B-0001-00000012', now()->subWeeks(3), [$cLauraCobrado]);
        $factura($elena, $obraSocial, 'B-0001-00000013', now()->subDays(6), [$cOsde1, $cOsde2]);

        // --- Volumen: particulares al azar ----------------------------------
        // Cada uno con una realizada. id par => cobro cobrado (al dia), id impar => cobro
        // pendiente (deudor), para que el listado y el tablero no queden con solo los
        // nombrados.
        Paciente::factory()->count(6)->for($profesional)->create()->each(function (Paciente $p) use ($sesion, $cobro) {
            $valor = $p->arancel;
            $s = $sesion($p, now()->subWeeks(2), 'realizada', $valor);

            $cobro($s, null, $valor, $p->id % 2 === 0 ? 'cobrado' : 'pendiente', now()->subWeeks(2));

            $sesion($p, now()->addWeek(), 'programada', null);
        });
    }
}
