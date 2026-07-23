<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Agenda liviana (D-017): la sesion pasa a tener una duracion propia y el paciente
     * "recuerda" la suya para ofrecerla de entrada en la proxima alta. Ninguna de las dos
     * columnas toca la plata: la agenda crea sesiones 'programada', que no generan saldo
     * (axioma 6), y el valor sigue heredandose del arancel del paciente y congelandose en
     * valor_snapshot al realizarse (axioma 5). El fin del turno se deriva, no se guarda.
     */
    public function up(): void
    {
        Schema::table('sesiones', function (Blueprint $table) {
            // Duracion del turno en minutos. Default 50 (arranque tipico). Se precarga
            // desde pacientes.duracion_sesion_min al agendar, pero se guarda por sesion:
            // el fin de un turno puntual no debe recalcularse si despues cambia el default
            // del paciente (mismo espiritu que el congelamiento de valor).
            $table->unsignedSmallInteger('duracion_minutos')->default(50)->after('fecha_hora');
        });

        Schema::table('pacientes', function (Blueprint $table) {
            // Duracion habitual de las sesiones de este paciente. Es solo el default que
            // el alta ofrece: si en un alta se cambia, se reescribe aca para que la
            // proxima ya venga con ese numero. No es dato de cobranza (no se audita, D-013).
            $table->unsignedSmallInteger('duracion_sesion_min')->default(50)->after('forma_pago');
        });
    }

    public function down(): void
    {
        Schema::table('sesiones', function (Blueprint $table) {
            $table->dropColumn('duracion_minutos');
        });

        Schema::table('pacientes', function (Blueprint $table) {
            $table->dropColumn('duracion_sesion_min');
        });
    }
};
