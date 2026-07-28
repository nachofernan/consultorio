<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Linkea la sesion a la factura que la agrupa (D-028). Es el eje FISCAL, separado del
     * eje logistico del lote de obra social (presentacion_id): una sesion de obra social
     * lleva las dos columnas —el lote temporal y el comprobante— y no es redundante.
     *
     * nullOnDelete, igual que presentacion_id (2b, D-025): borrar la factura DESAGRUPA la
     * sesion, no la destruye. La sesion es el hecho que genera plata; la factura es un
     * satelite de seguimiento encima de ella.
     */
    public function up(): void
    {
        Schema::table('sesiones', function (Blueprint $table) {
            $table->foreignId('factura_id')
                ->nullable()
                ->after('presentacion_id')
                ->constrained('facturas')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('sesiones', function (Blueprint $table) {
            $table->dropConstrainedForeignId('factura_id');
        });
    }
};
