<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * El split "quién me debe / quién me paga" (D-023). Tres columnas aditivas, sin reescribir
 * el pasado: la parte del paciente se congela por sesión, y de dónde vino cada pago se marca
 * en el pago. No hay entidad Cargo (D-014 queda intacta) — el split se deriva de esto.
 *
 * Todo con default/null seguro: las filas viejas quedan como estaban. copago_snapshot null cae
 * al fallback "el paciente paga todo" en CuentaCorriente, y origen 'paciente' es correcto para
 * todo lo ya cargado (no había cobros institucionales). El split empieza a divergir sólo para
 * las sesiones que se realicen de acá en más.
 */
return new class extends Migration
{
    public function up(): void
    {
        // La parte fija que paga el paciente en prepaga. Espejo del arancel (D-018): pesos
        // enteros, nullable (sólo lo tienen los prepaga). Particular/OS no lo usan.
        Schema::table('pacientes', function (Blueprint $table) {
            $table->unsignedInteger('copago')->nullable()->after('arancel');
        });

        // La parte de la sesión a cargo del paciente, congelada al realizar junto al valor
        // (axioma 5). Null = sesión sin congelar o fila vieja → CuentaCorriente cae al fallback
        // "paga todo". La parte de la institución se deriva: valor_snapshot − copago_snapshot.
        Schema::table('sesiones', function (Blueprint $table) {
            $table->unsignedInteger('copago_snapshot')->nullable()->after('valor_snapshot');
        });

        // De dónde vino la plata, para partir lo cobrado en pacientes vs instituciones.
        // Default 'paciente': correcto para todo lo ya cargado.
        Schema::table('pagos', function (Blueprint $table) {
            $table->string('origen')->default('paciente')->after('sesion_id');
        });
    }

    public function down(): void
    {
        Schema::table('pacientes', function (Blueprint $table) {
            $table->dropColumn('copago');
        });

        Schema::table('sesiones', function (Blueprint $table) {
            $table->dropColumn('copago_snapshot');
        });

        Schema::table('pagos', function (Blueprint $table) {
            $table->dropColumn('origen');
        });
    }
};
