<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Vincula el user que loguea con su tenant (Profesional). Nullable por ahora:
            // el user superadmin del back-office (Fase 3) no cuelga de ningun profesional.
            // FK explicita a 'profesionales' porque el inferido de Laravel seria 'profesionals'.
            $table->foreignId('profesional_id')
                ->nullable()
                ->after('id')
                ->constrained('profesionales')
                ->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropForeign(['profesional_id']);
            $table->dropColumn('profesional_id');
        });
    }
};
