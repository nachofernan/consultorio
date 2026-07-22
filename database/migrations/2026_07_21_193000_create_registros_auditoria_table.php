<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Registro de auditoria por campo (D-013): quien cambio que campo de que
     * entidad, de que valor a que valor y cuando. Append-only e inmutable, mismo
     * espiritu que docs/DECISIONES.md — por eso solo lleva created_at, sin
     * updated_at: una fila nunca se edita, solo se agrega.
     */
    public function up(): void
    {
        Schema::create('registros_auditoria', function (Blueprint $table) {
            $table->id();

            // Axioma 4: profesional_id viaja en TODAS las tablas del dominio. El
            // registro pertenece al mismo tenant que la entidad auditada.
            $table->foreignId('profesional_id')
                ->constrained('profesionales')
                ->cascadeOnDelete();

            // Quien hizo el cambio. Nullable: un seeder o comando de consola corre
            // sin usuario logueado y el registro igual debe quedar. nullOnDelete:
            // si se borra el user, el registro historico se conserva sin autor.
            $table->foreignId('usuario_id')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            // Entidad auditada (polimorfico). Arranca acotado a Paciente (D-013),
            // pero la forma sirve para cualquier modelo del dominio.
            $table->string('auditable_type');
            $table->unsignedBigInteger('auditable_id');
            $table->index(['auditable_type', 'auditable_id']);

            // Campo auditado y su transicion de valor. Se guardan como string: es
            // un registro de seguimiento legible, no una copia tipada del dato.
            $table->string('campo');
            $table->string('valor_anterior')->nullable();
            $table->string('valor_nuevo')->nullable();

            // Solo created_at: la tabla es append-only, una fila no se actualiza.
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('registros_auditoria');
    }
};
