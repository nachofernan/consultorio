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
        Schema::create('pacientes', function (Blueprint $table) {
            $table->id();

            // Axioma 4: profesional_id viaja en TODAS las tablas del dominio desde el
            // dia uno. FK explicita a 'profesionales' (el inferido seria 'profesionals').
            // cascadeOnDelete: si se borra el tenant, se van sus pacientes.
            $table->foreignId('profesional_id')
                ->constrained('profesionales')
                ->cascadeOnDelete();

            $table->string('nombre');
            $table->string('apellido');

            // Datos personales de la ficha; todos opcionales. No son decision de
            // seguimiento: si se pisan, se pisan (no se auditan).
            $table->date('fecha_nacimiento')->nullable();
            $table->string('dni')->nullable();

            // Contacto de la ficha; opcional (un paciente puede no tener mail cargado).
            $table->string('telefono')->nullable();
            $table->string('email')->nullable();

            // Discriminador de modalidad de cobro (README §7). El circuito chico solo
            // usa 'particular'; obra_social/prepaga/ipross llegan con financiadores.
            // Se guarda como string (SQLite no tiene enum); se valida en el borde.
            $table->string('tipo_cobertura')->default('particular');

            // Ciclo de vida del paciente: activo | pausado | en_alta | inactivo.
            $table->string('estado')->default('activo');

            // Frecuencia de atencion de referencia: semanal | dos_semanales | quincenal
            // | mensual. Es una guia, no un contrato: la cadencia real la define cada
            // sesion. Nullable = todavia no fijada. Es decision de seguimiento (se audita).
            $table->string('frecuencia_atencion')->nullable();

            // Forma de pago habitual del paciente: transferencia | efectivo. El medio
            // real de cada cobro vive en el pago; esto es el default de la ficha.
            $table->string('forma_pago')->nullable();

            $table->boolean('solicita_factura')->default(false);

            $table->text('observaciones')->nullable();

            // Inicio del tratamiento.
            $table->date('fecha_alta')->nullable();

            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('pacientes');
    }
};
