# Decisiones

Referencia viva de cómo está pensado el sistema y **por qué**. No es una bitácora legislativa: si
una decisión se rompe, se **reescribe acá mismo** con el motivo nuevo, no se apila una entrada que
la derogue. Nada está escrito en piedra (principio cero del `CLAUDE.md`). El *qué hace* el producto
vive en `README.md`; esto es el *por qué* de las decisiones de diseño que no se leen del código.

Se organiza por tema, no por número. Cuando algo se cambió y el motivo importa para no repetir el
error, queda una línea "antes era X, se cambió porque Y" — el resto del arqueo no se guarda.

---

## Stack y decisiones técnicas

- **SQLite en desarrollo**, por buen tiempo. El esquema se diseña agnóstico para que el salto a
  MariaDB/MySQL no duela. El motor potente es horizonte lejano.
- **Livewire 4** (+ Alpine) para la UI del profesional, custom. `fetch`/endpoints solo si un caso
  puntual lo pide.
- **Pest** como framework de tests (corre sobre PHPUnit por debajo).
- **Plata en pesos enteros**, sin centavos. El dominio no tiene ninguna operación que genere
  fracciones (aranceles redondos, restas exactas, montos tipeados a mano). `unsignedInteger`; se
  formatea con separador de miles solo en la vista. `float` prohibido; `DECIMAL` es frágil sobre
  SQLite (afinidad `NUMERIC`). Se reevalúa si aparece un caso real con fracciones (IVA, dólar).
- **Auth mínima a mano** sobre el guard de sesión: login + logout + seeder del usuario único. Sin
  registro público ni reset (eso es Fase 3 - SaaS). Nada de Breeze/Jetstream.
- **Localización argentina** desde el día uno (timezone Buenos Aires, locale `es`, faker `es_AR`):
  los vencimientos de OS son a fecha, el timezone importa.
- **Filament** solo se contempla para el back-office admin del SaaS, con dudas. No se instala hasta
  decidirlo. La UI del profesional no lo usa.
- **Multi-tenant desde el día uno:** trait `BelongsToProfesional` en toda tabla del dominio, que
  aporta el global scope por `profesional_id`, el autocompletado al crear y la relación
  `profesional()`. Deny-by-default: sin user logueado no filtra (seeder/consola); user sin
  profesional (superadmin futuro) no matchea nada.

## El modelo de la plata (el corazón)

Es el eje del producto. La pregunta que tiene que contestar siempre: *"¿quién me debe, cuánto,
cuánto cobré, cuánto falta, cuánto está pendiente de las obras sociales?"*

- **Una sesión realizada es una deuda por su valor congelado** (`valor_snapshot`), y nada más. No
  nace partida por ninguna fórmula.
- **Los cobros son bloques de imputación:** las decisiones que el usuario toma sobre tajadas de esa
  deuda. Cada uno tiene **monto**, **a quién se le imputa** (`financiador_id`; null = el paciente) y
  **estado** (`pendiente` / `cobrado` / `condonado`). Una sesión puede tener de 0 a N. **El usuario
  los crea cuando decide algo; el sistema no los siembra solos.**
- **El saldo se deriva** (nunca se calcula "a ojo" en una vista):
  `saldo = Σ valor_snapshot de sesiones que cobran − Σ cobros cobrado − Σ cobros condonado`.
  Lo `pendiente` y lo **sin asignar** (deuda sin bloque) no se restan: son justo lo que se debe.
  Una sesión realizada sin ningún cobro debe su valor entero. **Puede ser negativo** (saldo a
  favor) si se imputa de más una sesión — ver la regla madre "avisar, nunca bloquear".
- **El paciente es el dueño de la deuda; el corte por financiador es lectura secundaria.**
  `pendienteInstitucion = Σ cobros pendiente con financiador no-null`;
  `deudaPaciente = saldo − pendienteInstitucion` (definido como resta para que
  `deudaPaciente + pendienteInstitucion == saldo` valga por construcción). Lo sin asignar cae del
  lado del paciente: es el pagador final hasta que una tajada se derive a otro.
- **Congelamiento:** al realizarse, la sesión snapshotea el valor vigente del paciente. Cambiar el
  arancel después **no** reescribe las sesiones ya realizadas.
- **El usuario crea cada bloque a mano** desde la ficha ("+ Agregar cobro" en la fila de la sesión →
  `RegistrarCobro::crear`): monto **libre**, financiador (Paciente = null), estado inicial `pendiente`
  o `cobrado` (con medio y fecha si nace cobrado). No hay generación automática (se sacó en D-034): la
  sesión realizada nace con cero cobros y es el usuario quien imputa. El modal muestra en vivo cuánto
  falta para completar / si quedó justo / cuánto se pasó, sin bloquear nunca (D-035).
- **Cobrar es dar vuelta un bloque** (`pendiente → cobrado/condonado`, o revertir a `pendiente`),
  vía única `RegistrarCobro`. El bloque es **atómico**: se cobra entero. Todo cambio de estado de un
  cobro se audita (es el libro de caja); el alta, por ahora, no.
- **Regla madre: avisar, nunca bloquear.** El sobrepago, el reparto raro, el descuadre entre el
  valor de la sesión y la suma de sus bloques — se **muestran** (alerta/color), no se prohíben ni se
  auto-corrigen moviendo bloques. La inteligencia va en el usuario avisado, no en maquinaria de
  cuadre.
- **El saldo no se cachea:** a esta escala (~decenas de pacientes) el recálculo sobra. Si algún día
  se cachea, el cache es una proyección de este cálculo, no al revés.

**Por qué este modelo (y no el anterior):** antes la sesión nacía **pre-partida** por una fórmula
uniforme de copago que seguía a un **pagador habitual** fijo del paciente, y el circuito era un
pipeline rígido (presentar → facturar → cobrar). Eso no dejaba expresar casos reales ("la OS cubre 4
sesiones/mes, el resto lo paga el paciente entero") y empastaba al usuario cuando algo salía del
riel. El bloque libre devuelve el split al dato: lo pone el usuario sesión por sesión, cobro por
cobro. Con eso se **retiró** toda la maquinaria del split automático (el eje `pagador`,
`Paciente::montoACargoDelPaciente()`, el `copago_snapshot` congelado por sesión y sus derivados
`Sesion::partePaciente()` / `parteInstitucion()`): ninguno alimentaba ya el saldo, que sale entero
de los cobros.

## Sesiones y agenda

- **Cuatro estados:** `programada · realizada · cancelada · ausente`. Contestan una sola pregunta:
  ¿pasó y cobra? Solo `realizada` genera saldo. El no-show (`ausente`) hoy no cobra (política
  configurable, abierta).
- **La logística va en su propia columna:** `repone_sesion_id` ("esta sesión repone a aquella"), no
  en el estado. Que una sesión sea reposición no cambia si cobra.
- **Toda sesión tiene valor previsto:** se deriva del arancel del paciente (`valorPrevisto`) y se
  endurece al realizarse. `valor_snapshot` null no es "sin precio", es "vale lo que vale este
  paciente"; se deriva en vez de copiarse para que un aumento del arancel alcance a los turnos ya
  agendados sin corregirlos uno por uno. Un número guardado en un turno que no cobra es un override
  de ese turno puntual.
- **El arancel vive en el paciente** (`pacientes.arancel`): fuente única del valor vigente.
  Cambiarlo se audita y no recalcula el pasado.
- **Alta única** (`AgendarSesionesEnSerie`): la ficha y la agenda crean por el mismo camino. Repetir
  "cada semana/quincena/mes por N" genera N sesiones concretas de una vez, sin entidad de
  recurrencia viva (editar "la serie" es editar filas).
- **Solapamiento** validado en el borde; solo `cancelada` libera el horario (`ausente` lo ocupa: el
  turno pasó aunque el paciente no vino).

## Financiadores

- **Un solo eje: la cobertura.** `cobertura_financiador_id` (qué tiene el paciente; null =
  particular) es el único financiador de la ficha. `tipo_cobertura` se **deriva** de la cobertura,
  no es columna. (Hubo un segundo eje, `pagador_financiador_id` —"quién le paga habitualmente"—,
  que partía la plata por sesión; se retiró cuando el split pasó a los cobros: quién termina
  poniendo la plata de cada sesión lo decide cada cobro, no un pagador fijo del paciente.)
- **Financiador:** `nombre`, `tipo` (`obra_social · prepaga · ipross · otro`), plazos de cobro
  (`esquema_pago` = `dias_fijos | mes_vencido`, `plazo_dias`, `dia_limite_presentacion`), `activo`
  (baja lógica).

## Facturas (satélite)

- **Entidad única `Factura`** para particular y OS. No toca la plata (no cambia saldo ni invariante):
  es registro de seguimiento, no pega a AFIP.
- **`monto` = campo LIBRE guardado, precargado (D-028 revisado).** No se deriva. La UI lo precarga
  con la Σ de lo que agrupa —los cobros del paciente, o el total del lote de OS— pero es **pisable** y
  se guarda tal cual: un comprobante puede decir un monto que no coincide con sus sesiones (la OS
  reconoce hasta un tope y el resto lo paga el paciente aparte). Como es satélite, puede "mentir" sin
  romper el saldo, que no lo mira. El modal **avisa (blando)** si el monto se despega de la suma, no
  bloquea. Antes el monto era derivado (`Σ` de cobros); se cambió porque el número fiscal lo fija el
  usuario, no la aritmética.
- **Dos vías de emisión, ambas desde la ficha del paciente:**
  - **Particular** (`EmitirFactura`): agrupa sesiones sueltas del paciente etiquetando sus **bloques
    del paciente** (`cobros.factura_id`, financiador null, no condonados). Es traza —qué sesiones
    cubre, no volver a facturarlas—, ya no la fuente del monto.
  - **Obra social** (`FacturarPresentacion`): factura el lote entero al financiador. La factura cuelga
    del lote por **`presentacion_id` (link directo, opción A)**, NO re-etiqueta los cobros
    institucionales (ya los agrupa la presentación). Una presentación se factura **una vez** (0 o 1
    factura); el botón "Facturar" de la fila se vuelve un pill "Facturada".
- **Ver / editar (`EditarFactura`):** las facturas del paciente se abren desde su fila y se editan
  —campos fiscales + re-elegir qué sesiones cubren (re-sincroniza `cobros.factura_id`, sin robarle un
  bloque a otro comprobante)— o se **eliminan** (sus sesiones vuelven a estar facturables). Sigue sin
  tocar la plata. Las de OS no entran por acá (cuelgan de su presentación).
- **`numero` opcional:** se registra la factura antes de tener el nº de AFIP.

## Presentaciones / circuito de obra social

El circuito viejo (máquina de estados con facturación, cobro en cascada y reporte transversal) se
**desguazó** por ser demasiada burocracia para lo que resuelve. Se reconstruyó como algo simple y
explicable a alguien lejano a los circuitos de pago.

- **`Presentacion` = etiqueta simple** sobre los cobros institucionales (`cobros.presentacion_id`)
  de un paciente. Agrupa sesiones para seguirle el circuito a una OS/prestador; no toca el saldo.
  Su `monto` **deriva** de los cobros que agrupa (solo para mostrar el total).
- **Estados `creada → presentada → cobrada / rechazada`, hoy son ETIQUETAS:** cambiar el estado
  mueve la etiqueta, **no la plata**. Las acciones detrás de cada etiqueta (que *cobrada* salde los
  cobros —efecto en cascada— y cargar las fechas del circuito) se **difieren** hasta unificar cables
  con los pagos de las sesiones. `GestionarPresentacion::cambiarEstado()` es el embudo único donde
  esa lógica va a entrar.
- **Armar/editar se opera desde la ficha del paciente:** armar (elegir financiador + período +
  sesiones), **editar** (cambiar sesiones, período y estado, vía `EditarPresentacion` que re-etiqueta
  los cobros) y cambiar estado. El **visualizador transversal** (cross-paciente) es solo lectura y
  vive aparte, en `/presentaciones` (`Presentaciones\Index`): un listado de todos los lotes con
  buscador (paciente/financiador) y filtro por estado, y un "Ver más" que despliega las sesiones del
  lote. Reemplaza al viejo `ReporteObraSocial`/sección "Obra social" (desguazados).
- **Una presentación es de UN paciente** (por ahora). El **financiador** es la cobertura del
  paciente (hoy a lo sumo una); si tuviera varias se elige en el armado y define qué cobros entran. El
  **período** es opcional (un mes o "sin período") y puede **cruzar meses**, a criterio del usuario.
- **La factura del lote cuelga por link directo (opción A):** la presentación no carga columnas de
  facturación; su comprobante es una `Factura` con `presentacion_id` (0 o 1). Facturar y
  presentar/cobrar son **ejes separados**: facturar el lote no mueve su estado ni el saldo. Ver
  *Facturas (satélite)*.
- **IPROSS queda afuera del circuito:** paga la familia, todo a cargo del paciente, fluye por
  `deudaPaciente`. (Clasificación de dominio, revisable.)

## Auditoría

- **Tabla polimórfica `registros_auditoria`** (quién, a qué, qué campo, valor anterior/nuevo,
  cuándo), append-only e inmutable (sin `updated_at`).
- Se audita **por campo explícito** —cada Action que cambia un campo auditable llama al registro a
  mano—, no el modelo completo ni vía Observers/Events (sigue el YAGNI técnico).
- **Qué se audita:** decisiones de *seguimiento* — estado del paciente (alta/pausa/baja),
  frecuencia de atención, forma de pago, cobertura, arancel, copago; estado y valor de la sesión;
  estado de un cobro. **Qué no:** datos personales y de contacto (nombre, apellido, DNI, fecha de
  nacimiento, teléfono, email) y datos de recibo (fecha, medio) — si se pisan, se pisan, no son una
  decisión.

## Gramática visual de las tablas

Regla nacida de la tabla de facturas, donde la píldora redondeada llegó a significar cuatro cosas a
la vez (estado, categoría, nombre propio y botón) y la tabla dejó de leerse de un vistazo.

- **Píldora = estado, y solo estado.** Una por fila, en su columna. Nada más la usa.
- **Identidad = texto.** Un financiador es un nombre propio: se escribe, no se enmarca.
- **Acción = forma de acción** (borde o link), nunca forma de píldora. Un botón disfrazado de badge
  de estado solo se descubre con el cursor encima.
- **Filas de altura pareja:** el dato secundario (tipo fiscal, paciente de una factura institucional,
  conteo de sesiones, si un lote ya se facturó) baja a una segunda línea gris de la misma celda, en
  vez de abrir una columna propia. Menos columnas, sin `align-top`, sin identificadores partidos.
- Los identificadores (número de comprobante) van `whitespace-nowrap`; la plata, `tabular-nums`.
- **Wording:** el link que abre un modal de detalle dice **"Ver más"** en todo el sistema (es lo que
  enseña el manual). El terracota queda para navegación real (nombres de paciente); las acciones de
  fila van en gris con hover terracota.

## Tablero

- **Service `Tablero::panorama($mes)`:** cobrado del mes, deudores ordenados, "me deben" y "a favor",
  derivados de `CuentaCorriente` (no un agregado paralelo, para que no diverja de la ficha). No
  cachea. Es el landing post-login.
- Algunos KPI del corte son **provisionales** mientras queden flecos abiertos (split
  paciente/institución en casos ad-hoc, saldo a favor).

---

## Decisiones abiertas

Se cierran acá, reescribiendo el tema de arriba, cuando se resuelvan:

- **Nombre comercial** del producto (codename: `consultorio`).
- **Política de no-show:** ¿cobra? ¿global o por paciente?
- **Aplicación de pagos:** FIFO por antigüedad con override, o manual (hoy el bloque elige a quién
  imputa, sin FIFO).
- **Cache de saldo:** hoy no se cachea; si algún día sí, es proyección del cálculo.
- **Frecuencia** del paciente: enum cerrado vs esquema flexible (info de agenda, fuera del núcleo).
- **Presentaciones ante prepaga:** hoy cualquier financiador institucional puede armar lote; si hace
  falta acotar a `obra_social`, es un filtro de una línea. Se cierra cuando la profesional aporte si
  presenta ante prepagas como ante obras sociales.
- **Doble factura por sesión de prepaga:** hoy un cobro tiene un solo receptor y una sola factura.
  Si la prepaga necesita copago-al-paciente y parte-institucional en dos comprobantes de verdad, se
  resuelve entonces.
- **Circuito de plata de la presentación:** hoy los estados son etiquetas. Falta cablear que
  *cobrada* salde los cobros institucionales del lote (efecto en cascada), las fechas del circuito y
  la asociación con la factura. Se retoma al unificar cables con los pagos de las sesiones. Ahí
  también entra el **cobro parcial** (la OS paga menos que el lote) y cómo se parte un bloque.
- **Ciclo sesión↔cobro:** cancelar o corregir una sesión ya realizada todavía no regenera ni condona
  sus cobros. El diseño correcto probablemente sea preguntarle al profesional, no mover bloques en
  silencio.
- **Adelanto / cobro sin sesión:** un cobro con `sesion_id` null (plata que entra sin una sesión que
  la origine) no está modelado. El saldo a favor por **sobrepago de una sesión** sí existe (imputar de
  más la deja negativa, D-035); lo que falta es la cabeza del adelanto puro.

## Lo próximo a construir

- **Alerta de descuadre** (valor de la sesión vs Σ de sus bloques) en la ficha — el reemplazo, por
  legibilidad, de la reconciliación automática que se descartó.
- **Seeder:** todavía pre-crea cobros con el patrón viejo (produce saldos correctos, pero es el
  patrón que se sacó). Se realinea al construir el punto uno.
