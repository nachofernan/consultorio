<?php

namespace Database\Seeders;

use App\Models\Financiador;
use App\Models\Paciente;
use App\Models\Profesional;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     *
     * MVP unipersonal (D-008): un unico Profesional (el tenant) y un unico User
     * vinculado a el via profesional_id. La contrasena se hashea sola por el cast
     * 'hashed' del modelo User.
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

        // Unos pacientes particulares de ejemplo para no arrancar con la lista
        // vacia. Sin financiador => tipo_cobertura derivado 'particular'.
        Paciente::factory()
            ->count(6)
            ->for($profesional)
            ->create();

        // Los dos casos donde cobertura y pagador NO coinciden, a proposito, para
        // poder probar el modelo de los dos ejes independientes sin cargarlos a mano:

        // Tiene obra social como cobertura, pero paga particular (pagador null).
        Paciente::factory()->for($profesional)->create([
            'nombre' => 'Marta',
            'apellido' => 'Gimenez',
            'cobertura_financiador_id' => $obraSocial->id,
            'pagador_financiador_id' => null,
        ]);

        // Tiene IPROSS como cobertura, pero le paga una prepaga.
        Paciente::factory()->for($profesional)->create([
            'nombre' => 'Diego',
            'apellido' => 'Rossi',
            'cobertura_financiador_id' => $ipross->id,
            'pagador_financiador_id' => $prepaga->id,
        ]);
    }
}
