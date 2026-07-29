<?php

namespace App\Actions\Presentaciones;

use App\Actions\Cobros\RegistrarCobro;
use App\Actions\Sesiones\ActualizarSesionAction;
use App\Models\Cobro;
use App\Models\Factura;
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
 * Toca la plata en UN solo punto: {@see registrarCobro()} da vuelta los COBROS institucionales
 * del lote a 'cobrado' (Etapa 3 de D-029; antes creaba un Pago), lo que baja
 * {@see CuentaCorriente::pendienteInstitucion()}. Los demas pasos (facturar, presentar,
 * rechazar) son seguimiento puro —cargan fechas y avanzan el estado, no mueven un peso—. La
 * invariante saldo == deudaPaciente + pendienteInstitucion queda intacta: se saldan cobros con
 * financiador_id, asi que baja el pendiente sin tocar la deuda del paciente.
 *
 * Las transiciones del lote NO se auditan con registros_auditoria: la propia Presentacion con
 * sus cuatro fechas ES el registro del circuito (D-013 audita decisiones de seguimiento del
 * paciente/sesion, no el tracking de gestion de un lote). El cobro de cada bloque sí deja
 * rastro —lo asienta {@see RegistrarCobro::cobrar()}, que audita el 'estado' del cobro—.
 *
 * CABLE COLGADO (Etapa 3, D-029): el cobro PARCIAL de la obra social (paga de menos, el resto
 * queda pendiente) no esta modelado — cobrar el lote da vuelta TODOS sus bloques institucionales
 * pendientes, entero. Cuando se cierre el circuito de OS (Etapa 5) se decide como se parte un
 * bloque para un cobro parcial. Por eso registrarCobro() ya no recibe un $monto.
 *
 * Las guardas de orden son minimas pero presentes: no se presenta sin factura, no se
 * cobra sin factura ni sobre un lote rechazado, no se rechaza algo ya cobrado. Re-facturar
 * corrige (nro/fecha mal cargados) sin romper nada. No es una maquina de estados rigida:
 * es el minimo para que el circuito tenga sentido y no se cargue plata sobre un lote
 * imposible.
 */
class GestionarPresentacion
{
    // El cobro de un lote se resuelve saldando cada bloque via el mismo Action que la ficha
    // (RegistrarCobro): un solo camino para dar vuelta un cobro, con su auditoria.
    public function __construct(private RegistrarCobro $registrador) {}

    /**
     * Factura el lote: crea la {@see Factura} (comprobante fiscal, receptor = el financiador
     * del lote, D-028), le etiqueta los BLOQUES INSTITUCIONALES (financiador_id no-null, D-029
     * Etapa 4) de las sesiones del lote —la parte del paciente de esas sesiones va en su factura
     * a particular, no aca— y avanza el estado a 'facturado'. No mueve plata: la factura deriva
     * su monto de la Σ de esos bloques ya congelados, igual que {@see Presentacion::monto()}.
     *
     * Re-facturar (el lote ya tiene factura) corrige nro/fecha mal cargados SOBRE la misma
     * factura, sin crear una segunda ni re-linkear: es seguimiento, no un evento nuevo.
     *
     * Cubierto por: GestionarPresentacionTest ('facturar crea la factura, etiqueta los bloques
     * institucionales y avanza a facturado', 're-facturar corrige el nro sin duplicar la
     * factura').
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

            Cobro::query()
                ->whereIn('sesion_id', $presentacion->sesiones()->select('id'))
                ->whereNotNull('financiador_id')
                ->where('estado', '!=', 'condonado')
                ->update(['factura_id' => $factura->id]);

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
     * Registra el cobro de la obra social (D-025 2c, Etapa 3 de D-029). ACA se toca la plata:
     * da vuelta a 'cobrado' TODOS los cobros institucionales pendientes (financiador_id no-null)
     * de las sesiones del lote, via {@see RegistrarCobro::cobrar()} —que asienta cada bloque con
     * su medio y fecha y lo audita—. Eso baja {@see CuentaCorriente::pendienteInstitucion()} por
     * el monto de esos bloques. Ademas carga fecha_cobro_real y marca el lote 'cobrado'.
     *
     * El cobro es ENTERO: el lote se salda completo. El cobro parcial de la OS (paga de menos,
     * el resto sigue pendiente) es un cable colgado hasta Etapa 5 —ver el docblock de la clase—;
     * por eso ya no hay un $monto editable.
     *
     * Guarda: solo se cobra un lote ya facturado y no rechazado. Cobrar sin factura o sobre un
     * rechazo es incoherente (RuntimeException). Devuelve la presentacion mutada en 'cobrado'.
     *
     * Cubierto por: GestionarPresentacionTest ('registrar cobro salda los bloques institucionales
     * y baja el pendiente', 'el cobro no rompe la invariante del paciente', 'cobrar sin facturar
     * se bloquea', 'cobrar un lote rechazado se bloquea').
     */
    public function registrarCobro(
        Presentacion $presentacion,
        CarbonInterface $fecha,
        string $medioPago = 'transferencia',
    ): Presentacion {
        if ($presentacion->factura_id === null) {
            throw new RuntimeException('No se puede registrar un cobro de un lote que todavía no se facturó.');
        }

        if ($presentacion->estado_gestion === 'rechazado') {
            throw new RuntimeException('No se puede registrar un cobro de un lote rechazado.');
        }

        $cobros = Cobro::query()
            ->whereIn('sesion_id', $presentacion->sesiones()->select('id'))
            ->whereNotNull('financiador_id')
            ->where('estado', 'pendiente')
            ->get();

        foreach ($cobros as $cobro) {
            $this->registrador->cobrar($cobro, $medioPago, $fecha->toDateString());
        }

        $presentacion->update([
            'fecha_cobro_real' => $fecha,
            'estado_gestion' => 'cobrado',
        ]);

        return $presentacion;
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
     * camino (revertir el bloque, {@see RegistrarCobro::revertir()})—.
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
