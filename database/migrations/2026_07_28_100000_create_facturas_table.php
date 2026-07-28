<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Factura: el comprobante fiscal que el profesional emitio, como SATELITE de
     * seguimiento (D-028). Unica tabla para TODOS los receptores —particular y obra
     * social— asi el profesional tiene un solo registro de las facturas que hizo, igual
     * que tiene uno de cobros. No toca la plata, no toca el saldo, no pega a AFIP: el
     * numero se carga a mano.
     *
     * No guarda monto: como la presentacion (D-025), el monto se DERIVA de la parte del
     * receptor de sus sesiones ya congeladas (Sesion::partePaciente / parteInstitucion,
     * D-023) via Factura::monto(). Agrupa sesiones por sesiones.factura_id (otra
     * migracion), no cargos: no existe la entidad Cargo (D-023).
     */
    public function up(): void
    {
        Schema::create('facturas', function (Blueprint $table) {
            $table->id();

            // Axioma 4: profesional_id en TODAS las tablas del dominio desde el dia uno.
            // FK explicita a 'profesionales' (el inferido seria 'profesionals').
            $table->foreignId('profesional_id')
                ->constrained('profesionales')
                ->cascadeOnDelete();

            // El receptor de la factura: exactamente UNO de los dos seteado (mismo patron
            // que pagos.origen, D-024). paciente = particular / copago de prepaga / IPROSS;
            // financiador = la parte institucional de obra social o prepaga. Nullable
            // ambos, nullOnDelete: borrar el receptor no borra el registro fiscal, lo deja
            // huerfano (el comprobante ya se emitio, es historia). La regla "exactamente
            // uno" se valida en el borde (Action), no con un CHECK del motor.
            $table->foreignId('paciente_id')
                ->nullable()
                ->constrained('pacientes')
                ->nullOnDelete();

            $table->foreignId('financiador_id')
                ->nullable()
                ->constrained('financiadores')
                ->nullOnDelete();

            // El numero que dio AFIP, cargado a mano. SIN unique (mismo criterio que
            // nro_factura en 2b, D-025): se decide con el dato real de la planilla.
            // Nullable: se puede registrar la intencion de facturar antes de tener el nro.
            $table->string('numero')->nullable();

            // Cuando se emitio el comprobante.
            $table->date('fecha_emision');

            // Tipo de comprobante (A/B/C u otro). Opcional y nullable a proposito (D-028):
            // no suma ni resta al MVP, pero la columna esta para cuando importe.
            $table->string('tipo')->nullable();

            $table->text('observaciones')->nullable();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('facturas');
    }
};
