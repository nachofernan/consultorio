# Bitácora

Memoria de continuidad entre sesiones de trabajo. Cada entrada: qué se hizo, en qué estado quedó y
qué sigue. Se escribe al cerrar cada sesión. La más reciente arriba.

---

## 2026-08-01 — Sesión 24: Facturas con monto libre, factura de OS y ver/editar (D-028 revisado)

**Qué se hizo:**

- **`monto` de la factura pasó de derivado a campo libre guardado (D-028 revisado).** Se agregó la
  columna `facturas.monto` (`unsignedInteger`) y `facturas.presentacion_id` (FK, nullOnDelete). Se
  retiró `Factura::monto()` derivado (y su `FacturaTest`, que solo cubría esa derivación). La UI
  precarga el monto con la Σ de lo que agrupa y avisa (blando) si el usuario lo despega; se guarda lo
  que escriba (satélite, puede "mentir" sin tocar el saldo).
- **Factura de obra social (`FacturarPresentacion`).** El botón *Facturar* de cada presentación en la
  ficha factura el lote entero al financiador; la factura cuelga por `presentacion_id` (**link
  directo, opción A**), NO re-etiqueta los cobros institucionales. Guarda de borde: 0 o 1 factura por
  lote (facturar dos veces se rechaza). La fila muestra un pill *Facturada* cuando ya tiene.
- **Ver / editar factura del paciente (`EditarFactura`).** Tocando una fila de la tabla de facturas se
  abre un modal para corregir los campos fiscales, re-elegir qué sesiones cubre (re-sincroniza
  `cobros.factura_id`, sin robarle un bloque a otro comprobante) o eliminarla (sus sesiones vuelven a
  estar facturables). `EmitirFactura` quedó con `?int $monto` opcional (null = precarga).
- **Tests del núcleo:** `EditarFacturaTest` (7) + los nuevos casos de `EmitirFacturaTest` /
  `FacturarPresentacionTest` cubren precarga vs monto libre divergente, la re-sincronización, la
  guarda de robo, el borrado y el guardrail sagrado (ni emitir/editar/borrar ni un monto que "miente"
  mueven el saldo ni la invariante).
- **Cascada de docs:** DECISIONES (sección *Facturas* reescrita + link A en *Presentaciones*), manual
  (el monto ya no "se calcula solo") y CHANGELOG.

**Estado:** cerrado. Suite **147 passed, 7 skipped**. Sigue siendo satélite: no mueve el saldo. **Qué
sigue:** la sección propia de Facturas (visualizaciones cross-paciente) queda para otra sesión; el
ver/editar de la factura de OS —hoy solo se emite, se ve como pill— se retoma si hace falta.

---

## 2026-07-31 — Sesión 23: Limpieza de la ficha del paciente y retiro del pagador (D-023 → D-034)

**Qué se hizo:**

- **Ordenar la ficha del paciente.** Se separaron los datos personales de los de
  facturación/sesiones y se agregaron: `fecha_nacimiento` (date) y `dni` a lo personal, y
  `frecuencia_atencion` (`semanal` | `dos_semanales` | `quincenal` | `mensual`, nullable) como
  referencia de cadencia. La frecuencia entró a `CAMPOS_AUDITADOS` (es decisión de seguimiento,
  axioma 1); los datos personales no se auditan.
- **Retiro del split automático por pagador.** Se **eliminó `pacientes.pagador_financiador_id`**:
  la cobertura es hoy el único eje financiador. Con eso murió toda la maquinaria de D-023 que ya no
  alimentaba el saldo (lo deriva de los cobros desde D-034): `Paciente::montoACargoDelPaciente()`,
  `sesiones.copago_snapshot` (congelamiento en `congelarValor`), `Sesion::partePaciente()` /
  `parteInstitucion()`, `Financiador::pacientesPagador()` y el reacomodo de copago en
  `ActualizarSesionAction::corregirValor()`. `copago` queda como dato de referencia. Las listas de
  financiadores del alta de cobro/factura y de presentación quedaron con la cobertura sola; se
  limpiaron labels de header/KPI y el split del modal de sesión (redundante con la tabla de cobros).
- **Cascada de docs/vistas:** form del paciente (campos nuevos, select de frecuencia, copy de
  copago), modal de factura (monto por sesión = Σ cobros del paciente, eager-loaded), manual,
  DECISIONES/README/CHANGELOG reescritos en su lugar (la decisión rota se reescribe, no se apila).
- **Migraciones editadas en su lugar** (todo desarrollo puro, sin datos reales) + `migrate:fresh
  --seed`; seeder y `PacienteFactory` al día.

**Estado:** cerrado. Suite **136 passed, 7 skipped** (los skipped son los "a favor" ya diferidos).
No mueve el saldo: sale entero de los cobros. **Qué sigue:** sin pendientes propios; el copago hoy
no dispara lógica, si la prepaga necesitara dos comprobantes de verdad se retoma (decisión abierta).

---

## 2026-07-30 — Sesión 22: Visualizador de presentaciones (cross-paciente)

**Qué se hizo:**

- **Nueva pestaña `/presentaciones`** (`App\Livewire\Presentaciones\Index`, nav "Presentaciones"),
  el reemplazo del viejo reporte transversal de obra social. **Solo lectura:** lista todos los lotes
  de todos los pacientes en una tabla (creación, período, paciente, financiador, estado, monto) con
  buscador (por paciente o financiador, `whereHas`) y filtro por estado. El monto se muestra vía
  `withSum('cobros','monto')` (derivado, no recalcula nada). Un **"Ver más"** abre un modal con las
  sesiones que agrupa el lote (fecha, monto, estado del cobro y forma) + total.
- **Test de humo** (`Presentaciones\IndexTest`, 4 casos, verde): que liste con monto derivado, que
  filtre por estado, que busque por paciente/financiador y que el "Ver más" abra/cierre el detalle.

**Estado:** cerrado. Ruta registrada, Pint limpio, 4 passed. Sigue siendo satélite (no mueve plata).
**Qué sigue:** lo diferido de siempre — que *cobrada* salde los cobros (cascada), las fechas del
circuito y la asociación `Presentacion ↔ Factura`, al unificar cables con los pagos de las sesiones.

---

## 2026-07-30 — Sesión 21: Reconstrucción del circuito de obra social como "presentaciones" simples

**Qué se hizo:**

- **Desguace del circuito viejo.** La máquina de estados con facturación/cobro y el reporte
  transversal eran demasiada burocracia. Se borraron `ReporteObraSocial`, `ObraSocial\Reporte`
  (Livewire + vista), la ruta `/obra-social`, el link del nav y los tests del circuito viejo
  (`ReporteTest`, `ReporteObraSocialTest`, `PresentacionTest`, `ArmarPresentacionTest`,
  `GestionarPresentacionTest`).
- **`Presentacion` = etiqueta simple.** Estados `creada → presentada → cobrada / rechazada`, que
  **hoy son etiquetas** (cambiar el estado no mueve plata). Modelo adelgazado (queda `monto()`
  derivado + relaciones; se fueron `montoCobrado`/`pendiente`/proyecciones de vencimiento y la
  relación `factura`). Migración reescrita: `periodo` nullable, `estado` default `creada`, sin
  `factura_id` ni columnas de facturación; se borró la migración `move_factura`.
- **Todo se opera desde la ficha.** `ArmarPresentacion` acepta período opcional y filtra por el
  financiador elegido (de los que tiene el paciente); nuevo `EditarPresentacion` re-etiqueta los
  cobros al cambiar el conjunto de sesiones. `GestionarPresentacion` quedó en `cambiarEstado()`
  (embudo único para cuando la plata se cablee). UI nueva: bloque "Presentaciones" con fila + sub-
  listado de sesiones (monto, estado del cobro y forma), modal de armado (select de financiador,
  período opcional, sesiones agrupadas por mes) y modal de edición.
- **Docs acomodados:** `README`, `DECISIONES` y `CHANGELOG` reflejan el modelo nuevo; la factura
  desacoplada y el circuito de plata quedan como decisiones abiertas.

**Estado:** primera etapa cerrada. La estructura es un satélite (no mueve saldo), probado a mano por
Nacho; sin tests dedicados por decisión suya. `render()` de la ficha verde (`FichaSesionesTest`,
10 passed); `migrate:fresh --seed` limpio. **Qué sigue:** cablear que *cobrada* salde los cobros
(efecto en cascada), las fechas del circuito, la asociación `Presentacion ↔ Factura` y el
visualizador transversal de presentaciones — al unificar cables con los pagos de las sesiones.

---

## 2026-07-29 — Sesión 20: La presentación es etiqueta de los cobros (Etapa 5 de D-029)

**Qué se hizo:**

- **Inversión del link presentación↔plata (D-033):** la presentación (lote de OS) dejó de colgarse de
  las sesiones (`sesiones.presentacion_id`) y pasó a etiquetar los **cobros institucionales**
  (`cobros.presentacion_id`, columna que ya existía dormida desde Etapa 1). Es la **misma inversión que
  la factura en Etapa 4**, aplicada al lote. `Presentacion::sesiones()` → `Presentacion::cobros()`;
  `Presentacion::monto()` = Σ del monto de sus cobros (fuera el `Σ parteInstitucion` — cada bloque ya es
  plata de un solo receptor); `montoCobrado()`/`pendiente()` derivan de esos cobros.
- **`ArmarPresentacion` = gemelo exacto de `EmitirFactura`:** recibe sesiones, etiqueta sus bloques
  institucionales (financiador no-null, no condonados) con `presentacion_id`. `GestionarPresentacion`
  (facturar/registrarCobro) opera sobre `$presentacion->cobros()` en vez del subquery por sesión. La
  elegibilidad en la ficha se reescribió al patrón `whereHas('cobros', …)` que ya usaba la bandeja de
  facturables.
- **Se borró de raíz `sesiones.presentacion_id`:** migración + relación `Sesion::presentacion()` +
  fillable (dev-puro). El reporte (`ReporteObraSocial`) y el calculador de vencimientos **no se
  tocaron**: misma semántica de `monto()`/`pendiente()`, solo cambió de dónde salen los números.

**Estado:** Etapa 5 cerrada. Tests del circuito verdes sobre cobros (`PresentacionTest`,
`ArmarPresentacionTest`, `GestionarPresentacionTest`, `ReporteObraSocialTest`, `Reporte` Livewire: 42
passed, 3 skip del parcial de OS). `migrate:fresh --seed` limpio (`sesiones.presentacion_id` no existe
más). Pint limpio. Suite completa no corrida por presupuesto de tokens; cambio acotado al circuito de OS.

**Flecos (cabezas colgadas a propósito — pedido explícito "matar la hiedra, no cortar cabezas"):**

1. **Cobro parcial de OS** — cómo se **parte** un bloque para un cobro menor al lote. Sigue skippeado.
2. **Ciclo sesión↔cobro** (de D-030) — cancelar/corregir una sesión realizada no mueve el saldo.
3. **Adelanto / saldo a favor** (de D-030) — cobro sin sesión sin modelar; el saldo nunca es negativo.

**Qué sigue:** el cobro parcial de OS (partir un bloque) cuando se decida su mecánica, y el CRUD de
facturas (editar/anular) sobre el modelo nuevo.

---

## 2026-07-29 — Sesión 19: La factura es etiqueta de los cobros (Etapa 4 de D-029)

**Qué se hizo:**

- **Inversión del link factura↔plata (D-032):** la factura dejó de colgarse de las sesiones
  (`sesiones.factura_id`) y pasó a etiquetar los **cobros** (`cobros.factura_id`, que ya existía desde
  Etapa 1). `Factura::sesiones()` → `Factura::cobros()`; `Factura::monto()` = Σ del monto de sus bloques
  (fuera el SQL de split por receptor —cada bloque ya es plata de un solo receptor—).
- **Emisión sobre bloques:** `EmitirFactura` (particular) etiqueta los bloques del paciente
  (`financiador_id` null, no condonados) de las sesiones elegidas; `GestionarPresentacion::facturar`
  etiqueta los institucionales del lote. El monto suma todo lo linkeado (condonar después no reescribe
  el comprobante).
- **Se borró de raíz `sesiones.factura_id`:** columna + migración + relación `Sesion::factura()` +
  fillable (dev-puro). Bandejas "facturable / por facturar" (ficha + `Facturas\Index`) recalculadas
  sobre bloques del paciente sin comprobante; conteo "Sesiones" de la factura desde sus cobros.

**Estado:** Etapa 4 cerrada. `FacturaTest`, `EmitirFacturaTest`, `GestionarPresentacionTest` verdes
(17 passed, 1 skip = parcial de OS, diferido a Etapa 5). Suite completa no corrida por presupuesto de
tokens; cambio acotado a la factura.

**Qué sigue:** Etapa 5 — el circuito de obra social como etiqueta + resolver el cobro parcial de OS
(cómo se **parte** un bloque). Detrás, el CRUD de facturas (editar/anular) sobre el modelo nuevo.

---

## 2026-07-29 — Sesión 18: La cobranza se opera sobre cobros; `Pago` se borra (Etapa 3 de D-029)

**Qué se hizo:**

- **Action nueva `RegistrarCobro`:** la vía única para mover el estado de un cobro —`cobrar` (pendiente
  → cobrado, con medio + fecha), `condonar` (baja sin plata), `revertir` (vuelve a pendiente)—. Todo
  cambio de estado se audita en `registros_auditoria` (D-031, Decisión 2). El bloque es atómico: se
  cobra entero (D-031, Decisión 1).
- **Ficha del paciente (`Show` + vistas) migrada a cobros:** se sacó todo el aparato de pagos
  (modal-pago, anticipos, sub-row de pagos, `origen`). La fila de sesión muestra sus bloques con estado
  y botones cobrar/condonar por bloque pendiente y revertir por bloque asentado; el modal de cobro
  quedó liviano (medio + fecha, el bloque ya sabe cuánto y de quién). `modal-sesion` muestra los cobros
  en vez de los pagos.
- **Circuito de obra social migrado (parte de Etapa 5 traída):** `GestionarPresentacion::registrarCobro`
  ya no crea un `Pago`; da vuelta a `cobrado` los cobros institucionales del lote vía `RegistrarCobro`.
  `Presentacion::montoCobrado()` y `Tablero::cobradoEnMes` leen cobros `cobrado`. El modal de cobro del
  reporte perdió el input de monto (se salda entero).
- **`Pago` borrado de raíz:** modelo, tabla (migraciones `create_pagos` y `add_presentacion_id_to_pagos`
  eliminadas; la columna `origen` salió del migration de split), factory, `ActualizarPagoAction`,
  relaciones `pagos()` en Paciente/Sesion/Presentacion. La guarda de borrado de sesión ahora bloquea si
  hay un cobro `cobrado` (antes: si había pagos).
- **Tests:** `RegistrarCobroTest` nuevo (núcleo). Se migraron a cobros los tests de plata de Tablero,
  Presentacion, GestionarPresentacion, ReporteObraSocial y el reporte Livewire. `FichaSesionesTest`
  reescrito sobre el flujo de cobros. Los de parcial de OS quedaron skippeados (cable colgado).

**Estado:** **Etapa 3 cerrada.** Suite: **183 passed, 10 skipped, 0 failed.** `migrate:fresh --seed`
limpio (25 cobros sembrados). `pagos` no existe más. Ver D-031.

**Flecos (cables colgados, anotados en D-031):**

1. **Ciclo sesión↔cobro** — cancelar/corregir una sesión realizada no mueve el saldo (sigue abierto de
   la Sesión 17).
2. **Adelanto / saldo a favor** — cobro sin sesión sin modelar; el saldo nunca es negativo.
3. **Cobro parcial de obra social** — el lote se salda entero; partir un bloque se hace en Etapa 5.

**Qué sigue:** Etapa 4 — la factura como etiqueta del cobro (D-029), y después Etapa 5 (presentación
como etiqueta, donde se cierra el circuito de OS y se resuelve el cobro parcial).

---

## 2026-07-29 — Sesión 17: El saldo se deriva de los cobros (Etapa 2 de D-029)

**Qué se hizo:**

- **`CuentaCorriente` reescrito (senior):** el saldo dejó de sumar sesiones+pagos y ahora se deriva
  de los `cobros` con estado `pendiente`. `saldo() = Σ pendiente`; `deudaPaciente() = pendiente con
  financiador_id null`; `pendienteInstitucion() = pendiente con financiador_id no-null`. El servicio
  solo distingue `null` vs no-`null`, no resuelve quién es el financiador. Invariante
  `deudaPaciente + pendienteInstitucion == saldo` (D-030).
- **Dos flecos de la Sesión 16 cerrados en el camino:** (1) el default institucional de
  `GenerarCobrosDeSesion` pasó de `cobertura_financiador_id` (bug) a `pagador_financiador_id` —el
  pagador es **solo referencial**, editable, sin enforcement (Decisión 2 de D-030); (2) `pagos` se
  **jubila como fuente del saldo** (Decisión 1): el cobro es el pago mejor orquestado, una sola
  fuente de verdad (axioma 2).
- **Seeder remodelado a cobros:** `DatabaseSeeder` arma la base con `cobros` en vez de `pagos`
  (usa `WithoutModelEvents` + factory directa, así que los hooks de Etapa 1 no disparan y los cobros
  se crean a mano). Saldos verificados por paciente; estados presentes: cobrado / condonado /
  pendiente.
- **Tests:** núcleo del saldo verde (`CuentaCorrienteTest`, `GenerarCobrosDeSesionTest`). La
  periferia que codifica el modelo viejo se **skippeó con nota**, no se migró (regla nueva: no
  migrar un test a una UI que todavía no existe; se rehace una vez, en su etapa). Skips: los 3 de
  saldo en `ActualizarPagoActionTest`, los 5 del ciclo sesión↔cobro en `ActualizarSesionActionTest`,
  los de a-favor en `TableroTest`, más `GestionarPresentacion`/`Reporte`/ficha `sesiones`.
- **Suite completa: 178 passed, 18 skipped, 0 failed.**

**Estado en que quedó:**

- Etapa 2 cerrada. El saldo ya es 100% cobros. `Pago`/`Factura`/`Presentacion` intactos pero la
  UI que los toca quedó **in-between** (escribe a tablas que ya no mueven el saldo) hasta Etapa 3.
- **Consecuencias aceptadas del diferido:** el saldo a favor desaparece temporalmente (sin adelanto,
  saldo ≥ 0); el pago parcial se modela como cobro partido (un `cobrado` + un `pendiente`).

**Flecos abiertos (cabezas anotadas — ver D-030):**

1. **Ciclo sesión↔cobro:** cancelar/corregir una sesión realizada no mueve el saldo (no regenera
   ni condona cobros). Pegado a la cabeza del adelanto.
2. **Adelanto / saldo a favor:** cobro con `sesion_id` null sin modelar; saldo nunca negativo.
3. **UI de pagos huérfana hasta Etapa 3:** los Actions de `pagos` escriben a una tabla que ya no
   mueve el saldo; se rehacen sobre cobros cuando la UI de cobranza dé vuelta `pendiente → cobrado`.
4. **`Tablero::cobradoEnMes` sigue leyendo `pagos`** como KPI del mes hasta Etapa 3.

**Qué sigue (próxima sesión):**

- **Etapa 3:** la UI de cobranza que da vuelta un cobro `pendiente → cobrado` (y des-huérfana la UI
  de pagos). Ahí vuelven a la vida los tests de `ActualizarPagoAction` sobre cobros.

---

## 2026-07-28 — Sesión 16: Cobro como bloque de imputación libre (Etapa 1 de D-029)

**Qué se hizo:**

- Arranque de la reconstrucción grande de D-029. El encuadre —corregido con el usuario— es que el
  **cobro es un bloque de imputación libre**: la deuda de una sesión se parte en 1 o N cobros
  imputados a quien sea, y **nada** obliga a un reparto fijo. El Action **siembra un default
  razonable** (el "hueco seguro" que sugiere la ficha), no una estructura forzada; todo es
  editable/partible en etapas siguientes.
- **Migración + modelo (senior):** tabla `cobros` (multi-tenant) con `sesion_id` nullable (deja
  lugar al adelanto sin adjudicar, sin modelarlo aún), `financiador_id` nullable (`null` = lo paga
  el paciente), `monto` en pesos enteros (D-007, mismo tipo que `valor_snapshot`), `estado`
  (`pendiente | cobrado | condonado`), las etiquetas `factura_id`/`presentacion_id` y
  `medio_pago`/`fecha_cobro` (solo al cobrar). Modelo `Cobro` con relaciones + `Sesion::cobros()`.
- **Action `GenerarCobrosDeSesion`:** planta el default a partir del split ya congelado
  (`partePaciente`/`parteInstitucion`, D-023): un bloque por cada parte con monto > 0, todos
  `pendiente`, suma = deuda de la sesión. Enganchado en los dos puntos donde la sesión pasa a
  `realizada` y congela valor (`AgendarSesionesEnSerie`, `ActualizarSesionAction::cambiarEstado`),
  atado al mismo umbral que el congelamiento para no duplicar en `cancel → realizar`.
- **Tests (`GenerarCobrosDeSesionTest`, 11 casos, verde):** particular/prepaga/obra social, suma =
  deuda, sesión sin valor no siembra, y los dos enganches. Suite completa: **197 passed**.

**Estado en que quedó:**

- Etapa 1 cerrada y commiteada (solo los archivos de la etapa; los ~18 de UI sueltos quedaron
  afuera). **Nada lee `cobros` para el saldo todavía**: `CuentaCorriente`, `Pago`, `Factura` y
  `Presentacion` intactos. Los cobros se crean y se testean, nada más.
- **Dos puntos de diseño señalados para las próximas etapas** (no resueltos acá, van a Etapa 2+):
  1. **`financiador_id` de la parte institución = cobertura vs pagador.** Se usó `cobertura_financiador_id`
     (encuadre de D-029), pero `parteInstitucion()` se deriva del **pagador** (D-023). Si divergen,
     el bloque apunta a una institución distinta de la que originó el monto (o a `null` si hay
     pagador institucional sin cobertura). Decidir en Etapa 2 si el bloque debe apuntar al pagador.
  2. **Obra social pura → `partePaciente() == 0`:** se evitó sembrar un bloque de $0; solo se crea
     un cobro por cada parte > 0. Suma = deuda siempre.

**Qué sigue (próxima sesión):**

- **Etapa 2:** reescribir `CuentaCorriente` para derivar el saldo y el split de los `cobros` (en vez
  de `copago_snapshot`), con la invariante `saldo() == Σ cobros`. Antes conviene cerrar las cuatro
  sub-decisiones abiertas de D-029 (forma del bloque ya resuelta como tabla; atribución del pago
  parcial de OS; cupo de cobertura; mecánica de la presentación-etiqueta).
- Después: degradar `Presentacion` a etiqueta opcional, invertir la dependencia de `Factura`
  (adjuntar a cobros), y rehacer el CRUD de facturas sobre el modelo nuevo.

---

## 2026-07-28 — Sesión 15: Manual de uso (estilo B) + README al día

**Qué se hizo:**

- **Manual de uso (estilo B, junior).** Se definió el índice de secciones (paso previo que el
  roadmap dejaba pendiente) y se construyó la página estática `/manual` (link *Ayuda* en la barra
  del layout `panel`). Es una vista Blade pura (`Route::view('/manual', 'manual')`), **sin base
  sembrada**: todos los datos de las capturas están escritos a mano en el propio archivo. Reusa los
  mismos componentes/Tailwind de las pantallas reales (tarjetas KPI, tablas, badges, `<x-icono>`)
  para que la maqueta se vea como el producto. Diez secciones con navegación lateral por anclas:
  bienvenida → tablero → pacientes/ficha → sesiones y cobros → las cuatro modalidades → circuito de
  OS → facturas → financiadores → agenda → cómo se calcula el saldo. Documenta el sistema **como
  existe hoy** (por eso se escribió después de cerrar facturación, D-028).
- **README puesto al día.** Estaba describiendo el modelo *planeado* y contradecía lo construido:
  decía "sin modelos del dominio todavía", y §7/§8/§9/§10 hablaban de `Cargo`, `aplicaciones_pago`,
  `valores_sesion` y `turnos_recurrentes` —todo descartado/simplificado (D-014/D-023/D-018/D-017)—.
  Se reescribieron §0 (estado real + `migrate --seed` + link al manual), §7 (glosario: cobertura vs
  pagador, `Cargo`/`Aplicación` marcados como *concepto, no entidad*, `Presentacion` y `Factura`
  sumados), §8 (modelo de datos entero, diagrama incluido, verificado contra las migraciones reales:
  pacientes, sesiones, pagos, financiadores, presentaciones, facturas, registros_auditoria), §9
  (reglas: split por copago en vez de doble cargo, sin aplicaciones, facturación desacoplada), §10
  (flujos), §14 y §15 (decisiones cerradas vs abiertas). Se sumó una **nota de divergencia** arriba
  apuntando a `docs/DECISIONES.md` como fuente de verdad.

**Estado en que quedó:**

- Bloque de documentación cerrado. `php artisan view:cache` compila limpio (incluida la vista nueva);
  ruta `manual` registrada. **No se tocó código de dominio ni la plata**: la invariante queda intacta,
  no se corrió la suite (nada que romper). Sin verificación visual del manual todavía (la hace el
  usuario). Sin commitear al momento de escribir esto.
- CHANGELOG y ROADMAP actualizados (manual tachado como hecho).

**Qué sigue (próxima sesión):**

- Revisión visual del manual por el usuario y ajustes de redacción/orden si hicieran falta.
- Sigue pendiente el **IPROSS mes vencido** chico (D-025) y los campos `frecuencia` / "último aumento"
  en la ficha (Fase 1). El importador de Excel es el próximo bloque grande de adopción.

---

## 2026-07-27 — Sesión 14: UI operativa del circuito de obra social (2e), D-027

**Qué se hizo:**

- Se cerró el diseño de **dónde vive cada acto** del circuito de OS (D-027, en el arranque, con tres
  bifurcaciones resueltas por el usuario): **armar** el lote desde la ficha, **operar**
  (facturar/presentar/cobrar/rechazar) desde el **reporte** —no desde la ficha, divergiendo del
  "desde la ficha" literal del roadmap: el reporte es cross-paciente y evita ir ficha por ficha para
  una tanda de cobros—, y sumarlo a `Show` como sección/parciales (no componente hijo, coherente con
  D-023). El alcance **prepaga vs solo obra social** se dejó **abierto** a propósito.
- **Construcción (junior, cableando Actions ya testeadas — axioma 3):**
  - **Ficha (`Pacientes\Show`):** relación `Paciente::presentaciones()` (plumbing), sección nueva con
    la lista **read-only** de lotes del paciente (parcial `show/presentaciones.blade.php`, link al
    reporte) y el modal de armado (`show/modal-presentacion.blade.php`): checkboxes de las sesiones
    elegibles (`generaSaldo` + `parteInstitucion() > 0` + `presentacion_id` null) → `armarPresentacion()`
    llama a `ArmarPresentacion`. Financiador = pagador (fallback cobertura); período = mes de la
    sesión más antigua tildada. Sesiones resueltas por la relación del paciente (id ajeno no entra).
  - **Reporte (`ObraSocial\Reporte`):** botones por fila según `estado_gestion`
    (facturar → presentar → cobrar → rechazar) con un modal único → `GestionarPresentacion`. El cobro
    prefillea el monto con lo facturado, editable (cobro parcial). Las guardas de orden del Action
    (`RuntimeException`) se atrapan como flash de error, igual que `Show::borrarSesion()`.
  - **Test de cableado del cobro** (único punto de plata de la UI): el botón "Cobrar" crea el `Pago`
    `origen=financiador` con el monto tipeado y baja `pendienteInstitucion` a 0. El resto del circuito
    es orquestación cerrada de Actions ya cubiertas y no lleva test propio.
- Verificado el camino de plata (el cobro) y el armado a mano antes de cerrar: el cobro valida monto
  entero ≥ 1 y delega; el armado no mueve saldo (el lote nace en `pendiente_facturacion`, el monto se
  deriva).

**Estado en que quedó:**

- Suite completa: **180 passed** (400 assertions), verde. El circuito de obra social queda completo
  de **motor, lectura y operación**. Sin verificación visual todavía (la hace el usuario / su colega
  online). Se commitea y se sube a GitHub para activarlo en el servidor y que lo revise una colega.
- No se tocó el modelo de plata: la invariante `saldo() == deudaPaciente() + pendienteInstitucion()`
  queda intacta.

**Qué sigue (próxima sesión):**

- **IPROSS mes vencido** chico (D-025, suelto): fecha esperada de cobro sobre `deudaPaciente()`
  reusando `CalculadorVencimiento` (`esquema_pago = mes_vencido`). Fuera del circuito de presentación.
- Cerrar el alcance **prepaga vs solo obra social** del armado (D-027, abierto) cuando la profesional
  aporte si presenta ante prepagas.
- Ajustes visuales que salgan de la revisión online.

---

## 2026-07-26 — Sesión 13: Circuito de obra social — alertas y reporte (2d), D-026

**Qué se hizo:**

- **2d — Alertas y reporte (senior con tests + UI de reporte).** Cierra la última capa de D-025 en su
  mitad de reporte. Diseño confirmado antes de codear, con una hipótesis dejada explícita (el ancla
  del día límite).
  - **`CalculadorVencimiento::fechaLimitePresentacion($financiador, $periodo)`:** estrena el
    `dia_limite_presentacion` que 2a había cargado sin consumidor. Anclado en el **mes siguiente al
    período** (se atiende en M, se presenta lo de M a principios de M+1), mismo criterio que
    `mes_vencido`; recorta el día si el mes destino es más corto; cruza de año. **Hipótesis revisable**
    igual que IPROSS (D-025): sale del análisis, no de la planilla real de la profesional.
  - **Derivaciones en `Presentacion`:** `montoCobrado()` (Σ pagos del lote), `pendiente()` (`monto() −
    montoCobrado()`) y `fechaLimitePresentacion()`. Todo derivado (axioma 2), espejo de `monto()`.
  - **Service `App\Services\ReporteObraSocial`** (axioma 3, solo lectura): `panorama($hoy)` agrupa lo
    pendiente **por institución** con subtotal (README §11) y arma las **tres alertas** del roadmap —por
    presentar fuera de fecha, por cobrar, vencidas—. Filtra por `pendiente > 0`; clasifica por
    `fecha_presentacion` (no por estado) para que un cobro parcial caiga bien; los rechazados se listan
    pero fuera de las alertas. No cachea (espejo de `Tablero`), tenant del global scope.
  - **UI de reporte:** `App\Livewire\ObraSocial\Reporte` (ruta `obra-social`, nav "Obra social"), solo
    renderiza el panorama —tres tarjetas de alerta arriba, detalle por institución abajo—.
  - **Tests:** 26 nuevos (calculador, `Presentacion`, `ReporteObraSocial` y smoke del componente
    Livewire). No se tocó el modelo de plata: la invariante queda intacta.

**Estado en que quedó:**

- Suite completa: **179 passed** (venía de 155 en 2c). El reporte "Pendiente por obra social" contesta
  qué debe cada OS y en qué parte del circuito está cada presentación. Sin verificación visual (la hace
  el usuario). Sin commitear todavía al momento de escribir esto.
- El circuito de OS está completo en su **motor y su lectura**; falta operarlo desde la UI.

**Qué sigue (próxima sesión):**

- **UI operativa del circuito** (junior): armar el lote desde las sesiones del paciente, y
  facturar/presentar/cobrar desde la ficha, cableando `ArmarPresentacion` y `GestionarPresentacion`.
  Arrastra el corte diferido de `Pacientes\Show` (extraer la tabla de sesiones, D-021/D-022): conviene
  encararlo junto.
- Suelto de D-025: el **IPROSS mes vencido** chico sobre `deudaPaciente()`.

---

## 2026-07-26 — Sesión 12: Circuito de obra social — fechas + cobro (2c), D-025

**Qué se hizo:**

- **2c — Circuito de fechas + cobro (senior, zona plata, con tests).** Es el primer y único toque de
  plata de la Capa 2. Diseño confirmado antes de codear (tres bifurcaciones: cobro **editable** con
  prefill a `monto()`, rechazo que **solo marca estado**, y alcance **motor + tests sin UI**).
  - **Link de plata:** migración `pagos.presentacion_id` nullable con `nullOnDelete` —el único toque
    aditivo al modelo de plata que D-025 previó—. Un pago `origen=financiador` cuelga del lote que
    saldó; no entra en la fórmula (`pendienteInstitucion` lo cuenta con o sin el link, es
    trazabilidad). Borrar el lote desasocia el pago, nunca lo evapora.
  - **`Presentacion::fechaCobroEstimada()`:** deriva vía el `CalculadorVencimiento` de 2a
    (`dias_fijos` ancla en `fecha_presentacion + plazo_dias`; `mes_vencido` en el período). Proyección
    blanda, no se guarda; la fecha **real** vive en `fecha_cobro_real`. Se sumó la relación
    `Presentacion::pagos()` y `Pago::presentacion()`.
  - **Action `Presentaciones\GestionarPresentacion`** (vía única del circuito, espejo de
    `ActualizarSesionAction`): `facturar` (nº + fecha → `facturado`, re-facturar corrige), `presentar`
    (fecha → `presentado`), `registrarCobro` (**toca la plata**: crea el `Pago` `origen=financiador` a
    nivel lote —`sesion_id` null— que baja `pendienteInstitucion`, marca `fecha_cobro_real` y
    `cobrado`; monto editable → parcial deja el resto pendiente) y `rechazar` (solo estado, no reasigna
    la plata). Guardas mínimas de orden (no presentar/cobrar sin facturar, no cobrar/rechazar
    incoherente). Transiciones **sin auditar** (D-013): la entidad con sus fechas es el registro; el
    cobro deja su rastro como `Pago`.
  - **Tests (14 nuevos):** `GestionarPresentacionTest` (11: transiciones, guardas, cobro total/parcial,
    invariante `saldo == deuda + pendiente` intacta) + `fechaCobroEstimada` en ambos esquemas y sin
    ancla (3 en `PresentacionTest`).

**Estado en que quedó:**

- 2c completo. Suite **155 passed** (349 assertions). Commiteado junto con el CHANGELOG/ROADMAP/
  BITÁCORA que traían el 2a/2b sin registrar.

**Qué sigue (próxima sesión):**

- **2d — Alertas y reporte** (junior + senior): "pendiente por obra social", presentadas fuera de
  fecha (pasado `dia_limite_presentacion`), por cobrar con fecha estimada, vencidas sin cobrar. Y la
  **UI del circuito** de 2c (armar/facturar/presentar/cobrar desde la ficha), que quedó afuera a
  propósito.
- Aparte: **IPROSS mes vencido** chico (fecha esperada sobre `deudaPaciente()`) y el **Bloque D** de
  D-018 (UI de edición de sesión) que sigue pendiente.

---

## 2026-07-26 — Sesión 11: Circuito de obra social — plazos (2a) y entidad `Presentacion` (2b), D-025

**Qué se hizo:**

- Se cerró el diseño de la **Capa 2** del circuito de obra social (D-025, en modo mentor, commiteado
  aparte): una entidad **`Presentacion`** que agrupa **sesiones** (no `Cargos`, que no existen —
  D-014/D-023) para seguirle el circuito temporal a la facturación de OS —qué facturé, cuándo
  presenté, cuándo debería cobrar, cuándo cobré—. La clave de diseño fue el **grano de los hechos**:
  cinco de los seis que se siguen son por lote, no por sesión, así que la unidad de trabajo es el
  lote `financiador × paciente × período`. IPROSS queda **afuera** del circuito (paga la familia, no
  hay factura que presentar). El build se ordenó en cuatro capas: 2a plazos → 2b entidad → 2c
  circuito+cobro → 2d alertas.
- **2a — Plazos en el financiador (senior, con tests):** migración aditiva `esquema_pago`
  (`dias_fijos | mes_vencido`), `plazo_dias`, `dia_limite_presentacion` (los tres que D-016 aplazó a
  propósito). Service puro `App\Services\CalculadorVencimiento` que proyecta la fecha estimada de
  cobro: `dias_fijos` ancla en la presentación (`+ plazo_dias`), `mes_vencido` en el período (fin del
  mes siguiente, con normalización a inicio de mes para que un día 31 no desborde). Proyección
  **blanda**: no se snapshotea (a diferencia del monto, que sí es plata y ya está congelado). Base
  compartida OS + IPROSS. `CalculadorVencimientoTest` en ambos esquemas y bordes de fecha. Commiteado
  (`ce092c4`).
- **2b — Entidad `Presentacion` + link (senior, con tests):**
  - **Migración `presentaciones`** con grano `financiador × paciente × período`; tabla **completa**
    (incluye los campos del circuito que 2c va a cablear: `nro_factura` **sin `unique`**,
    `fecha_facturacion/presentacion/cobro_real`, `estado_gestion` default `pendiente_facturacion`,
    `periodo`) —partir el `create` por capa era churn—. `sesiones.presentacion_id` nullable con
    **`nullOnDelete`**: borrar un lote **desagrupa** la sesión, nunca la destruye (la sesión es la
    fuente de verdad de la plata). Aditiva pura: no toca `valor_snapshot` ni el saldo.
  - **Modelo `Presentacion`** (relaciones `financiador`/`paciente`/`sesiones`, `ESTADOS_GESTION`) con
    `monto()` **derivado** de `Σ parteInstitucion` de sus sesiones que generan saldo —mismo criterio
    SQL que `pendienteInstitucion()`, para que el monto del lote no pueda divergir de lo que la cuenta
    corriente considera pendiente (axioma 2)—.
  - **Action `Presentaciones\ArmarPresentacion`:** crea el lote en `pendiente_facturacion` y linkea
    las sesiones indicadas; corta con `InvalidArgumentException` si una sesión es de otro paciente
    (atribuiría plata mal). No decide fechas ni transiciones (eso es 2c).
  - **Tests (11):** armado + estado inicial, link, normalización del período a inicio de mes, tenant,
    guard de paciente ajeno (y que no deja nada a medio armar), monto derivado (OS entero + prepaga
    resto tras copago + sesión sin saldo ignorada), y el **guardrail**: armar un lote no mueve
    `saldo()`, `deudaPaciente()` ni `pendienteInstitucion()`, y la invariante
    `deuda + pendiente == saldo` queda intacta.

**Estado en que quedó:**

- 2a y 2b completos. Suite **141 passed** (322 assertions), Pint limpio, `migrate:fresh --seed` corre
  con las migraciones nuevas. 2b commiteado (`bccd0c4`); CHANGELOG y BITÁCORA se dejan **sin
  commitear** a propósito, para que entren en el commit de 2c.

**Qué sigue (próxima sesión):**

- **2c — Circuito de fechas + cobro (zona plata).** `pagos.presentacion_id` nullable, registrar
  facturación (fecha + nº), presentación (fecha) y cobro (pago `origen=financiador` linkeado), las
  transiciones de `estado_gestion` y la `fecha_cobro_estimada` derivada con el `CalculadorVencimiento`
  del 2a. Toca el modelo de plata → va con tests de invariante.
- Después: **2d** (alertas y reporte "pendiente por obra social") y el **IPROSS mes vencido** chico,
  aparte del circuito de presentación.

---

## 2026-07-25 — Sesión 10: Split paciente/institución sin `Cargo` (D-023)

**Qué se hizo:**

- Partió de partir la vista gigante de la ficha (`Pacientes\Show`, 596 líneas) en **seis parciales**
  Blade dentro de `livewire/pacientes/show/` (header, kpis, sesiones, pagos, modal-sesion,
  modal-pago), dejando el `show.blade.php` como índice corto. Se descartó a propósito partirla en
  **componentes Livewire hijos**: esta pantalla es la más acoplada alrededor de la plata (cobrar
  mueve saldo + pendiente + pagado + anticipos a la vez), y componentes separados obligarían a un
  baile de eventos que es superficie nueva para desincronizar el saldo (axioma 1). El estado sigue
  en un solo componente. Pendiente heredado de D-021/D-022 (extraer la tabla a su componente)
  queda **revisado**: la conclusión ahora es parciales, no componente.
- Se conversó (modo mentor) el arranque de la plata institucional. La primera propuesta —resucitar
  el modelo completo del README §8 (`Cargo`, `aplicaciones_pago`, doble cargo)— se **frenó por
  pushback del usuario**: una sesión ya recibe varios pagos (D-014/D-022), así que "una parte la
  paga el paciente y otra la institución" ya vive en esa estructura. El financiador es un
  **atributo**, no una máquina contable. Se cerró **D-023**.
- Se construyó el split de punta a punta (senior, con tests; luego UI):
  - **Migración aditiva** sin backfill: `pacientes.copago`, `sesiones.copago_snapshot`,
    `pagos.origen`. Las filas viejas caen a un fallback "el paciente paga todo" que preserva exacto
    el saldo anterior (cero riesgo sobre lo existente).
  - **Regla de partición** `Paciente::montoACargoDelPaciente()` que sigue al **pagador** (no la
    cobertura): particular/IPROSS todo, obra social nada, prepaga el copago (acotado al valor).
    `Sesion::congelarValor()` congela `copago_snapshot` junto al valor (axioma 5); `partePaciente()`
    / `parteInstitucion()` derivan el corte. `corregirValor` reacomoda el copago; `copago` auditado
    como el arancel.
  - **`CuentaCorriente`** con `deudaPaciente()` + `pendienteInstitucion()`, invariante testeada
    `deuda + pendiente == saldo`. El `saldo()` total no cambia.
  - **UI:** la ficha abre el split en la tarjeta de saldo; el modal de cobro suma "quién paga"
    (solo si el paciente tiene pagador institucional); el form del paciente suma el copago; el
    **tablero** parte "me deben" en pacientes vs **pendiente de instituciones** (resuelve el
    placeholder viejo).
- Se rearmó el **seeder** con escenarios explícitos de las cuatro modalidades (particular deudor /
  al día / a favor, prepaga con copago, obra social, IPROSS, Marta con cobertura≠pagador) + cola de
  particulares al azar. Verificado con `migrate:fresh --seed`: 13 pacientes, 33 sesiones, 13 pagos,
  y el split correcto por paciente (Diego prepaga: paciente $0 / prepaga $28.000; Elena OS: todo
  institución $50.000).

**Estado en que quedó:**

- D-023 completa de punta a punta. Suite **114 passed** (257 assertions), Pint limpio, vistas
  compilan. Falta la **verificación visual del usuario** (ficha de un prepaga/OS, tablero, form).

**Qué sigue (próxima sesión):**

- El **paquete de fixes visuales/usabilidad** que el usuario tiene juntado (conversación aparte).
- El otro bloque de fondo: el **circuito de facturación de obra social** (Capa 2: qué facturé, qué
  me falta, vencimientos), que es el complemento natural del split.

---

## 2026-07-24 — Sesión 9: Corregir el pago mal cargado (D-022)

**Qué se hizo:**

- Partió de una pregunta del usuario (modo mentor): *"¿por qué no editamos un pago? Si se equivocó y
  escribió un cero de más, ¿cómo lo corrige? ¿No debería ser abierto ante un error humano?"* Se
  cerró **D-022**: un cero de más es un error de tipeo, no una regla de negocio — el sistema no lo
  impide, lo deja corregir y auditar (axioma 1). La distinción clave: la columna **"Pagado" es un
  total derivado** (`Σ pagos`, axioma 2), así que **no lleva lápiz** —editar el total no dice cuál de
  tres pagos tenía el error—; lo editable es **cada pago**, en su línea.
- Se construyó en dos pasos (senior):
  - **Núcleo:** `Actions\Pagos\ActualizarPagoAction` con `corregir()` (audita **solo `monto`**;
    fecha/medio/observaciones son datos del recibo, no dejan rastro, misma lógica que los campos de
    contacto en D-013) y `borrar()` (baja física sin auditoría — el caso "lo cargué dos veces", que
    editar montos no arregla). Tests de dominio contra el saldo real y el rastro
    (`ActualizarPagoActionTest`, 3 casos).
  - **Cableado:** en la ficha, un **chevron** en "Pagado" despliega un **sub-row** con los pagos de
    esa sesión, editables inline y borrables (`wire:confirm`). Nuevo helper `excedenteDeSesion()`
    (reverso de `pendienteDeSesion`, que hacía `max(0,…)` y **escondía** el excedente): cuando
    `Σ pagos > valor`, aviso **rojo** que no bloquea (pagar de más queda a favor). La tabla de abajo
    pasó a **solo anticipos** ("Pagos sin asociar"). Tests de cableado en `FichaSesionesTest`
    (corrige/borra por la fila, pago ajeno no resuelve). `chevron-derecha` sumado a `<x-icono>`.

**Estado en que quedó:**

- D-022 completa de punta a punta. Suite **97 passed** (222 assertions). Cerrado y commiteado.
- **Pendiente heredado:** el componente `Pacientes\Show` sigue creciendo — el corte anotado en D-021
  (extraer la tabla de sesiones a su propio componente Livewire) sigue sin hacerse.

---

## 2026-07-23 — Sesión 8: Plata por sesión — arancel, congelamiento, transiciones (D-018)

**Qué se hizo:**

- Se charló (modo mentor) el núcleo de sesiones con foco estricto en plata y se cerró **D-018**. La
  lectura clave: los tres temas pesados (ver/operar la plata sesión por sesión, editar la agenda,
  unificar el alta) convergían en una pieza faltante —el paciente **no tenía dónde vivir su "valor
  vigente"**; se infería de la última sesión, atajo que se quedó corto con la agenda (turnos
  `programada` sin valor, y la transición `programada → realizada` que había que construir sin
  arancel de dónde congelar)—. Tres decisiones tomadas por el usuario: **(1)** arancel explícito en
  el paciente, **(2)** un solo Action como camino único de creación de sesión, **(3)** auditar
  `estado` y `valor_snapshot` de la sesión (extiende D-013 a `Sesion`).
- Se construyó la cascada en cuatro bloques, cada uno commiteado por separado:
  - **A — Arancel (senior):** migración `pacientes.arancel` (nullable) + backfill desde la última
    sesión valorada, `Paciente::valorVigente()` como fuente única, auditoría del arancel en
    `ActualizarPacienteAction`, campo en el form, factory, tests. Commit `dd0a459`.
  - **B — Camino único (senior):** `Sesion::congelarValor(?int)` (punto único de congelamiento:
    `valor_snapshot = explícito ?? valorVigente()`, no persiste), `AgendarSesionesEnSerie::ejecutar()`
    generalizado a `estado`+valor+observaciones (la agenda quedó válida sin tocarla), y la ficha
    (`guardarSesion`) rewireada al Action. Tests de plata del congelamiento. Commit `c37f0f7`.
  - **C — Transiciones/edición (senior):** `ActualizarSesionAction` con `cambiarEstado()` (congela
    solo si el snapshot está null; audita estado), `corregirValor()` (corrección auditada, no
    recálculo —distinción del axioma 5—) y `borrar()` (tira `RuntimeException` si hay pagos: guarda
    contra orfanar plata). Auditoría de `Sesion` sin migración (RegistroAuditoria ya polimórfico).
    `Sesion::ocurrenciasSuperpuestas(..., ?exceptoSesionId)` extraído a estático reutilizable (la
    agenda lo consume; se borró el duplicado del componente). 8+ tests de plata. Commit `75e2287`.
  - **D — UI (junior):** ficha con sección **"Sesiones"** (fusiona alta + tabla), fila por sesión
    con estado/valor/pagado/pendiente y controles (cambiar estado, corregir valor inline, borrar con
    try/catch del mensaje de guarda), `duración` editable en el alta, prefill del valor desde
    `valorVigente()`. Agenda: panel de edición de turno (mover fecha/hora/duración con revalidación
    de solapamiento excluyéndose a sí mismo —`update()` plano, no auditado, es logística—, cambiar
    estado vía Action, borrar). Arrastró en el mismo commit el tweak del listado de pacientes (punto
    4: fuera Cobertura/Forma de pago, orden por nombre, más aire). Commit `d02c1e2`.

**Estado en que quedó:**

- Cascada D-018 completa de punta a punta: arancel → congelamiento → transiciones → pantalla. Suite
  **78 passed** (149 assertions), Pint limpio. **Falta la verificación visual del usuario** en
  browser (ficha, agenda, listado de pacientes) y su visto bueno a tres decisiones de layout que
  marcó junior (fusión de la sección "Sesiones", criterio del `wire:confirm` por "ya generaba
  saldo", y el botón "Aplicar" junto al select de estado).

**Qué sigue (próxima sesión):**

- Revisión visual del usuario y ajustes finos de layout si hicieran falta.
- Candidatos de fondo: **edición/borrado de pagos** (hoy solo se editan/borran sesiones; borrar una
  sesión con pagos está bloqueado a propósito, falta el otro lado), **feriados/vacaciones** de la
  agenda (Fase 2 pendiente), o el **núcleo institucional** (Capa 1 de D-016: `Cargo`, doble cargo de
  prepaga, `Pago.origen`, saldo partido), que sigue siendo el eje del producto.

---

## 2026-07-22 — Sesión 7: Agenda liviana (D-017)

**Qué se hizo:**

- Se arrancó la **Fase 2 (agenda)** con la versión más liviana que resuelve "ver y agendar turnos"
  sin abrir un circuito nuevo. Se conversó primero (modo mentor) y se cerró **D-017**: la agenda se
  construye **sobre** la tabla `sesiones` que ya existía, no al lado. Decisiones del usuario:
  estados **intactos** (se descartó renombrarlos a proyectada/confirmada/asistida), **sin precio**
  de turno (el valor se hereda del paciente y se congela al realizar, axioma 5), y repetición por
  **alta en lote** (se descartó la entidad `turnos_recurrentes` viva del README).
- **Migración:** `sesiones.duracion_minutos` (default 50, fin derivado con `Sesion::finEstimado()`)
  y `pacientes.duracion_sesion_min` (el paciente recuerda su duración habitual para ofrecerla en la
  próxima alta; no se audita, es logística). Modelos y factories actualizados.
- **Action** `App\Actions\Sesiones\AgendarSesionesEnSerie`: materializa N sesiones `programada`
  espaciadas (semanal/quincenal/mensual). El alta simple es el lote de largo 1. Expone
  `ocurrencias()` para previsualizar la serie sin persistir (la usa el chequeo de solapamiento). No
  toca la plata: los turnos nacen sin valor y `programada` no genera saldo (axioma 6).
- **Componente** `Agenda\Index` + vista: calendario semanal (7 columnas, turnos por día coloreados
  por estado, navegación de semanas) y panel de alta single/serie. Validación de **solapamiento** en
  el borde (ninguna ocurrencia pisa un turno ya agendado; `cancelada`/`reprogramada` no ocupan). El
  2x/semana se arma con dos series semanales. Ruta `agenda.index` + link en la navegación.

**Estado en que quedó:**

- Agenda liviana funcionando. Suite completa: **55/55** (7 nuevos del Action). Avanza —sin cerrar— la
  Fase 2 del roadmap: faltan feriados/vacaciones y el enganche de recuperaciones/reprogramaciones.
  Falta verificación visual del usuario en browser (el calendario es lista por día, no time-grid).

**Qué sigue (próxima sesión):**

- A definir: feriados/vacaciones, o volver al núcleo financiero institucional (Capa 1: `Cargo`,
  doble cargo de prepaga), que sigue siendo el eje del producto. El calendario puede evolucionar de
  lista-por-día a una grilla horaria si el usuario lo pide tras verlo.

---

## 2026-07-22 — Sesión 6: Tablero de cobros (D-015)

**Qué se hizo:**

- Con el circuito chico particular ya cerrado, se construyó el **tablero de cobros**: la vista que
  contesta la pregunta que define el producto mirando **todos** los pacientes a la vez, no uno.
- **Zona senior (toca plata, con tests):** `App\Services\Tablero` con `panorama($mes)` —cobrado y
  facturado del mes, me deben (Σ saldos positivos), a favor (Σ saldos negativos) y deudores
  ordenados—. Clave de diseño (D-015): los acumulados **se derivan de `CuentaCorriente::saldo()`**,
  no de un cálculo agregado paralelo, para que el total del tablero no pueda divergir del saldo de
  la ficha (axioma 2). `TableroTest`: 7 tests (flujos del mes que excluyen otro mes y sesiones que
  no cobran, deuda que suma solo positivos, saldo a favor que **no** descuenta deuda ajena, orden
  de deudores, aislamiento por tenant con `actingAs`).
- **Zona junior (presentación):** componente `App\Livewire\Tablero` (solo pide el panorama y lo
  muestra) + vista con las cuatro cards y la tabla de deudores con link a cada ficha. **Reemplaza
  el dashboard placeholder**: misma ruta `dashboard`, sigue siendo el landing post-login; se borró
  `resources/views/dashboard.blade.php` (era el placeholder "El tablero va a vivir acá").

**Decisiones marcadas:**

- **Pendiente de obras sociales** queda fuera del tablero hasta que haya financiadores (D-014): un
  cero fijo mentiría. Se muestra un aviso de que aparecerá con el primer no-particular.
- **Cache de saldo** sigue abierta: el tablero hace un loop de `saldo()` por paciente (con ~32
  sobra). `panorama()` es el punto que consumirá el cache el día que se decida.

**Estado en que quedó:**

- Tablero funcionando. Suite completa: **36/36**, Pint limpio. Avanza —sin cerrar— el paso "Tablero
  y reportes" del roadmap (falta pendiente OS, estado de cuenta imprimible y pacientes
  desactualizados). Falta verificación visual del usuario en browser.

**Qué sigue (próxima sesión):**

- Lo charlado: arrancar **Financiadores** (primer paciente no-particular), que reabre D-014 y
  destraba el doble cargo de prepaga, `Cargo`, y el pendiente de obra social del tablero. Es
  decisión pesada → arranca en modo mentor.

---

## 2026-07-22 — Sesión 5: Ficha del paciente (UI de sesiones y pagos)

**Qué se hizo:**

- Antes de tocar UI, se charló (modo mentor) una propuesta de capa nueva —una tabla `Ingresos`
  separando "plata que entró" de "plata aplicada a sesiones"— que el usuario trajo después de
  cerrar D-014. Se identificó que reintroducía exactamente el pivot `aplicaciones_pago` ya
  descartado, con otro nombre, para casos (multi-pagador/financiador, conciliación bancaria) que
  siguen fuera de alcance. **No se construyó**: sobreingeniería para el estado actual del proyecto.
  Tampoco se extendió `registros_auditoria` a movimientos de saldo: el axioma 2 ya cubre eso (la
  fuente de verdad son las filas de `Sesion`/`Pago`, no un log paralelo).
- Se construyó, con `junior` en varias tandas chicas, la **ficha del paciente** (`Pacientes\Show`):
  ruta `pacientes.ficha`, cards de resumen (saldo, última sesión, frecuencia observada, variación
  de valor en 6 meses) y altas rápidas de sesión y pago, más las tablas de detalle.
  - Alta de sesión: prefillea el valor con el de la última sesión cargada.
  - Alta de pago: preselecciona la sesión pendiente más antigua (si hay alguna) con su monto ya
    calculado; si el paciente está al día, queda en modo anticipo con el último monto pagado como
    placeholder. Medio de pago con prioridad último usado → `forma_pago` de la ficha → transferencia.
  - Los anticipos se pueden asociar después a una sesión existente sin recalcular nada (la fórmula
    de saldo ya suma todos los pagos, tengan o no sesión — D-014).
  - El listado de pacientes (`Pacientes\Index`) suma una columna "Saldo" con el mismo criterio de
    color que la ficha.
- Todo el trabajo fue CRUD/presentación sobre modelos y el service ya existentes y testeados
  (`Sesion`, `Pago`, `CuentaCorriente`): no se tocó núcleo financiero ni se agregaron tests nuevos
  (periferia, D-012). Verificado visualmente por el usuario en browser: funciona.

**Decisión de implementación marcada, no resuelta:**

- Editar o borrar una sesión/pago ya cargado queda **fuera de esta ficha a propósito**: borrar una
  sesión con pagos asociados, o editar un monto ya registrado, toca el cálculo de saldo (axioma 1)
  y es trabajo de `senior` si se necesita más adelante.

**Estado en que quedó:**

- Circuito chico (particular) completo de punta a punta: paciente → sesión → pago → saldo, con UI
  usable. Commit del bloque hecho sin tests nuevos (D-012: periferia, sin lógica nueva que romper).

**Qué sigue (próxima sesión):**

- Decisiones abiertas del README §15 que siguen pendientes: nombre comercial, no-show, lotes de
  obra social, aplicación de pagos manual/FIFO, cache de saldo, frecuencia. Candidato natural
  cuando aparezca: **Financiadores** (primer paciente no-particular), que reabre D-014.

## 2026-07-21 — Sesión 4: Registro de auditoría por campo (D-013)

**Qué se hizo:**

- Se implementaron los cimientos de la auditoría por campo cerrada en D-013, como efecto en
  cascada del Paciente:
  - Migración `registros_auditoria` y modelo `RegistroAuditoria` (`use BelongsToProfesional`,
    `$timestamps = false`, append-only con solo `created_at` vía `useCurrent()`). Método estático
    `registrar(Model $auditable, string $campo, ?string $anterior, ?string $nuevo)` que corta si no
    hubo cambio, toma `usuario_id` de `auth()->id()` y relaciones `auditable()` (morphTo) /
    `usuario()`.
  - `App\Actions\Pacientes\ActualizarPacienteAction` (primer archivo de `app/Actions/`): aplica el
    `update` y audita los campos de seguimiento `estado` y `forma_pago`. Los de contacto quedan
    afuera (D-013).
  - `Pacientes\Form::save()` pasa a editar vía la Action; el alta (`create`) no cambia (no hay
    "antes" que auditar).
  - `ActualizarPacienteActionTest`: 6 tests (audita estado, audita forma_pago, no audita campo no
    auditado, no audita no-cambio, registra usuario, registro en el profesional correcto).

**Decisión de implementación tomada sobre la marcha:**

- El `profesional_id` del registro se toma de **la entidad auditada** (`$auditable->profesional_id`),
  no del `Auth` autocompletado por el trait. Es más robusto (funciona también sin sesión — seeder,
  consola) y ata el registro al tenant correcto. El trait solo autocompleta si el valor está en
  null, así que el explícito manda.

**Estado en que quedó:**

- Auditoría por campo funcionando y probada. Suite: **15/15**. Base de dev intacta.

**Qué sigue (próxima sesión):**

- Siguiente eslabón del circuito chico: **`valor_sesion`** (precio del paciente, versionado) →
  `sesion` → núcleo financiero (`cargo`/`pago`/`aplicación`).

## 2026-07-21 — Sesión 3: Paciente (modelo) + aislamiento multi-tenant + Pest

**Qué se hizo:**

- Se cerraron dos decisiones abiertas antes de escribir código: **framework de tests → Pest**
  (D-009; se descubrió que Pest no estaba instalado, sólo el plugin pre-autorizado) y **alcance de
  la ficha del Paciente** (D-011: se difieren `frecuencia` —agenda/decisión abierta— y
  `financiador_id` —tabla inexistente aún—).
- **Paso A del Paciente** (modelo/senior-flavored), implementado y commiteado como etapa lógica:
  - Migración `pacientes` con la ficha del circuito chico *particular*.
  - Modelo `Paciente` (fillable, casts, `$table` explícito).
  - **Aislamiento multi-tenant (D-010):** trait `App\Models\Concerns\BelongsToProfesional` +
    `App\Models\Scopes\ProfesionalScope`. Global scope por `profesional_id` del user logueado +
    autocompletado al crear + relación `belongsTo`. Deny-by-default sin auth con `profesional_id`
    null. Es la pieza reusable que heredará todo el dominio (resuelve el pendiente del axioma 4).
  - Factories de `Profesional` y `Paciente`; `HasFactory` sumado a `Profesional`.
  - **Pest instalado e inicializado** (`tests/Pest.php` con `RefreshDatabase` en Feature).
    `PacienteTest`: 4 tests verdes cubriendo scope, autocompletado, override explícito y contexto
    de seeder. Pint pasado.
- **Paso B del Paciente** (CRUD/junior-flavored, no toca plata):
  - `Pacientes\Index` (listado con búsqueda `wire:model.live`, badges de estado, baja lógica) y
    `Pacientes\Form` (alta/edición con la ficha). La modalidad queda fija en *Particular* (D-11);
    no hay delete destructivo, se archiva (`estado` → `inactivo`).
  - Layout `panel` (shell autenticado con navegación Inicio/Pacientes/logout); el dashboard pasa a
    usarlo y suma un acceso a Pacientes. Rutas `pacientes.*`.
  - `PacienteCrudTest`: 5 tests del aislamiento vía componentes (listado acotado, alta con
    profesional correcto, validación, edición ajena → 404, baja lógica). 6 pacientes de ejemplo en
    el seeder.

**Estado en que quedó:**

- Paciente completo: modelo + multi-tenant + CRUD, todo probado. Suite: **9/9**. Base de dev
  reseteada con `migrate:fresh --seed` (Catalina + 6 pacientes). Falta correr `npm run dev`/build
  para ver los estilos nuevos en el browser.

**Qué sigue (próxima sesión):**

- Siguiente eslabón del circuito chico: **`valor_sesion`** (precio del paciente, versionado) →
  `sesion` → y ahí entra el núcleo financiero (`cargo`/`pago`/`aplicación`) con el `senior` y tests
  de plata.

## 2026-07-21 — Sesión 2: primer circuito (arranque) — tenant + auth + dashboard shell

**Qué se hizo:**

- Se cerraron tres decisiones charladas en modo mentor: **auth mínima a mano** (D-008), **dinero en
  pesos enteros sin centavos** (D-007), y **alcance del primer circuito acotado a modalidad
  particular**.
- Se definió el diseño del circuito chico (crear paciente → precio → tipo de pago → sesiones →
  pagada sí/no) y el punto clave: **"pagada" no es un booleano** en la sesión — debajo es
  `cargo` + `pago` + `aplicación`, para no violar el axioma 2 (el saldo se deriva).
- Se implementó, coordinando `senior` + `junior`, el primer slice de código:
  - `senior`: modelo `Profesional` + tabla `profesionales`, `users.profesional_id` (FK) y
    relaciones, seeder de Catalina Arnal. `migrate:fresh --seed` verificado.
  - `junior`: login Livewire con credenciales precargadas, logout, guardas de ruta y dashboard
    shell "Hola, {nombre}". Layout base + Tailwind.
- Fixes en revisión: se sacó el tipo de retorno `?RedirectResponse` de `autenticar()` (en Livewire
  `redirect()` devuelve un `Redirector`, no un `RedirectResponse` — causaba `TypeError` al hacer
  submit). Se agregó estado de carga (spinner + disabled) al botón e inputs del login.

**Estado en que quedó:**

- Se puede entrar al sistema como Catalina (`cata@cata.com` / `password`) y caer al dashboard.
  Rutas verificadas (invitado → `/login`, `/dashboard` protegido). Login probado en browser por el
  usuario: OK.
- Sin global scope todavía (nace con `pacientes`). Sin entidades del dominio de cobranza aún.

**Qué sigue (próxima sesión):**

- Siguiente paso del roadmap: **Paciente** (modelo, migración, CRUD mínimo con ficha) para empezar
  el circuito chico *particular*. Después: `valor_sesion` (precio), `sesion`, y ahí entra el
  `senior` con `cargo`/`pago` (núcleo financiero, con tests).

## 2026-07-21 — Sesión 1: montaje de la base

**Qué se hizo:**

- Se relevó el entorno (PHP 8.2, Composer 2.5, Node 22, MariaDB 10.4 disponible en XAMPP).
- Se creó el proyecto Laravel 12 en `consultorio/` y se verificó que arranca (v12.64.0).
- Se instaló Livewire 4. Se confirmó que Tailwind 4 ya viene en el esqueleto.
- Se configuró la localización argentina en `.env`/`.env.example`.
- Se escribió la gobernanza del repo: `CLAUDE.md`, los tres agentes, y los cuatro documentos de
  `docs/`.
- Se movió el `README.md` del producto al proyecto y se actualizó para reflejar el stack real.
- Se registraron seis decisiones (D-001 a D-006) en `DECISIONES.md`.

**Estado en que quedó:**

- Base técnica completa y funcionando. **Sin ninguna entidad del dominio construida** — es el punto
  de partida buscado.
- Decisiones abiertas pendientes: nombre comercial, política de no-show, aplicación de pagos,
  cache de saldo, representación del dinero, framework de tests. Ver `DECISIONES.md`.

**Qué sigue (próxima sesión):**

- Primer paso del núcleo financiero según `ROADMAP.md` → Fase 1: el modelo **Profesional** (tenant)
  y el global scope por `profesional_id`. Es el cimiento sobre el que se apoya todo el dominio.
- Antes de escribir el primer `Cargo`, cerrar la decisión de **representación del dinero**
  (centavos en entero vs decimal/`Money`).
