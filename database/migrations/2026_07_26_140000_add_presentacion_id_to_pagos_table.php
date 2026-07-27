<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Link del pago a la presentacion que salda (D-025, paso 2c). Es el UNICO toque
     * aditivo al modelo de plata que la Capa 2 previo: un pago origen=financiador puede
     * colgar del lote que cobro, para saber que presentacion entro.
     *
     * Nullable a proposito: los pagos del circuito chico (origen=paciente, o un
     * financiador sin lote armado) no tienen presentacion. nullOnDelete, NO cascade:
     * borrar un lote NUNCA puede evaporar plata cobrada —el pago sobrevive desasociado
     * (presentacion_id null), la fila de plata es la fuente de verdad (axioma 2)—.
     *
     * Aditiva pura: no cambia como se calcula el saldo. pendienteInstitucion() suma los
     * pagos origen=financiador del paciente con o sin este link; la columna es
     * trazabilidad del circuito, no entra en la formula. La invariante
     * saldo() == deudaPaciente() + pendienteInstitucion() queda intacta.
     */
    public function up(): void
    {
        Schema::table('pagos', function (Blueprint $table) {
            $table->foreignId('presentacion_id')
                ->nullable()
                ->after('sesion_id')
                ->constrained('presentaciones')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('pagos', function (Blueprint $table) {
            $table->dropConstrainedForeignId('presentacion_id');
        });
    }
};
