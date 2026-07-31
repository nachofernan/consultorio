<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * El copago del paciente: la parte fija que paga en prepaga. Columna aditiva, espejo del
 * arancel (D-018): pesos enteros, nullable (sólo lo tienen los prepaga).
 *
 * (Este migration llegó a agregar también `copago_snapshot` en sesiones, que congelaba por
 * sesión la parte a cargo del paciente para el split "quién me debe / quién me paga" (D-023).
 * Ese split se retiró: desde D-034 el reparto real lo llevan los cobros, no un snapshot por
 * sesión. Hoy `copago` queda como un dato de referencia de la ficha, sin lógica que lo dispare.)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pacientes', function (Blueprint $table) {
            $table->unsignedInteger('copago')->nullable()->after('arancel');
        });
    }

    public function down(): void
    {
        Schema::table('pacientes', function (Blueprint $table) {
            $table->dropColumn('copago');
        });
    }
};
