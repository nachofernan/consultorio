<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Plazos de cobro del financiador (D-025, Capa 2 / paso 2a). Son los tres campos
     * que D-016 aplazo a proposito hasta tener el circuito de gestion: gobiernan la
     * proyeccion de "cuando deberia ingresar el pago" que hace CalculadorVencimiento.
     * Base compartida obra social + IPROSS.
     *
     * Los tres nullable, sin default y sin backfill: un financiador sin esquema
     * definido simplemente no proyecta fecha (y el particular ni tiene financiador).
     * Aditiva pura, no toca ninguna fila existente ni el saldo (2a no es zona plata).
     */
    public function up(): void
    {
        Schema::table('financiadores', function (Blueprint $table) {
            // Como se cobra: 'dias_fijos' (paga a X dias de presentar la
            // documentacion) | 'mes_vencido' (paga a fin del mes siguiente al periodo
            // atendido, sin importar cuando se presento). String porque SQLite no tiene
            // enum; se valida en el borde contra Financiador::ESQUEMAS.
            $table->string('esquema_pago')->nullable()->after('tipo');

            // Dias del esquema 'dias_fijos'. Ignorado por 'mes_vencido' (que ancla en
            // el periodo, no en un plazo contado).
            $table->unsignedSmallInteger('plazo_dias')->nullable()->after('esquema_pago');

            // Dia del mes hasta el que se puede presentar la documentacion. En 2a solo
            // se guarda; lo consume la alerta de "presentado fuera de fecha" (2d).
            $table->unsignedTinyInteger('dia_limite_presentacion')->nullable()->after('plazo_dias');
        });
    }

    public function down(): void
    {
        Schema::table('financiadores', function (Blueprint $table) {
            $table->dropColumn(['esquema_pago', 'plazo_dias', 'dia_limite_presentacion']);
        });
    }
};
