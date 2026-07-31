<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Cobro: un bloque de imputacion de la deuda de una sesion (D-029). El nombre tecnico
     * del primitivo es "imputacion"; la entidad se llama Cobro por legibilidad (decision del
     * usuario). Una sesion realizada es una deuda por su valor, y esa deuda se divide en uno o
     * varios cobros; cada cobro tiene monto, a quien se le imputa (paciente si financiador_id
     * es null, o esa institucion) y un estado (pendiente | cobrado | condonado).
     *
     * D-034 (completado): el saldo YA se deriva de estos cobros. CuentaCorriente hace
     * Σ valor_snapshot de sesiones que cobran − Σ cobros 'cobrado'/'condonado', y se retiro el
     * split automatico por copago_snapshot del modelo viejo. El usuario crea cada cobro a
     * mano; la sesion genera la necesidad de imputar, no un bloque.
     *
     * factura_id / presentacion_id son ETIQUETAS que se le pegan al cobro (D-029 invierte la
     * dependencia: el bloque existe primero, el comprobante/lote se le adjunta), no
     * contenedores. medio_pago / fecha_cobro se llenan solo cuando el cobro pasa a 'cobrado'.
     */
    public function up(): void
    {
        Schema::create('cobros', function (Blueprint $table) {
            $table->id();

            // Axioma 4: profesional_id viaja en TODAS las tablas del dominio desde el dia
            // uno. FK explicita a 'profesionales' (el inferido seria 'profesionals').
            // cascadeOnDelete: si se borra el tenant, se van sus cobros. El aislamiento
            // efectivo lo da el trait BelongsToProfesional en el modelo.
            $table->foreignId('profesional_id')
                ->constrained('profesionales')
                ->cascadeOnDelete();

            // La sesion cuya deuda divide este cobro. NULLABLE a proposito (D-029): el caso
            // "adelanto / plata sin adjudicar" existe (un cobro que todavia no cuelga de
            // ninguna sesion), pero NO se modela en Etapa 1; solo se deja la columna
            // nullable. nullOnDelete: si se borra la sesion, el cobro queda flotando en vez
            // de desaparecer (no se pierde plata), coherente con ese caso sin adjudicar.
            $table->foreignId('sesion_id')
                ->nullable()
                ->constrained('sesiones')
                ->nullOnDelete();

            // A quien se le imputa la parte institucional. NULL = lo paga el PACIENTE; con
            // valor = esa obra social / prepaga / financiador. nullOnDelete: borrar el
            // financiador no borra el cobro, lo deja como a cargo del paciente (historia).
            $table->foreignId('financiador_id')
                ->nullable()
                ->constrained('financiadores')
                ->nullOnDelete();

            // Monto del bloque. Mismo tipo que sesiones.valor_snapshot: unsignedInteger de
            // pesos enteros, nunca float (D-007). SQLite no tiene DECIMAL real y su afinidad
            // NUMERIC puede degradar a REAL en silencio.
            $table->unsignedInteger('monto');

            // Estado del cobro: pendiente | cobrado | condonado. Se guarda como string
            // (SQLite no tiene enum); la fuente unica y la validacion viven en el modelo
            // (Cobro::ESTADOS), no en esta columna.
            $table->string('estado')->default('pendiente');

            // Etiqueta fiscal (D-029): la factura se le ADJUNTA al cobro cuando se decide
            // facturar, no lo contiene. nullOnDelete: borrar la factura no borra la plata.
            $table->foreignId('factura_id')
                ->nullable()
                ->constrained('facturas')
                ->nullOnDelete();

            // Etiqueta de lote de obra social (D-029): un lote + fecha que se le pone a un
            // grupo de cobros pendientes de OS si el profesional lo necesita para correr
            // atras del pago. Opcional, no un pipeline obligatorio. nullOnDelete.
            $table->foreignId('presentacion_id')
                ->nullable()
                ->constrained('presentaciones')
                ->nullOnDelete();

            // Medio del cobro (transferencia | efectivo | ...). Se llena SOLO cuando el
            // cobro pasa a 'cobrado'. Nullable, sin enum cerrado, igual que pagos.medio_pago.
            $table->string('medio_pago')->nullable();

            // Cuando entro la plata de este cobro. Se llena SOLO cuando pasa a 'cobrado'.
            $table->date('fecha_cobro')->nullable();

            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('cobros');
    }
};
