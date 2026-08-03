<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Suma el circuito de seguimiento de una factura PARTICULAR: creada -> presentada ->
     * cobrada, sin 'rechazada' (para eso está eliminar la factura). Es una etiqueta —igual
     * que {@see \App\Models\Presentacion} (axioma 2)—: recién {@see \App\Actions\Facturas\GestionarFactura::saldar()}
     * (opcional, nunca automático) cobra de verdad los bloques pendientes de la factura.
     *
     * Las facturas INSTITUCIONALES (de una presentación) no se editan por acá: su estado se
     * sincroniza solo, copiando el de la presentación ({@see \App\Actions\Presentaciones\EditarPresentacion}) —
     * un solo circuito de verdad por esa plata, sin dos etiquetas "cobrada" compitiendo.
     */
    public function up(): void
    {
        Schema::table('facturas', function (Blueprint $table) {
            $table->string('estado')->default('creada');
        });
    }

    public function down(): void
    {
        Schema::table('facturas', function (Blueprint $table) {
            $table->dropColumn('estado');
        });
    }
};
