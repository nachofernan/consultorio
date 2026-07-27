<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Presentacion / lote de facturacion de obra social (D-025, Capa 2 / paso 2b).
     * Agrupa las sesiones de un (financiador, paciente, periodo) para seguirle el
     * circuito temporal a su cobro: que se facturo (y con que nro), cuando se presento
     * la documentacion, cuando deberia ingresar el pago y cuando ingreso.
     *
     * NO es una entidad de plata: el monto del lote se DERIVA de la parte institucional
     * ya congelada de sus sesiones (Sesion::parteInstitucion, D-023), no se guarda aca.
     * Esta tabla carga estado NUEVO —el seguimiento de gestion— a un grano NUEVO —el
     * lote—; no re-snapshotea nada ni toca saldo(). Por eso IPROSS queda afuera: paga la
     * familia, no hay factura a una institucion que presentar (D-025).
     *
     * La tabla nace completa (todos los campos del circuito) aunque 2b solo cablee el
     * armado y el monto derivado: las fechas y las transiciones de estado_gestion son
     * 2c. Partir el create en dos migraciones seria churn; las columnas cuestan poco, lo
     * que se estagea es la logica.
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

            // La institucion a la que se le factura este lote (la obra social). No es
            // nullable: una presentacion sin financiador no tiene sentido.
            $table->foreignId('financiador_id')
                ->constrained('financiadores')
                ->cascadeOnDelete();

            // El paciente cuyas sesiones agrupa. Grano financiador x paciente x periodo
            // (D-025): la cuenta corriente es por paciente, asi el pago institucional
            // sabe a que paciente atribuirse. Hipotesis hasta ver la planilla real.
            $table->foreignId('paciente_id')
                ->constrained('pacientes')
                ->cascadeOnDelete();

            // El mes atendido que cubre el lote. Se guarda normalizado al primer dia del
            // mes (la Action lo hace); el esquema 'mes_vencido' ancla su proyeccion de
            // cobro en este periodo, no en cuando se presento (D-025).
            $table->date('periodo');

            // Numero de factura emitida. SIN unique por ahora (D-025): se decide con el
            // dato real de la planilla. Nullable: se carga recien al facturar (2c).
            $table->string('nro_factura')->nullable();

            // Las tres fechas del circuito de gestion. Nullable: se van cargando a medida
            // que la presentacion avanza (2c). fecha_cobro_real es cuando ingreso la
            // plata; la fecha ESTIMADA de cobro no se guarda, se deriva con
            // CalculadorVencimiento (proyeccion blanda, D-025).
            $table->date('fecha_facturacion')->nullable();
            $table->date('fecha_presentacion')->nullable();
            $table->date('fecha_cobro_real')->nullable();

            // Donde esta parada la gestion del lote (D-025): pendiente_facturacion ->
            // facturado -> presentado -> cobrado / rechazado. String (SQLite no tiene
            // enum); se valida en el borde contra Presentacion::ESTADOS_GESTION. Las
            // transiciones son 2c; en 2b una presentacion nace y se queda en el default.
            $table->string('estado_gestion')->default('pendiente_facturacion');

            $table->text('observaciones')->nullable();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('presentaciones');
    }
};
