<?php

namespace App\Actions\Presentaciones;

use App\Actions\Sesiones\ActualizarSesionAction;
use App\Models\Factura;
use App\Models\Pago;
use App\Models\Presentacion;
use App\Services\CuentaCorriente;
use Carbon\CarbonInterface;
use RuntimeException;

/**
 * Le maneja el circuito temporal a una presentacion ya armada (D-025, paso 2c): la
 * factura, la presenta, le registra el cobro y —si la obra social la devuelve— la
 * rechaza. Es la via UNICA por la que avanza el estado_gestion de un lote, igual que
 * {@see ActualizarSesionAction} lo es para una sesion: concentra
 * "avanzar el estado + cargar la fecha + (en el cobro) mover la plata bien" para que
 * ningun componente Livewire decida el circuito (axioma 3).
 *
 * Toca la plata en UN solo punto: {@see registrarCobro()} crea el Pago origen=financiador
 * que baja {@see CuentaCorriente::pendienteInstitucion()}. Los demas pasos
 * (facturar, presentar, rechazar) son seguimiento puro —cargan fechas y avanzan el
 * estado, no mueven un peso—. La invariante saldo == deudaPaciente + pendienteInstitucion
 * queda intacta: el cobro es origen=financiador, asi que resta del pendiente sin tocar el
 * saldo global de otra forma que la ya prevista.
 *
 * Las transiciones NO se auditan con registros_auditoria: la propia Presentacion con sus
 * cuatro fechas ES el registro del circuito (D-013 audita decisiones de seguimiento del
 * paciente/sesion, no el tracking de gestion de un lote). El unico evento de plata —el
 * cobro— deja su rastro como Pago, la fuente de verdad de lo cobrado (axioma 2).
 *
 * Las guardas de orden son minimas pero presentes: no se presenta sin factura, no se
 * cobra sin factura ni sobre un lote rechazado, no se rechaza algo ya cobrado. Re-facturar
 * corrige (nro/fecha mal cargados) sin romper nada. No es una maquina de estados rigida:
 * es el minimo para que el circuito tenga sentido y no se cargue plata sobre un lote
 * imposible.
 */
class GestionarPresentacion
{
    /**
     * Factura el lote: crea la {@see Factura} (comprobante fiscal, receptor = el financiador
     * del lote, D-028), le linkea las MISMAS sesiones que agrupa el lote (eje fiscal sobre el
     * eje logistico) y avanza el estado a 'facturado'. No mueve plata: la factura es un
     * satelite que deriva su monto de las sesiones ya congeladas, igual que
     * {@see Presentacion::monto()}.
     *
     * Re-facturar (el lote ya tiene factura) corrige nro/fecha mal cargados SOBRE la misma
     * factura, sin crear una segunda ni re-linkear: es seguimiento, no un evento nuevo.
     *
     * Cubierto por: GestionarPresentacionTest ('facturar crea la factura, linkea las sesiones
     * y avanza a facturado', 're-facturar corrige el nro sin duplicar la factura').
     */
    public function facturar(Presentacion $presentacion, CarbonInterface $fecha, string $nroFactura): Presentacion
    {
        // Se mira el atributo factura_id, no la relacion ->factura: re-facturar reusa la
        // misma instancia del lote, cuya relacion quedaria cacheada en null tras el primer
        // facturar y crearia una segunda factura.
        if ($presentacion->factura_id === null) {
            $factura = Factura::create([
                'profesional_id' => $presentacion->profesional_id,
                'financiador_id' => $presentacion->financiador_id,
                'numero' => $nroFactura,
                'fecha_emision' => $fecha,
            ]);

            $presentacion->sesiones()->update(['factura_id' => $factura->id]);

            $presentacion->update([
                'factura_id' => $factura->id,
                'estado_gestion' => 'facturado',
            ]);

            return $presentacion;
        }

        // Re-facturar: corrige nro/fecha sobre la misma factura (se recarga para que apliquen
        // los casts), sin crear una segunda ni re-linkear sesiones.
        $presentacion->factura()->first()->update([
            'numero' => $nroFactura,
            'fecha_emision' => $fecha,
        ]);
        $presentacion->update(['estado_gestion' => 'facturado']);

        return $presentacion;
    }

    /**
     * Marca el lote como presentado ante la obra social: guarda la fecha de presentacion y
     * avanza a 'presentado'. Es el ancla del vencimiento por 'dias_fijos'
     * ({@see Presentacion::fechaCobroEstimada()}): recien con esta fecha hay estimacion de
     * cobro en ese esquema.
     *
     * Guarda: no se puede presentar lo que no se facturo (sin factura linkeada →
     * RuntimeException). El circuito real es facturar → presentar; presentar sin factura
     * es un dato incoherente, no un caso valido.
     *
     * Cubierto por: GestionarPresentacionTest ('presentar carga la fecha y avanza a
     * presentado', 'presentar sin facturar se bloquea').
     */
    public function presentar(Presentacion $presentacion, CarbonInterface $fecha): Presentacion
    {
        if ($presentacion->factura_id === null) {
            throw new RuntimeException('No se puede presentar un lote que todavía no se facturó.');
        }

        $presentacion->update([
            'fecha_presentacion' => $fecha,
            'estado_gestion' => 'presentado',
        ]);

        return $presentacion;
    }

    /**
     * Registra el cobro de la obra social (D-025, paso 2c). ACA se toca la plata: crea un
     * {@see Pago} origen=financiador a nivel lote (sesion_id null: la OS transfiere por la
     * presentacion, no por sesion) con presentacion_id apuntando al lote, carga
     * fecha_cobro_real y marca el estado 'cobrado'.
     *
     * El $monto es EDITABLE (el caller lo prefillea con {@see Presentacion::monto()} pero
     * puede diferir): si la obra social paga de menos —rechazo parcial—, el resto queda
     * pendiente y se salda con otro cobro, exactamente como el circuito chico modela un
     * pago parcial con varios registros de Pago (D-014). Por eso el pago baja
     * {@see CuentaCorriente::pendienteInstitucion()} por su monto real, no
     * por el monto derivado del lote: la plata es la que entro, no la que se esperaba.
     *
     * Guarda: solo se cobra un lote ya facturado y no rechazado. Cobrar sin factura o sobre
     * un rechazo es incoherente (RuntimeException). Devuelve el Pago creado —el artefacto
     * de plata nuevo—; la presentacion queda mutada en 'cobrado'.
     *
     * Cubierto por: GestionarPresentacionTest ('registrar cobro crea el pago institucional
     * y baja el pendiente', 'un cobro parcial deja el resto pendiente', 'el cobro no rompe
     * la invariante del paciente', 'cobrar sin facturar se bloquea', 'cobrar un lote
     * rechazado se bloquea').
     */
    public function registrarCobro(
        Presentacion $presentacion,
        int $monto,
        CarbonInterface $fecha,
        string $medioPago = 'transferencia',
    ): Pago {
        if ($presentacion->factura_id === null) {
            throw new RuntimeException('No se puede registrar un cobro de un lote que todavía no se facturó.');
        }

        if ($presentacion->estado_gestion === 'rechazado') {
            throw new RuntimeException('No se puede registrar un cobro de un lote rechazado.');
        }

        $pago = Pago::create([
            'profesional_id' => $presentacion->profesional_id,
            'paciente_id' => $presentacion->paciente_id,
            'sesion_id' => null,
            'presentacion_id' => $presentacion->id,
            'origen' => 'financiador',
            'monto' => $monto,
            'fecha' => $fecha,
            'medio_pago' => $medioPago,
        ]);

        $presentacion->update([
            'fecha_cobro_real' => $fecha,
            'estado_gestion' => 'cobrado',
        ]);

        return $pago;
    }

    /**
     * Marca el lote como rechazado por la obra social. Solo mueve el estado_gestion (y,
     * si viene, deja el motivo en observaciones): NO toca la plata. La parte institucional
     * de las sesiones sigue pendiente en {@see CuentaCorriente::pendienteInstitucion()}
     * —el rechazo no la reasigna al paciente ni la da de baja: eso es una decision aparte,
     * fuera del alcance de 2c—. La honestidad es que la plata quedo sin resolver, y asi se
     * ve.
     *
     * Guarda: no se rechaza un lote ya cobrado (RuntimeException) —si ya entro la plata, un
     * rechazo posterior seria una contradiccion; corregir un cobro mal cargado es otro
     * camino (borrar el pago, D-022)—.
     *
     * Cubierto por: GestionarPresentacionTest ('rechazar marca el estado y no mueve la
     * plata', 'rechazar un lote cobrado se bloquea').
     */
    public function rechazar(Presentacion $presentacion, ?string $motivo = null): Presentacion
    {
        if ($presentacion->estado_gestion === 'cobrado') {
            throw new RuntimeException('No se puede rechazar un lote que ya se cobró.');
        }

        $presentacion->update([
            'estado_gestion' => 'rechazado',
            'observaciones' => $motivo ?? $presentacion->observaciones,
        ]);

        return $presentacion;
    }
}
