<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Financiadores: obras sociales, prepagas e IPROSS configurables por profesional
     * (README §8.2). Capa 0 (D-014, sprint de financiadores): solo el catalogo y su
     * tipo, para poder clasificar a los pacientes. Los plazos/esquemas de cobro y el
     * circuito de gestion (facturacion, presentacion, vencimiento) NO se modelan
     * todavia: los lee la Capa 2, meterlos ahora seria columnas que nadie consume.
     */
    public function up(): void
    {
        Schema::create('financiadores', function (Blueprint $table) {
            $table->id();

            // Axioma 4: profesional_id viaja en TODAS las tablas del dominio desde el
            // dia uno. FK explicita a 'profesionales' (el inferido seria
            // 'profesionals'). cascadeOnDelete: si se borra el tenant, se van sus
            // financiadores.
            $table->foreignId('profesional_id')
                ->constrained('profesionales')
                ->cascadeOnDelete();

            $table->string('nombre');

            // Que clase de financiador es (README §7): obra_social | prepaga | ipross
            // | otro. Se guarda como string (SQLite no tiene enum); se valida en el
            // borde. El tipo es intrinseco a la entidad y mas adelante gobierna
            // comportamiento (prepaga => copago, obra_social => circuito de gestion).
            $table->string('tipo');

            $table->text('observaciones')->nullable();

            // Baja logica: un financiador no se borra (queda referenciado por pacientes
            // y, mas adelante, por cargos), se archiva. Mismo espiritu que la baja
            // logica del paciente, pero como el financiador no tiene un ciclo de vida
            // rico alcanza un booleano.
            $table->boolean('activo')->default(true);

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('financiadores');
    }
};
