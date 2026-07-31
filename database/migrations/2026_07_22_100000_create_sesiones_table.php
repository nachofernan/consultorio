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
        Schema::create('sesiones', function (Blueprint $table) {
            $table->id();

            // Axioma 4: profesional_id viaja en TODAS las tablas del dominio desde el
            // dia uno. FK explicita a 'profesionales' (el inferido seria 'profesionals').
            // cascadeOnDelete: si se borra el tenant, se van sus sesiones.
            $table->foreignId('profesional_id')
                ->constrained('profesionales')
                ->cascadeOnDelete();

            // El paciente al que pertenece la sesion. cascadeOnDelete: si se borra el
            // paciente, se van sus sesiones (hoy no pasa: el paciente se archiva, no se
            // borra; pero la integridad referencial se define igual).
            $table->foreignId('paciente_id')
                ->constrained('pacientes')
                ->cascadeOnDelete();

            $table->dateTime('fecha_hora');

            // Estado de la sesion: programada | realizada | cancelada | ausente. Solo
            // 'realizada' genera saldo (axioma 6). La logistica de reposicion no va en el
            // estado sino en repone_sesion_id (D-020: se retiraron 'reprogramada' y
            // 'recuperada'). Se guarda como string (SQLite no tiene enum); se valida en el
            // borde. La regla de que estados generan saldo vive centralizada en el
            // modelo Sesion, no en esta columna.
            $table->string('estado')->default('programada');

            // Congelamiento de valor (axioma 5): al pasar la sesion a realizada se
            // snapshotea aca el valor vigente del paciente. Si despues cambia el
            // arancel, esta sesion NO se recalcula. Nullable hasta que se congele.
            // unsignedInteger de pesos enteros, nunca float (D-007): SQLite no tiene
            // DECIMAL real y su afinidad NUMERIC puede degradar a REAL en silencio.
            $table->unsignedInteger('valor_snapshot')->nullable();

            $table->text('observaciones')->nullable();

            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('sesiones');
    }
};
