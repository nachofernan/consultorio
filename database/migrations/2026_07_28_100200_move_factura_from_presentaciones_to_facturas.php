<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Muda el comprobante fiscal de la presentacion a la entidad Factura (D-028). Hasta
     * D-025 la factura de obra social vivia pegada al lote (nro_factura / fecha_facturacion
     * como columnas de presentaciones). Ahora la factura es una entidad propia, unica para
     * particular y obra social, y la presentacion la REFERENCIA via factura_id.
     *
     * No hay data migration: entorno de desarrollo con SQLite y sin datos productivos; los
     * lotes existentes se rearman con migrate:fresh. Las columnas viejas se descartan porque
     * su verdad ahora es la factura linkeada (GestionarPresentacion::facturar la crea).
     */
    public function up(): void
    {
        Schema::table('presentaciones', function (Blueprint $table) {
            // La factura emitida para este lote de obra social. Nullable: un lote recien
            // armado (pendiente_facturacion) todavia no tiene factura. nullOnDelete:
            // borrar la factura devuelve el lote a "sin facturar" sin destruirlo.
            $table->foreignId('factura_id')
                ->nullable()
                ->after('periodo')
                ->constrained('facturas')
                ->nullOnDelete();

            $table->dropColumn(['nro_factura', 'fecha_facturacion']);
        });
    }

    public function down(): void
    {
        Schema::table('presentaciones', function (Blueprint $table) {
            $table->dropConstrainedForeignId('factura_id');
            $table->string('nro_factura')->nullable()->after('periodo');
            $table->date('fecha_facturacion')->nullable()->after('nro_factura');
        });
    }
};
