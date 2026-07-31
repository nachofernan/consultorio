<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Conecta el paciente con su financiador de cobertura: que cobertura tiene
     * (obra social, prepaga, IPROSS), aunque no le pague. Atributo administrativo.
     *
     * (Hubo tambien un pagador_financiador_id —"quien le paga habitualmente"— que
     * partia la plata por sesion (D-023). Se retiro: desde D-034 el split real lo
     * llevan los cobros, no un pagador fijo del paciente. La cobertura es hoy el
     * unico eje financiador de la ficha.)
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

            $table->dropColumn('tipo_cobertura');
        });
    }

    public function down(): void
    {
        Schema::table('pacientes', function (Blueprint $table) {
            $table->dropConstrainedForeignId('cobertura_financiador_id');

            $table->string('tipo_cobertura')->default('particular')->after('email');
        });
    }
};
