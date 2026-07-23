<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Arancel del paciente (D-018): la fuente unica del "valor vigente" del axioma 5.
     * Hasta ahora ese valor era implicito —se infería del valor_snapshot de la ultima
     * sesion— y se quedaba corto para pacientes sin historia y para proyectar en la
     * agenda (turnos 'programada' con valor_snapshot null). Con esta columna la agenda
     * proyecta el arancel en el turno y, al pasar a realizada/recuperada, lo congela.
     *
     * Nullable a proposito: si un paciente no lo tiene cargado, el alta de sesion sigue
     * cayendo al ingreso manual como hasta hoy. unsignedInteger de pesos enteros, nunca
     * float (D-007).
     */
    public function up(): void
    {
        Schema::table('pacientes', function (Blueprint $table) {
            $table->unsignedInteger('arancel')->nullable()->after('duracion_sesion_min');
        });

        // Backfill: cada paciente hereda como arancel el valor_snapshot de su ultima
        // sesion que tenga valor (la mas reciente por fecha_hora con valor_snapshot no
        // null). Los que no tengan ninguna sesion valorada quedan en null y seguiran
        // con ingreso manual hasta que se les cargue el arancel.
        //
        // Se usa el query builder (no el modelo) a proposito: agnostico de motor (corre
        // sobre SQLite) y desacoplado del global scope BelongsToProfesional. La migracion
        // corre sin usuario logueado, asi que el scope no filtraria igual (D-010); usar
        // DB::table evita depender de eso y recorre TODOS los pacientes de TODOS los
        // tenants, que es lo correcto en un backfill.
        DB::table('pacientes')->orderBy('id')->each(function ($paciente) {
            $valor = DB::table('sesiones')
                ->where('paciente_id', $paciente->id)
                ->whereNotNull('valor_snapshot')
                ->orderByDesc('fecha_hora')
                ->value('valor_snapshot');

            if ($valor !== null) {
                DB::table('pacientes')
                    ->where('id', $paciente->id)
                    ->update(['arancel' => $valor]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('pacientes', function (Blueprint $table) {
            $table->dropColumn('arancel');
        });
    }
};
