<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Conecta el paciente con sus financiadores en los dos ejes independientes que
     * pueden no coincidir (sprint de financiadores, Capa 0):
     *
     *  - cobertura_financiador_id: que cobertura tiene el paciente (obra social,
     *    prepaga, IPROSS), aunque no le pague. Atributo administrativo.
     *  - pagador_financiador_id: quien le paga habitualmente. null = particular
     *    (paga el propio paciente). Es el pagador por defecto; la verdad de quien
     *    paga una sesion puntual sera del cargo (Capa 1).
     *
     * Se elimina la columna tipo_cobertura: queda subsumida por la cobertura. El
     * "tipo de cobertura" (particular / obra_social / prepaga / ipross) ahora se
     * deriva del tipo del financiador de cobertura (o 'particular' si no tiene),
     * asi no hay dos fuentes que puedan contradecirse.
     */
    public function up(): void
    {
        Schema::table('pacientes', function (Blueprint $table) {
            // nullOnDelete: si se archiva/borra un financiador el paciente no se
            // borra, solo pierde la referencia. (La baja del financiador es logica
            // via 'activo'; el delete duro es un caso de borde.)
            $table->foreignId('cobertura_financiador_id')
                ->nullable()
                ->after('email')
                ->constrained('financiadores')
                ->nullOnDelete();

            $table->foreignId('pagador_financiador_id')
                ->nullable()
                ->after('cobertura_financiador_id')
                ->constrained('financiadores')
                ->nullOnDelete();

            $table->dropColumn('tipo_cobertura');
        });
    }

    public function down(): void
    {
        Schema::table('pacientes', function (Blueprint $table) {
            $table->dropConstrainedForeignId('cobertura_financiador_id');
            $table->dropConstrainedForeignId('pagador_financiador_id');

            $table->string('tipo_cobertura')->default('particular')->after('email');
        });
    }
};
