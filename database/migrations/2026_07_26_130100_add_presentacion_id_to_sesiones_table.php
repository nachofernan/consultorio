<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Link de la sesion a la presentacion que la agrupa (D-025, paso 2b). Mismo patron
     * de FK nullable que sesion_id en pagos (D-014): null = sesion todavia no incluida
     * en ningun lote (particular, o realizada aun sin presentar).
     *
     * nullOnDelete a proposito, NO cascade: la sesion es la fuente de verdad de la plata
     * (axioma 2). Si se borra una presentacion, sus sesiones se DESAGRUPAN (vuelven a
     * presentacion_id null), no se destruyen —borrar el lote nunca puede orfanar ni
     * evaporar plata congelada—. Aditiva pura: no toca valor_snapshot ni el saldo; la
     * invariante saldo() == deudaPaciente() + pendienteInstitucion() queda intacta.
     */
    public function up(): void
    {
        Schema::table('sesiones', function (Blueprint $table) {
            $table->foreignId('presentacion_id')
                ->nullable()
                ->after('repone_sesion_id')
                ->constrained('presentaciones')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('sesiones', function (Blueprint $table) {
            $table->dropConstrainedForeignId('presentacion_id');
        });
    }
};
