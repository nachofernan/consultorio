# Roadmap

Las fases del proyecto, en orden. Se tachan a medida que avanzan. El detalle del negocio está en
`README.md` §14; acá está el estado real de ejecución. El cruce contra lo que pidió la profesional
está en `docs/ANALISIS-NECESIDADES.md` (foto al 2026-07-26).

**Regla de arranque:** el núcleo financiero (pacientes → sesiones → cargos → pagos → cuenta
corriente) viene antes que la agenda y antes que cualquier pantalla linda. Si el estado de cuenta
no es confiable, nada de lo demás vale la pena.

---

## Fase 0 — Base técnica ✅ (2026-07-21)

- [x] Proyecto Laravel 12 creado (`consultorio/`).
- [x] Livewire 4 instalado.
- [x] Tailwind 4 (viene integrado en el esqueleto vía Vite).
- [x] SQLite configurado, migraciones base corridas (`users`, `cache`, `jobs`).
- [x] Localización AR (timezone, locale `es`, faker `es_AR`).
- [x] Gobernanza del repo: `CLAUDE.md`, agentes (`mentor`/`senior`/`junior`), `docs/`.
- [x] Git inicializado, primer commit.

## Fase 1 — Núcleo financiero (MVP) ⏳

El orden interno es de menor a mayor dependencia; cada paso deja algo testeable.

- [x] **Profesional (tenant)** — modelo, migración y seeder del profesional único. `users.profesional_id`
      + auth mínima (login/logout) + dashboard shell. Global scope por `profesional_id` → resuelto con
      `pacientes` (trait `BelongsToProfesional`, D-010).
- [x] **Pacientes** — modelo + migración + global scope multi-tenant + CRUD Livewire (listado con
      búsqueda + baja lógica, ficha alta/edición) + tests (Pest). Ficha del circuito chico
      *particular* (sin `frecuencia` ni `financiador_id`, D-011). Layout `panel` con navegación.
- [ ] **Ficha — campos del brief pendientes**: `frecuencia` (semanal/quincenal/mensual/2x semana,
      diferida en D-011) y **exponer "último aumento"** en la ficha (el dato ya se audita — D-018 —,
      falta mostrarlo). Chicos y muy visibles. Ver `docs/ANALISIS-NECESIDADES.md`.
- [~] **Financiadores** — *Capa 0 (D-016):* entidad `Financiador` (obra social / prepaga / IPROSS /
      otro) + CRUD Livewire + clasificación del paciente en dos ejes independientes
      (`cobertura_financiador_id` y `pagador_financiador_id`); `tipo_cobertura` pasa a derivarse de
      la cobertura. *Capa 1 — split (D-023):* `copago` del paciente, `copago_snapshot` congelado,
      `pagos.origen`, y el saldo partido en deuda-del-paciente vs pendiente-de-institución —**sin**
      entidad `Cargo`, todo derivado—. *Falta (Capa 2 — D-025):* el circuito de facturación de obra
      social (entidad `Presentacion`, plazos, facturación, presentación, vencimiento) — desglosado
      abajo en "Circuito de obra social".
- [ ] **Valores de sesión** — historial de aranceles por paciente (versionado). Resuelve "valor
      actual" y "último aumento".
- [x] **Sesiones** — modelo + migración + estado + congelamiento de valor (`valor_snapshot`) al
      pasar a `realizada`/`recuperada`. Regla "genera saldo" centralizada (axioma 6). *Simplificado
      (D-014): sin `Financiador` ni `ValorSesion`; la sesión snapshotea el valor directo, no desde
      una tabla de aranceles.* UI de alta desde la ficha del paciente (`Pacientes\Show`).
- [x] ~~**Cargos** — entidad separada con doble cargo de prepaga~~ *Descartado (D-023): el doble
      cobro se resuelve con una sesión que recibe varios pagos (paciente + institución) + `origen`,
      sin entidad `Cargo`. El split de saldo se deriva de `copago_snapshot`. `ValorSesion`
      (versionado de aranceles) sigue diferido (D-014).*
- [x] **Pagos y aplicaciones** — modelo + migración de `Pago` con `sesion_id` nullable.
      *Simplificado (D-014): sin tabla `aplicaciones_pago`; parciales y agrupados se modelan como
      varios registros de `Pago`, no repartiendo uno.* UI de alta desde la ficha del paciente, con
      asociación de anticipos a una sesión existente.
- [x] **Cuenta corriente** — cálculo (`App\Services\CuentaCorriente`, D-014) + UI: saldo visible en
      el listado de pacientes y en la ficha (con detalle de sesiones/pagos). *Split (D-023):*
      `deudaPaciente()` + `pendienteInstitucion()`, con la invariante `deuda + pendiente == saldo`,
      visibles en la ficha y el tablero. Falta la estrategia de cache (decisión abierta).
- [x] **Circuito de obra social (Capa 2 — D-025; reinvertido en D-033)** — entidad `Presentacion` que
      agrupa el seguimiento temporal de la facturación de OS (facturé / presenté / cuándo vence / cuándo
      entró) + alerta de presentar fuera de fecha. *Etapa 5 de D-029 (D-033): la presentación pasó de
      agrupar **sesiones** a etiquetar **cobros institucionales** (`cobros.presentacion_id`), misma
      inversión que la factura; `monto()` = Σ de sus cobros. Falta el cobro **parcial** de OS (partir un
      bloque), diferido.* **No toca `saldo()` ni el congelamiento**: el monto
      del lote es `Σ Sesion::parteInstitucion()`, ya congelado (D-023); la invariante
      `saldo() == deudaPaciente() + pendienteInstitucion()` queda intacta. Grano
      `financiador × paciente × período` (hipótesis hasta ver la planilla). Se construye en capas:
  - [x] **2a — Plazos en el financiador.** Migración `esquema_pago` (`dias_fijos | mes_vencido`) +
        `plazo_dias` + `dia_limite_presentacion` (aplazados en D-016) + campos en el form + el
        calculador de vencimiento estimado (service puro: `dias_fijos` ancla en la presentación,
        `mes_vencido` en el período). Tests del calculador en ambos esquemas y bordes de fecha. Base
        compartida OS + IPROSS.
  - [x] **2b — Entidad `Presentacion` + link.** Migración `presentaciones` (tabla completa, grano
        `financiador × paciente × período`, `nro_factura` **sin `unique`**) + `sesiones.presentacion_id`
        nullable con `nullOnDelete` (desagrupa, no destruye la sesión) + modelo/relaciones +
        `Presentacion::monto()` derivado (`Σ parteInstitucion` de las que generan saldo) + Action
        `Presentaciones\ArmarPresentacion` (crea el lote en `pendiente_facturacion`, linkea sesiones,
        guarda contra sesión de otro paciente). Tests: agrupa bien, monto derivado, no mueve el saldo
        ni la invariante. Las fechas del circuito y las transiciones de `estado_gestion` quedan para 2c.
  - [x] **2c — Circuito de fechas + cobro (zona plata).** `pagos.presentacion_id` nullable
        (`nullOnDelete`), `Presentacion::fechaCobroEstimada()` derivada con el calculador de 2a, y la
        Action `Presentaciones\GestionarPresentacion` (vía única del circuito): `facturar` /
        `presentar` / `registrarCobro` (crea el pago `origen=financiador` a nivel lote que baja
        `pendienteInstitucion` y marca `cobrado`; monto editable → cobro parcial deja el resto
        pendiente) / `rechazar` (solo marca estado). Transiciones sin auditar (la entidad con sus
        fechas es el registro). Tests: transiciones, guardas de orden, cobro total/parcial, **invariante
        intacta**, fecha estimada en ambos esquemas. Suite **155 passed**. *La UI —armar/facturar/
        presentar/cobrar desde la ficha— queda para junior, junto con 2d.*
  - [x] **2d — Alertas y reporte** (D-026). Service `ReporteObraSocial` (solo lectura, derivado):
        agrupa lo pendiente por institución (README §11) y arma las tres alertas —"por presentar
        fuera de fecha" (pasado `dia_limite_presentacion`, estrenado acá anclado al mes siguiente),
        "por cobrar" y "vencidas sin cobrar"—. Derivaciones `Presentacion::montoCobrado()/pendiente()`
        y `CalculadorVencimiento::fechaLimitePresentacion()`. UI de reporte (`ObraSocial\Reporte`, ruta
        `obra-social`, nav "Obra social"). Suite **179 passed**.
  - [x] **2e — UI operativa del circuito** (D-027). Las pantallas que disparan `ArmarPresentacion` y
        `GestionarPresentacion`, partidas en dos hogares: **armar** el lote desde la ficha
        (`Pacientes\Show`, sección nueva + lista read-only de lotes) y **operar**
        (facturar/presentar/cobrar/rechazar) desde el reporte (`ObraSocial\Reporte`), que es
        cross-paciente. El único toque de plata (el cobro) delega en el Action ya testeado y lleva un
        test de cableado. El alcance prepaga vs solo obra social queda abierto. Suite **180 passed**.
  - [x] **2f — Reconstrucción como "presentaciones" simples (2026-07-30).** El circuito de arriba
        (2c–2e) era demasiada burocracia y se **desguazó** (reporte transversal `ReporteObraSocial` +
        su Livewire/ruta/nav, y los tests del circuito). La `Presentacion` quedó como **etiqueta
        simple** con estados `creada → presentada → cobrada / rechazada` que **hoy no mueven plata**;
        `periodo` nullable (puede cruzar meses), factura desacoplada. Se opera enteramente desde la
        ficha: armar (`ArmarPresentacion`, filtra por el financiador elegido), **editar**
        (`EditarPresentacion`) y avanzar la etiqueta (`GestionarPresentacion::cambiarEstado`).
        **Visualizador transversal** en `/presentaciones` (`Presentaciones\Index`, nav
        "Presentaciones"): listado cross-paciente de todos los lotes con buscador (paciente/
        financiador) y filtro por estado, y un "Ver más" que despliega las sesiones del lote. Solo
        lectura. *Diferido:* que *cobrada* salde los cobros (cascada), las fechas del circuito y la
        asociación con `Factura` — al unificar cables con los pagos de las sesiones.
- [x] **Facturación (satélite — D-028).** Entidad `Factura` **única para todos** (particular *y* obra
      social), fina, de seguimiento: **no toca plata, ni el saldo, ni AFIP**. Tabla `facturas`
      (`numero` sin `unique`, `fecha_emision`, `tipo`, receptor `paciente_id`/`financiador_id` como en
      D-024, `observaciones`); agrupa **sesiones** vía `sesiones.factura_id` (`nullOnDelete`, patrón de
      2b); `monto()` **derivado** de la parte del receptor (`partePaciente`/`parteInstitucion`).
      Integra con OS: se **movieron** `nro_factura`/`fecha_facturacion` de `presentaciones` a la
      factura, la presentación ganó `factura_id`, y `GestionarPresentacion::facturar()` crea la factura
      y linkea las sesiones del lote. UI: página `/facturas` (listado cross-paciente + bandeja **"por
      facturar"**) + alta desde la ficha. Tests de la parte sagrada en verde (monto por receptor,
      invariante intacta, factura no duplicada). Abierto: doble factura de prepaga (columna simple hoy,
      pivot si aparece).
- [ ] **IPROSS — vencimiento mes vencido (chico, aparte de D-025).** Fecha esperada de cobro sobre
      `deudaPaciente()` reusando el calculador de 2a (`financiador.esquema_pago = mes_vencido`). Fuera
      del circuito de presentación: la familia paga, no hay factura ni documentación (D-016/D-025).
      Clasificación revisable cuando la profesional confirme cómo funciona IPROSS en su provincia.
- [~] **Tablero y reportes** — *parcial (D-015):* tablero de cobros (`App\Services\Tablero` +
      `App\Livewire\Tablero`, reemplaza el dashboard) con cobrado/facturado del mes, me deben, a
      favor y lista de deudores. Los totales se derivan de `CuentaCorriente` (axioma 2). *Split
      (D-023):* "me deben" abierto en pacientes vs **pendiente de instituciones**. Falta: estado de
      cuenta imprimible por paciente y "pacientes desactualizados".
- [ ] **Importador de Excel/CSV** — onboarding desde planilla.
- [x] **Manual de uso (estilo B).** Página estática `/manual` (link *Ayuda* en la barra) con el
      layout `panel` real y **datos de ejemplo escritos a mano** (fichas, montos, un lote de OS),
      sin base sembrada. Diez secciones que calcan el sistema como existe (bienvenida → tablero →
      pacientes/ficha → sesiones y cobros → las cuatro modalidades → circuito de OS → facturas →
      financiadores → agenda → cómo se calcula el saldo), con capturas-maqueta que reusan los mismos
      componentes/Tailwind de las pantallas reales. Se escribió después de cerrar facturación (D-028).

## Fase 2 — Agenda

- [~] **Agenda liviana (D-017)** — vista semanal de turnos + alta single/serie. `duracion_minutos`
      en la sesión (fin derivado), `duracion_sesion_min` recordada en el paciente, Action
      `AgendarSesionesEnSerie` (materializa sesiones `programada`, no toca la plata) y validación de
      solapamiento en el borde. *Descartada la plantilla viva `turnos_recurrentes`: la repetición es
      alta por lote.* Falta: feriados/vacaciones y el enganche de recuperaciones/reprogramaciones.
- [ ] Feriados / vacaciones.
- [ ] Recuperaciones y reprogramaciones enganchadas al circuito de cobros.

## Fase 3 — SaaS

- [ ] Registro de profesionales.
- [ ] Multi-tenancy efectiva (global scope + aislamiento).
- [ ] Back-office admin (acá se decide Filament — ver D-004).
- [ ] Planes y suscripción (MercadoPago).

## Fase 4 — Extras

- [ ] Recordatorios (WhatsApp/Telegram).
- [ ] Facturación electrónica AFIP.
- [ ] Conciliación bancaria automática.
- [ ] Portal del paciente.
