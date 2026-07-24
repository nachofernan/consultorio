<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * D-020: 'estado' mezclaba dos ejes. Uno de asistencia/plata (¿pasó? ¿cobra?) y uno de
 * logistica (¿por que esta este turno aca?). 'recuperada' era financieramente identica a
 * 'realizada' y 'reprogramada' a 'cancelada': seis etiquetas para dos comportamientos.
 *
 * El eje logistico se muda a su propia columna. 'estado' baja a cuatro valores y vuelve a
 * significar una sola cosa.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sesiones', function (Blueprint $table) {
            // El eje logistico (D-020): esta sesion repone a aquella. Nullable y sin UI
            // todavia — la estructura queda armada para cuando se quiera marcar la
            // reposicion, que es pantalla, no dominio. nullOnDelete: si se borra la
            // sesion repuesta, la que la reponia sobrevive y queda suelta.
            $table->foreignId('repone_sesion_id')
                ->nullable()
                ->after('estado')
                ->constrained('sesiones')
                ->nullOnDelete();
        });

        // Los estados viejos se mapean a su equivalente financiero, que es lo que en los
        // hechos siempre fueron. No se deja rastro en registros_auditoria: esto es una
        // migracion de esquema, no la decision de un humano sobre una sesion. Las
        // entradas de auditoria que ya nombran 'recuperada'/'reprogramada' se dejan como
        // estan: son historia y no se reescribe el pasado.
        DB::table('sesiones')->where('estado', 'recuperada')->update(['estado' => 'realizada']);
        DB::table('sesiones')->where('estado', 'reprogramada')->update(['estado' => 'cancelada']);
    }

    /**
     * El mapeo de estados NO se revierte: 'recuperada' y 'reprogramada' se fusionaron con
     * su equivalente y no hay forma de saber cuales eran cuales. Bajar esta migracion
     * devuelve el esquema, no los datos.
     */
    public function down(): void
    {
        Schema::table('sesiones', function (Blueprint $table) {
            $table->dropConstrainedForeignId('repone_sesion_id');
        });
    }
};
