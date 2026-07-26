<?php

namespace Database\Seeders;

use App\Models\Financiador;
use App\Models\Paciente;
use App\Models\Pago;
use App\Models\Profesional;
use App\Models\Sesion;
use App\Models\User;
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
     * obra social / prepaga / IPROSS) con sus sesiones y pagos, para que la ficha, el
     * tablero y el split paciente/institucion (D-023) muestren datos reales tras un
     * migrate:fresh --seed, mas una cola de particulares al azar para dar volumen.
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

        // Registra un pago del paciente, con su origen (paciente / financiador) y la
        // sesion que salda si corresponde.
        $pago = function (Paciente $p, int $monto, Carbon $fecha, string $origen = 'paciente', ?Sesion $sesion = null) use ($profesional): Pago {
            return Pago::factory()->create([
                'paciente_id' => $p->id,
                'profesional_id' => $profesional->id,
                'sesion_id' => $sesion?->id,
                'origen' => $origen,
                'monto' => $monto,
                'fecha' => $fecha->format('Y-m-d'),
                'medio_pago' => 'transferencia',
            ]);
        };

        // --- Escenarios nombrados -------------------------------------------

        // 1) Particular con deuda: tres sesiones realizadas, pago una y media.
        $laura = Paciente::factory()->for($profesional)->create([
            'nombre' => 'Laura', 'apellido' => 'Benitez', 'arancel' => 22000,
        ]);
        $s = $sesion($laura, now()->subWeeks(3), 'realizada', 22000);
        $pago($laura, 22000, now()->subWeeks(3), 'paciente', $s);
        $s = $sesion($laura, now()->subWeeks(2), 'realizada', 22000);
        $pago($laura, 10000, now()->subWeeks(1), 'paciente', $s); // parcial
        $sesion($laura, now()->subWeeks(1), 'realizada', 22000);  // impaga
        $sesion($laura, now()->addWeek(), 'programada', null);    // proximo turno

        // 2) Particular al dia: dos realizadas, ambas pagas.
        $martin = Paciente::factory()->for($profesional)->create([
            'nombre' => 'Martin', 'apellido' => 'Acosta', 'arancel' => 18000,
        ]);
        foreach ([3, 1] as $semanas) {
            $s = $sesion($martin, now()->subWeeks($semanas), 'realizada', 18000);
            $pago($martin, 18000, now()->subWeeks($semanas), 'paciente', $s);
        }
        $sesion($martin, now()->addWeek(), 'programada', null);

        // 3) Particular con saldo a favor: anticipo sin sesion consumida.
        $sofia = Paciente::factory()->for($profesional)->create([
            'nombre' => 'Sofia', 'apellido' => 'Duarte', 'arancel' => 20000,
        ]);
        $pago($sofia, 40000, now()->subDays(5)); // dos sesiones adelantadas
        $sesion($sofia, now()->addDays(3), 'programada', null);

        // 4) Prepaga (Swiss Medical): copago del paciente + resto de la institucion.
        //    Copago cobrado; la parte de la prepaga queda pendiente, y una ya ingreso.
        $diego = Paciente::factory()->for($profesional)->create([
            'nombre' => 'Diego', 'apellido' => 'Rossi',
            'cobertura_financiador_id' => $ipross->id,
            'pagador_financiador_id' => $prepaga->id,
            'arancel' => 20000, 'copago' => 6000,
        ]);
        // Sesion vieja: copago pago y la prepaga ya ingreso su parte.
        $s = $sesion($diego, now()->subWeeks(5), 'realizada', 20000);
        $pago($diego, 6000, now()->subWeeks(5), 'paciente', $s);
        $pago($diego, 14000, now()->subWeeks(2), 'financiador', $s);
        // Dos recientes: copago pago, la prepaga todavia no pago (pendiente institucion).
        foreach ([2, 1] as $semanas) {
            $s = $sesion($diego, now()->subWeeks($semanas), 'realizada', 20000);
            $pago($diego, 6000, now()->subWeeks($semanas), 'paciente', $s);
        }
        $sesion($diego, now()->addWeek(), 'programada', null);

        // 5) Obra social (OSDE): paga todo la institucion. Una ya ingreso, dos pendientes.
        $elena = Paciente::factory()->for($profesional)->create([
            'nombre' => 'Elena', 'apellido' => 'Ferreyra',
            'cobertura_financiador_id' => $obraSocial->id,
            'pagador_financiador_id' => $obraSocial->id,
            'arancel' => 25000,
        ]);
        $s = $sesion($elena, now()->subMonths(2), 'realizada', 25000);
        $pago($elena, 25000, now()->subWeeks(3), 'financiador', $s); // mes vencido
        $sesion($elena, now()->subWeeks(2), 'realizada', 25000);     // pendiente OS
        $sesion($elena, now()->subWeeks(1), 'realizada', 25000);     // pendiente OS
        $sesion($elena, now()->addDays(5), 'programada', null);

        // 6) IPROSS: paga la familia (mes vencido), asi que debe como un particular.
        $carla = Paciente::factory()->for($profesional)->create([
            'nombre' => 'Carla', 'apellido' => 'Ibarra',
            'cobertura_financiador_id' => $ipross->id,
            'pagador_financiador_id' => $ipross->id,
            'arancel' => 17000,
        ]);
        $sesion($carla, now()->subWeeks(2), 'realizada', 17000); // impaga
        $sesion($carla, now()->subWeeks(1), 'realizada', 17000); // impaga

        // 7) Marta: tiene obra social de cobertura pero paga particular (ejes
        //    independientes, D-016). Debe como particular.
        $marta = Paciente::factory()->for($profesional)->create([
            'nombre' => 'Marta', 'apellido' => 'Gimenez',
            'cobertura_financiador_id' => $obraSocial->id,
            'pagador_financiador_id' => null,
            'arancel' => 21000,
        ]);
        $sesion($marta, now()->subWeeks(1), 'realizada', 21000); // debe
        // Una cancelada (no cobra) y una ausente (no-show, hoy no cobra).
        $sesion($marta, now()->subDays(4), 'cancelada', null);
        $sesion($marta, now()->subDays(2), 'ausente', null);

        // --- Volumen: particulares al azar ----------------------------------
        // Algunos con una sesion reciente impaga (deudores), otros al dia, para que
        // el listado y el tablero no queden con solo los nombrados.
        Paciente::factory()->count(6)->for($profesional)->create()->each(function (Paciente $p) use ($sesion, $pago) {
            $valor = $p->arancel;
            $s = $sesion($p, now()->subWeeks(2), 'realizada', $valor);

            // La mitad paga, la mitad queda debiendo.
            if ($p->id % 2 === 0) {
                $pago($p, $valor, now()->subWeeks(2), 'paciente', $s);
            }

            $sesion($p, now()->addWeek(), 'programada', null);
        });
    }
}
