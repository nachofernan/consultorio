<?php

namespace Database\Seeders;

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

        // Unos pacientes particulares de ejemplo para no arrancar con la lista
        // vacia. El profesional_id va explicito (WithoutModelEvents apaga el
        // autocompletado del trait). Solo modalidad particular (circuito chico).
        Paciente::factory()
            ->count(6)
            ->for($profesional)
            ->create(['tipo_cobertura' => 'particular']);
    }
}
