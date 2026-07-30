<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Presentacion: el lote de sesiones que se le presenta a una obra social / prestador de
     * un paciente. Es una ETIQUETA de seguimiento —no una maquina de plata—: agrupa los cobros
     * institucionales de las sesiones elegidas y les sigue el circuito con un estado simple
     * (creada -> presentada -> cobrada / rechazada). El monto se DERIVA de esos cobros
     * ({@see \App\Models\Presentacion::monto()}), no se guarda; los estados son etiquetas y
     * todavia no mueven plata (las acciones detras de cada etiqueta se cablean despues).
     *
     * La factura NO vive aca: la presentacion ya no carga el comprobante. Su relacion con la
     * entidad Factura se resuelve por separado, mas adelante.
     */
    public function up(): void
    {
        Schema::create('presentaciones', function (Blueprint $table) {
            $table->id();

            // Axioma 4: profesional_id viaja en TODAS las tablas del dominio desde el
            // dia uno. FK explicita a 'profesionales' (el inferido seria 'profesionals').
            $table->foreignId('profesional_id')
                ->constrained('profesionales')
                ->cascadeOnDelete();

            // La obra social / prestador al que se le presenta el lote. No es nullable:
            // una presentacion sin financiador no tiene sentido.
            $table->foreignId('financiador_id')
                ->constrained('financiadores')
                ->cascadeOnDelete();

            // El paciente cuyas sesiones agrupa. Una presentacion es de UN paciente (por
            // ahora); juntar varios pacientes en un lote es una etapa futura.
            $table->foreignId('paciente_id')
                ->constrained('pacientes')
                ->cascadeOnDelete();

            // El mes que cubre el lote, a criterio del usuario. NULLABLE: una presentacion
            // puede cruzar meses o no tener periodo asignado ("sin periodo"). Se guarda
            // normalizado al primer dia del mes cuando viene.
            $table->date('periodo')->nullable();

            // Donde esta parada la presentacion: creada -> presentada -> cobrada / rechazada.
            // String (SQLite no tiene enum); se valida en el borde contra
            // Presentacion::ESTADOS. Por ahora son etiquetas: la transicion mueve el estado,
            // no la plata.
            $table->string('estado')->default('creada');

            // Fechas del circuito. Nullable: columnas dormidas hasta que se cableen las
            // acciones de cada etiqueta (presentar carga fecha_presentacion, cobrar carga
            // fecha_cobro_real).
            $table->date('fecha_presentacion')->nullable();
            $table->date('fecha_cobro_real')->nullable();

            $table->text('observaciones')->nullable();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('presentaciones');
    }
};
