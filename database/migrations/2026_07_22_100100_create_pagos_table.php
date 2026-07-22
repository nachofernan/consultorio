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
        Schema::create('pagos', function (Blueprint $table) {
            $table->id();

            // Axioma 4: profesional_id en toda tabla del dominio. FK explicita a
            // 'profesionales'. cascadeOnDelete: si se borra el tenant, se van sus pagos.
            $table->foreignId('profesional_id')
                ->constrained('profesionales')
                ->cascadeOnDelete();

            // El paciente que paga. En el circuito chico el unico que paga es el propio
            // paciente (no hay financiadores todavia). cascadeOnDelete.
            $table->foreignId('paciente_id')
                ->constrained('pacientes')
                ->cascadeOnDelete();

            // Sesion que este pago cancela. NULLABLE a proposito: un pago sin sesion es
            // un anticipo / saldo a favor (el paciente pago antes de que la sesion
            // estuviera cargada). Se le asigna sesion_id despues con un update simple.
            // No hay tabla de aplicacion de pagos (se descarto por sobreingenieria para
            // el estado actual, ver D-014): un pago que cubre varias sesiones son varios
            // registros de Pago, y un pago parcial son dos registros con la misma
            // sesion_id. nullOnDelete: si se borra la sesion, el pago queda como anticipo
            // en vez de desaparecer (no se pierde plata cobrada).
            $table->foreignId('sesion_id')
                ->nullable()
                ->constrained('sesiones')
                ->nullOnDelete();

            // Monto recibido. unsignedInteger de pesos enteros, nunca float (D-007).
            $table->unsignedInteger('monto');

            $table->date('fecha');

            // Medio del cobro: transferencia | efectivo | ... Sin enum cerrado todavia.
            $table->string('medio_pago')->nullable();

            $table->text('observaciones')->nullable();

            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('pagos');
    }
};
