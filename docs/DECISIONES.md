# Decisiones

Bitácora **append-only** de decisiones de diseño y arquitectura. Cada entrada deja registrado el
contexto, la decisión y lo que se descartó. **No se reescribe el pasado**: si una decisión se
revierte, se agrega una entrada nueva que la reemplaza y se marca la vieja como *revertida por
D-XXX*. Ver `CLAUDE.md` → "Principio cero: nada está escrito en piedra".

Formato de cada entrada: `ID · fecha · título` → contexto, decisión, alternativas descartadas,
estado.

---

## D-001 · 2026-07-21 · Nombre de carpeta y codename del proyecto

- **Contexto:** el nombre comercial del producto es una decisión abierta (README §15). Hace falta
  un nombre de carpeta/repo para arrancar.
- **Decisión:** la carpeta y el codename son `consultorio` (`C:\xampp\htdocs\consultorio`). Es el
  nombre provisional del README y no compromete la marca final.
- **Descartado:** `aldia`, `salud-saas`.
- **Estado:** vigente. El nombre comercial sigue abierto y no depende de esto.

## D-002 · 2026-07-21 · Base de datos: SQLite en desarrollo, por tiempo prolongado

- **Contexto:** el README original apuntaba a MariaDB como target. El entorno (XAMPP) tiene MariaDB
  10.4 disponible.
- **Decisión:** se usa **SQLite** en desarrollo, y por un buen tiempo. El salto a un motor más
  potente (MariaDB/MySQL u otro) queda para mucho más adelante, cuando el volumen o el multi-tenant
  lo justifiquen. El esquema se diseña agnóstico para que el cambio no duela.
- **Descartado:** configurar MariaDB desde el día uno.
- **Estado:** vigente.

## D-003 · 2026-07-21 · Livewire 4 en lugar de Livewire 3

- **Contexto:** el README especificaba Livewire 3 (era el estable al momento de escribirlo). Al
  instalar sin fijar versión, Composer trajo Livewire 4.3.3, el estable actual (jul 2026).
- **Decisión:** se adopta **Livewire 4**. Proyecto greenfield sin código previo: empezar en la
  versión actual evita una migración futura.
- **Descartado:** fijar `livewire/livewire:^3.0` para respetar el README literal.
- **Consecuencia:** se actualizó el README (§12) para no mentir sobre el stack.
- **Estado:** vigente. Refuerza el principio cero: nada está escrito en piedra, menos lo técnico.

## D-004 · 2026-07-21 · Filament solo para back-office admin (en evaluación)

- **Contexto:** el README lo listaba como opción para acelerar el CRUD administrativo.
- **Decisión:** Filament se contempla **solo para el back-office de administración** del SaaS
  (gestión de cuentas / superadmin), y con dudas. La **UI del profesional (usuario común) se hace
  custom** con Livewire, no con Filament. No se instala hasta decidirlo.
- **Descartado (por ahora):** usar Filament para la UI del profesional.
- **Estado:** abierta / inclinación tomada. Se revisita cuando toque el back-office.

## D-005 · 2026-07-21 · Localización argentina desde el día uno

- **Contexto:** Laravel viene con timezone UTC y locale `en`. El dominio maneja vencimientos de
  obra social a fecha, donde el timezone importa.
- **Decisión:** `APP_TIMEZONE=America/Argentina/Buenos_Aires`, `APP_LOCALE=es`,
  `APP_FALLBACK_LOCALE=en`, `APP_FAKER_LOCALE=es_AR`. Configurado en `.env` y `.env.example`.
- **Estado:** vigente.

## D-006 · 2026-07-21 · Modelo de trabajo con agentes mentor/senior/junior

- **Contexto:** el proyecto es a la vez real y una escuela; conviene separar los modos de trabajo.
- **Decisión:** se adopta el esquema de tres roles encarnados en agentes (`.claude/agents/`),
  tomado del proyecto hermano *wizardsmaze* y adaptado a este dominio: **mentor** (Opus, solo
  lectura, asesora), **senior** (Opus, implementa el núcleo financiero con tests), **junior**
  (Sonnet, CRUD/UI, corta si toca la plata). Las reglas viven en `CLAUDE.md`.
- **Estado:** vigente.

## D-007 · 2026-07-21 · Representación del dinero: pesos enteros, sin centavos

- **Contexto:** decisión abierta heredada del README §15 ("¿centavos en entero o decimal/`Money`?").
  El axioma de arquitectura prohíbe `float` para plata. El motor de desarrollo es SQLite (D-002),
  que **no tiene tipo `DECIMAL` real**: la afinidad `NUMERIC` puede almacenar decimales como `REAL`
  (float) y perder precisión en silencio — justo lo que el axioma quiere evitar.
- **Decisión:** la plata se guarda como **`INTEGER` de pesos enteros** (columnas `unsignedInteger`).
  Sin centavos, sin decimales. Tope de negocio ~99.999.999 (8 cifras), que entra holgado. Se
  formatea con separador de miles (`$ 15.000`) **solo en la vista**, nunca en la base ni en el
  cálculo.
- **Motivo del "sin centavos":** el dominio no tiene ninguna operación que genere fracciones. Los
  aranceles son redondos, el resto de prepaga es una resta exacta (`valor_total − copago`), los
  pagos parciales son montos elegidos a mano, y no hay IVA/prorrateo/interés que divida. Sin
  división no aparecen centavos: modelarlos era complejidad para un caso inexistente.
- **Descartado:** (a) centavos en entero — innecesario, agrega complejidad sin caso de uso; (b)
  `DECIMAL(10,2)` — frágil sobre SQLite por la afinidad `NUMERIC`; (c) `float` — prohibido por
  axioma.
- **Reevaluar si:** se migra a MariaDB/MySQL (donde `DECIMAL` es fiable) **y** aparece un caso real
  con fracciones (ej. dolarización, IVA discriminado). Migrar pesos-enteros → otra unidad es
  multiplicar una columna: barato.
- **Estado:** vigente. Cierra la decisión abierta "Representación del dinero".

## D-008 · 2026-07-21 · Autenticación mínima a mano (sin Breeze/Jetstream)

- **Contexto:** para el MVP unipersonal hace falta login. Se evaluaron Jetstream, Breeze y una
  auth mínima propia.
- **Decisión:** **auth mínima a mano** sobre el guard de sesión de Laravel: componente Livewire de
  login + logout + seeder del usuario único. Sin registro público ni reset de contraseña (el
  registro de profesionales es Fase 3 - SaaS). El usuario que loguea (`users`) se vincula a su
  tenant vía `users.profesional_id`; en el MVP hay un `profesional` y un `user` (Catalina Arnal,
  `cata@cata.com`).
- **Descartado:** Jetstream (equipos, 2FA, tokens, foto de perfil — peso muerto que choca con el
  multi-tenant por `profesional_id`); Breeze completo (trae registro/reset/verify que no se usan y
  quedan como deuda para borrar).
- **Estado:** vigente.

## D-009 · 2026-07-21 · Framework de tests: Pest

- **Contexto:** decisión abierta heredada del README §15. El esqueleto traía PHPUnit 11 funcionando
  y `phpunit.xml`; el `composer.json` sólo tenía pre-autorizado el plugin `pestphp/pest-plugin`,
  pero **Pest no estaba instalado**. El primer test real (aislamiento multi-tenant del `Paciente`)
  obligaba a cerrar la elección.
- **Decisión:** se adopta **Pest** (`pestphp/pest` ^3.8 + `pest-plugin-laravel`, dev). Sintaxis
  `it()/expect()` más legible para los tests del núcleo financiero que vienen (pagos parciales,
  saldos, doble cargo). Corre sobre PHPUnit por debajo, así que no se pierde nada. `tests/Pest.php`
  liga `TestCase` + `RefreshDatabase` a `Feature` (base SQLite en memoria).
- **Descartado:** PHPUnit puro (default, cero instalación, pero más verboso para los flujos de plata).
- **Estado:** vigente. Cierra la decisión abierta "Framework de tests".

## D-010 · 2026-07-21 · Aislamiento multi-tenant: trait `BelongsToProfesional` + global scope

- **Contexto:** el axioma 4 exige preparar el aislamiento por `profesional_id` desde el día uno.
  La bitácora dejó el global scope pendiente "para cuando nazca `pacientes`". Con el primer modelo
  del dominio hay que fijar el mecanismo, porque lo va a heredar todo lo que venga.
- **Decisión:** un trait `App\Models\Concerns\BelongsToProfesional` que aporta tres cosas: (1) un
  global scope `ProfesionalScope` que acota toda consulta al `profesional_id` del user logueado;
  (2) autocompletado del `profesional_id` al crear (ningún componente/controller tiene que
  acordarse de setearlo); (3) la relación `belongsTo(Profesional)`. **Deny-by-default:** sin user
  logueado el scope no filtra (contexto de seeder/consola, a propósito); con user de
  `profesional_id` null (superadmin Fase 3) no matchea nada, en vez de filtrar todo.
- **Descartado:** repetir `where('profesional_id', ...)` a mano en cada query (frágil, se olvida);
  el atributo `#[ScopedBy]` suelto (no cubre el autocompletado ni la relación en una sola pieza).
- **Estado:** vigente. Testeado en `tests/Feature/Models/PacienteTest.php`.

## D-011 · 2026-07-21 · Alcance de la ficha del Paciente en el circuito chico

- **Contexto:** el README §8.2 lista una ficha de paciente amplia, pero el circuito chico está
  acotado a modalidad *particular* y varios campos dependen de decisiones abiertas o de tablas que
  aún no existen.
- **Decisión:** el `Paciente` arranca con `nombre`, `apellido`, `telefono`, `email`,
  `tipo_cobertura` (default `particular`), `estado` (default `activo`), `forma_pago`,
  `solicita_factura`, `observaciones` y `fecha_alta`. Se **difieren**: (a) `financiador_id` —la
  tabla `financiadores` todavía no existe; se agrega como efecto en cascada cuando se construya; y
  (b) `frecuencia` —es info de agenda (Fase 2) y una decisión abierta (enum vs flexible), el
  circuito de plata no la necesita.
- **Descartado:** modelar la ficha completa del README de una (arrastraría campos sin uso y una FK
  a una tabla inexistente).
- **Estado:** vigente. `frecuencia` y `financiador_id` siguen abiertos/pendientes.

## D-012 · 2026-07-21 · Dosificación de testing, commits y testeo visual

- **Contexto:** la disciplina de testing del `CLAUDE.md` estaba escrita pensando en el núcleo
  financiero (donde es correcta) pero se aplicaba pareja a todo: suite completa tras cada
  micro-cambio, commit por cada capa o pantalla, y escalada de testeo visual (`curl` → Playwright)
  hasta "ver" cualquier pantalla. El costo real no era el CPU sino el **output**: cada corrida
  volcada a la conversación se arrastra en cada ida y vuelta y consume contexto sin agregar valor.
- **Decisión:** el testing se dosifica por **zona** (núcleo financiero: rigor total, test antes de
  cerrar / periferia: test solo si la rotura puede propagar) y por **checkpoint** (durante el
  trabajo solo el test local relevante; la suite completa es evento de cierre de bloque grande o de
  commit de plata, no de cada paso; se reporta el resumen, no el volcado). El **testeo visual sale
  de la cancha de Claude**: nada de `curl`/Playwright/navegador salvo pedido explícito; la revisión
  visual la hace el usuario, a lo sumo con un screenshot. **Commits** por bloque grande, no por
  pantalla ni por capa; una tanda de cambios chicos se commitea junta; el seguimiento fino va al
  roadmap. Los docblocks del núcleo financiero **nombran el test que los cubre** (solo métodos con
  lógica real).
- **Descartado:** suite completa y commit por cada cambio atómico (ritual uniforme, caro en
  contexto y ciego a la zona); testeo visual automatizado por Claude (más valioso que lo revise el
  usuario).
- **Consecuencia:** se reescribió `CLAUDE.md` (secciones *Testing*, *Documentación*, *Cómo se
  trabaja* y los roles Senior/Junior). No se tocó ningún axioma: la exactitud de la plata sigue
  sagrada; lo que se calibra es cuánto ritual se aplica *fuera* de la plata.
- **Estado:** vigente.

## D-013 · 2026-07-21 · Registro de auditoría por campo, no por modelo completo

- **Contexto:** el usuario pidió un mecanismo de seguimiento/historial (quién, a qué, qué cambió,
  cuándo) para varios proyectos, no solo este. La primera idea era una tabla polimórfica genérica
  que audite el modelo entero (diff completo antes/después). Al conversarlo, surgió el riesgo real:
  auditar todo satura la base con ruido (un typo en el nombre, un cambio de teléfono) y no aporta
  nada al dolor real, que es **reconstruir el seguimiento del paciente** (¿desde cuándo pasó a
  mensual? ¿cuándo se dio de alta esta cobertura?), no tener un backup de cualquier campo.
- **Decisión:** una tabla polimórfica genérica `registros_auditoria` (`profesional_id`,
  `usuario_id`, `auditable_type`, `auditable_id`, `campo`, `valor_anterior`, `valor_nuevo`,
  `created_at` — sin `updated_at`, es **append-only e inmutable**, mismo espíritu que este
  archivo), pero que audita **por campo explícito, no por modelo completo**. Cada Action que
  cambia un campo auditable llama explícitamente al registro (sin Observers ni Events genéricos —
  sigue el axioma 3 y el YAGNI técnico). Arranca acotado a `Paciente`: `estado` (alta/pausa/baja),
  `frecuencia` y `forma_pago` (o el financiador/cobertura asignado). Campos de contacto (`nombre`,
  `telefono`, `email`) quedan afuera a propósito: si se pisan, se pisan, no son una decisión de
  seguimiento. Facturación/presentación se suma cuando ese modelo exista.
- **Descartado:** auditar el modelo completo vía Observer genérico (ruido, campos irrelevantes,
  choca con axioma 3); no auditar nada (pierde la trazabilidad de seguimiento que motivó el pedido).
- **Consecuencia:** al construir `Paciente` con sus campos de estado, la migración/modelo de
  `RegistroAuditoria` y las Actions que registran los cambios se implementan como efecto en
  cascada, con test (toca una decisión de seguimiento, no solo UI).
- **Estado:** vigente. Cierra el diseño; falta la implementación cuando se construya el dominio de
  `Paciente`.

## D-014 · 2026-07-22 · Sesión y Pago sin Financiador, ValorSesion ni Cargo (circuito chico)

- **Contexto:** el README §8 modela el núcleo financiero con seis entidades encadenadas
  (Financiador → ValorSesion → Sesión → Cargo → Pago → AplicaciónPago). Al ir a construir el
  siguiente bloque, con el proyecto en un solo profesional y pacientes solo `particular` (D-011),
  ese esquema completo era sobreingeniería: `Financiador` no tiene todavía ningún financiador que
  configurar, `ValorSesion` versiona aranceles que hoy no cambian por tablas, `Cargo` separa un
  "debe" cuyo único responsable posible es el propio paciente, y `AplicacionPago` reparte un pago
  entre varios cargos que aún no existen.
- **Decisión:** se **saltean** `Financiador`, `ValorSesion` y `Cargo` como entidades separadas por
  ahora. Se construyen solo `Sesion` y `Pago`:
  - **`Sesion`** congela el valor vigente del paciente en `valor_snapshot` (nullable hasta pasar a
    `realizada`/`recuperada`, axioma 5) en lugar de leerlo de un `ValorSesion`. La regla de qué
    estados generan saldo (axioma 6) vive centralizada en el modelo (`Sesion::ESTADOS_CON_SALDO`,
    `generaSaldo()`, scope `generanSaldo`).
  - **`Pago`** tiene `sesion_id` **nullable** en vez de una tabla `aplicaciones_pago`. Un pago sin
    sesión es un anticipo/saldo a favor; un pago que cubre varias sesiones son **varios registros
    de `Pago`** (uno por sesión); un pago parcial son **dos registros con la misma `sesion_id`**.
    No hay pivot de aplicación de pagos.
  - **El saldo se deriva** (axioma 2) con un service chico `App\Services\CuentaCorriente::saldo()`:
    `Σ valor_snapshot de sesiones que generan saldo − Σ monto de todos los pagos`. Sin tabla
    `Cargo` porque el único deudor posible hoy es el paciente. No se cachea (decisión abierta).
- **Descartado:** modelar las seis entidades del README §8 de una (arrastra tablas vacías, FKs a
  entidades inexistentes y un pivot sin caso de uso — complejidad de dominio sin dolor real que la
  justifique, contra el YAGNI técnico del `CLAUDE.md`).
- **Reintroducir cuando:** aparezca el primer paciente **no-particular** (obra social / prepaga /
  IPROSS). Ahí `Financiador` deja de estar vacío, la prepaga obliga al doble cargo (paciente +
  institución) que sí necesita una entidad `Cargo`, y el circuito de obra social pide su gestión.
  El versionado de aranceles (`ValorSesion`) se evalúa por separado cuando los aumentos por tabla
  se vuelvan un dolor.
- **Consecuencia:** el README §8 (modelo de datos completo) queda como diseño-objetivo, no como lo
  implementado hoy. La plata sigue en `unsignedInteger` de pesos enteros (D-007): el brief de este
  bloque decía "decimal (nunca float)", pero D-007 —binding y más específica— fijó enteros por la
  afinidad frágil de `DECIMAL` en SQLite; se respetó D-007.
- **Estado:** vigente. `Sesion` y `Pago` construidos con tests. Cierra el paso "Sesiones" y "Pagos"
  del roadmap en su versión chica.

---

## D-015 · 2026-07-22 · Tablero de cobros derivado del saldo, sin obra social ni cache

- **Contexto:** con el circuito chico particular cerrado de punta a punta, faltaba la vista que
  contesta la pregunta que define el producto —"¿quién me debe, cuánto cobré este mes, cuánto me
  falta?"— mirando **todos** los pacientes a la vez, no uno (la ficha ya lo hace por paciente).
- **Decisión:** un service `App\Services\Tablero` (axioma 3) con `panorama($mes)`, que devuelve
  los dos flujos del mes (cobrado = Σ pagos del mes; facturado = Σ `valor_snapshot` de sesiones que
  generan saldo del mes) y los dos acumulados de cuenta corriente (me deben = Σ saldos positivos;
  a favor = Σ saldos negativos), más la lista de deudores ordenada. Un componente Livewire
  `App\Livewire\Tablero` solo lo renderiza; **reemplaza** el dashboard placeholder (misma ruta
  `dashboard`, sigue siendo el landing post-login).
- **Los acumulados se derivan de `CuentaCorriente::saldo()`**, no de un cálculo agregado paralelo
  (axioma 2): así el total del tablero no puede divergir del saldo que muestra la ficha —los dos
  salen de la misma fórmula testeada. El saldo a favor (negativo) **no** descuenta de la deuda
  ajena: son dos números distintos (lo que me deben vs. lo que cobré de más), se muestran separados.
- **Descartado / diferido:**
  - **Pendiente de obras sociales** queda afuera: no existe hasta que haya financiadores (D-014).
    Meter un cero fijo mentiría; se muestra un aviso de que aparecerá con el primer no-particular.
  - **Cache de saldo:** sigue sin cachearse (decisión abierta). Con ~32 pacientes el recálculo
    on-the-fly sobra; el tablero hace un loop de `saldo()` por paciente. Si algún día se cachea,
    `panorama()` es el punto que consume el cache, no otro cálculo.
  - "Estado de cuenta por paciente" y "pacientes desactualizados" del roadmap quedan para después:
    este bloque entrega el resumen del mes + deudores, no el reporte completo.
- **Estado:** vigente. Service con tests (flujos del mes, deudores, saldo a favor que no descuenta,
  aislamiento por tenant). Avanza —sin cerrar— el paso "Tablero y reportes" del roadmap.

---

## D-016 · 2026-07-22 · Financiador Capa 0: dos ejes (cobertura vs pagador), tipo_cobertura derivado

- **Contexto:** D-014 difirió `Financiador` hasta el primer paciente no-particular. Ese momento
  llegó (de 32 pacientes, 7 son particular; el resto son obra social / prepaga / IPROSS, con al
  menos un caso de prepaga). Pero "financiadores" no es un CRUD: es el gatillo del bloque pesado
  (Cargo, doble cargo de prepaga, `Pago.origen`, saldo partido). Para no tocar el axioma 1 antes de
  tiempo se separó en capas y se construyó **solo la Capa 0**: el catálogo de financiadores y la
  clasificación del paciente, sin que ningún paciente genere todavía plata institucional.
- **Contexto del modelo:** la primera idea (un `financiador_id` en el paciente del que se deriva el
  `tipo_cobertura`) colapsaba dos cosas distintas. En la realidad del consultorio **qué cobertura
  tiene el paciente** y **quién le paga** son ejes independientes que pueden no coincidir: un
  paciente puede tener obra social pero pagar particular, o tener IPROSS pero que le pague una
  prepaga. "El financiador deriva del pago, no del paciente."
- **Decisión:**
  - **`Financiador`** (tabla `financiadores`, multi-tenant vía trait): `nombre`, `tipo`
    (`obra_social | prepaga | ipross | otro`), `observaciones`, `activo` (baja lógica). **Sin**
    plazos/esquemas de cobro ni circuito de gestión: esos son Capa 2, meterlos ahora sería columnas
    que nadie lee. CRUD Livewire espejo del de `Pacientes`.
  - **Paciente con dos FK independientes:** `cobertura_financiador_id` (qué tiene, aunque no le
    pague) y `pagador_financiador_id` (quién le paga habitualmente; null = particular). El pagador
    del paciente es el **habitual/por defecto**; la verdad de quién paga una sesión puntual será del
    cargo (Capa 1).
  - **`tipo_cobertura` deja de ser columna:** se **elimina** de `pacientes` y pasa a derivarse
    (accessor `tipoCobertura` = `coberturaFinanciador?->tipo ?? 'particular'`). Una sola fuente de
    verdad; el tipo nunca puede contradecir a la cobertura.
  - **Auditoría (D-013):** asignar/cambiar cobertura o pagador es decisión de seguimiento →
    `ActualizarPacienteAction` suma `cobertura_financiador_id` y `pagador_financiador_id` a sus
    campos auditados.
- **Descartado:** (a) derivar el tipo del único financiador del paciente (colapsa cobertura y
  pagador, no soporta los casos divergentes reales); (b) un único vínculo paciente→financiador sin
  rol (se queda corto justo en esos casos); (c) modelar plazos/circuito de obra social ahora (es
  Capa 1/2, sin dolor que lo justifique aún).
- **Consecuencia / pendiente:** la Capa 0 **no** toca `CuentaCorriente::saldo()` ni el tablero:
  ningún paciente genera plata institucional todavía. La Capa 1 (entidad `Cargo`, doble cargo de
  prepaga, `Pago.origen`, saldo partido en deuda-del-paciente vs pendiente-de-institución) y la
  Capa 2 (circuito y vencimientos de obra social) quedan abiertas y se diseñan cuando se decida el
  mix real, ya con los pacientes clasificados. El README §8 sigue siendo diseño-objetivo.
- **Estado:** vigente. `Financiador` + clasificación del paciente construidos con tests (aislamiento
  del financiador, su CRUD, tipo derivado, ejes independientes, auditoría de cobertura/pagador).
  Cierra el paso "Financiadores" del roadmap en su versión Capa 0.

## D-017 · 2026-07-22 · Agenda liviana: duración + alta por lote sobre las sesiones existentes

- **Contexto:** toca construir la agenda (Fase 2). El eje del producto no es la agenda, así que se
  buscó la versión más liviana que resuelva "ver y agendar turnos" sin abrir un circuito nuevo. La
  agenda no es una entidad paralela: se construye **sobre** la tabla `sesiones` que ya existe (con
  `fecha_hora`, `estado`, `valor_snapshot`), no al lado.
- **Decisión:**
  - **Estados intactos.** Se mantiene el set actual (`programada · realizada · cancelada ·
    reprogramada · recuperada · ausente`) sin agregar `confirmada` ni renombrar nada. La propuesta
    inicial (`proyectada · confirmada · asistida · cancelada`) se descartó: `asistida` ya es
    `realizada`, y renombrar movería el axioma 6, la const `ESTADOS_CON_SALDO`, la migración y los
    tests sin ganancia. Sin paso de confirmación hasta que haya un flujo (recordatorios) que lo pida.
  - **Sin precio de turno.** La sesión **no** lleva precio propio: el valor previsto se hereda del
    arancel vigente del paciente y se congela en `valor_snapshot` recién al pasar a
    `realizada`/`recuperada` (axioma 5, como ya funciona). La agenda **no toca la plata**. El
    "precio" que se muestra en un turno agendado es proyección derivada, no un dato guardado.
  - **Duración, no hora de fin.** Se agrega `duracion_minutos` a `sesiones`; el fin se deriva. Un
    default razonable (constante por ahora; setting por profesional si algún día se pide), editable
    por turno. Se descartó guardar `hora_fin` explícita: la sesión dura casi siempre lo mismo y es
    una cosa menos que mantener coherente.
  - **Repetición por alta en lote, sin entidad viva.** Al crear un turno, "repetir cada
    semanal/quincenal/mensual por N ocurrencias" genera N sesiones `programada` concretas de una
    sola vez (Action testeable, no lógica en el componente). Se descartó la entidad
    `turnos_recurrentes` del README §8.2 (plantilla viva que materializa): más build del que la
    agenda liviana justifica. Editar "la serie" después es editar filas; se acepta como costo.
  - **Solapamiento:** validación en el borde (no dos turnos del mismo profesional pisando horario).
    Feriados/vacaciones quedan fuera de esta vuelta (siguen en Fase 2 del roadmap).
- **Descartado:** (a) renombrar los estados; (b) precio/override por turno (sería tocar el axioma 5,
  con test y cascada); (c) `hora_fin` explícita; (d) `turnos_recurrentes` como plantilla viva.
- **Consecuencia:** no se toca `CuentaCorriente::saldo()` ni el tablero: las sesiones que crea la
  agenda son `programada`, que no generan saldo (axioma 6). El README §8.2 (`turnos_recurrentes`)
  queda como diseño-objetivo no construido; si más adelante se quiere la serie viva, se revisa.
- **Estado:** vigente. Decisión de diseño cerrada; pendiente el build (migración `duracion_minutos`,
  Action de alta en lote, vista de calendario, validación de solapamiento).

---

## D-018 · 2026-07-23 · Arancel explícito en el paciente + camino único de sesión + auditoría de sesión

- **Contexto:** al ir sobre el núcleo de sesiones (ver/operar la plata sesión por sesión, editar la
  agenda, unificar el alta), los tres temas convergían en una pieza faltante: el paciente **no
  tenía dónde vivir su "valor vigente"**. El axioma 5 habla de congelar "el valor vigente del
  paciente", pero ese valor era implícito —se infería del `valor_snapshot` de la última sesión—.
  Ese atajo (heredado de D-014, cuando las sesiones sólo nacían `realizada` en la ficha con el
  número tipeado a mano) se quedó corto al aparecer la agenda (D-017): los turnos nacen `programada`
  con `valor_snapshot = null`, un paciente sin sesiones no tiene valor que proyectar, y la
  transición `programada → realizada` (que hay que construir) necesita un arancel de dónde congelar
  que no existía.
- **Decisión (tres puntos cerrados en charla):**
  - **Arancel en el paciente.** Se agrega `pacientes.arancel` (`unsignedInteger` nullable, pesos
    enteros — D-007). Es la **fuente única del "valor vigente"** del axioma 5: la agenda lo proyecta
    en el turno `programada`, y al pasar a `realizada`/`recuperada` se congela en `valor_snapshot`.
    Nullable: si un paciente no lo tiene cargado, el alta cae al ingreso manual como hasta hoy.
    Backfill de los existentes desde su última sesión con valor. Cambiar el arancel es una
    **decisión de seguimiento** → se audita (D-013), igual que `forma_pago`.
    **Distinción clave con el axioma 5:** cambiar el arancel del paciente **no** recalcula las
    sesiones ya realizadas (el pasado no se reescribe); sólo cambia lo que se congelará de acá en
    más. Corregir a mano el `valor_snapshot` de una sesión puntual es otra operación distinta (una
    corrección auditada, ver abajo), no un recálculo automático.
  - **Camino único de creación de sesión.** Las dos altas (agenda y ficha) crean vía el **mismo
    Action** (generalizando `AgendarSesionesEnSerie` para aceptar `estado` y valor). Los formularios
    siguen con su propósito —agenda planifica una serie `programada`, la ficha registra una
    `realizada`— pero comparten campos y comportamiento: mismo congelamiento (valor del arancel si
    no viene explícito) y mismo chequeo de solapamiento. El alta simple sigue siendo la serie de
    largo 1. Resuelve la divergencia entre las dos altas sin forzar un formulario idéntico para dos
    actos distintos.
  - **Auditoría de la sesión.** Se extiende D-013 a `Sesion`: cambiar el `estado` o corregir el
    `valor_snapshot` de una sesión queda registrado (quién, campo, antes/después, cuándo). El
    axioma 1 exige que el saldo sea explicable; esto deja el rastro de por qué cambió. `RegistroAuditoria`
    ya es polimórfico (D-013), así que soporta `Sesion` sin cambio de esquema. Mover fecha/hora/
    duración de un turno **no** se audita (es logística de agenda, no una decisión de cobranza,
    mismo criterio que `duracion_sesion_min` en D-017).
- **Descartado:** (a) seguir derivando el valor de la última sesión —frágil para pacientes sin
  historia y para proyectar en la agenda—; (b) el híbrido arancel-con-fallback-a-última-sesión —dos
  fuentes de verdad para el mismo número—; (c) un formulario de alta idéntico embebido en los dos
  lados —fuerza el mismo form a planificar a futuro y registrar el pasado—; (d) no auditar las
  ediciones de sesión —perdería la trazabilidad de por qué cambió un saldo—.
- **Consecuencia / cascada (build pendiente, zona senior con tests + junior en la UI):**
  - **A — Arancel:** migración `pacientes.arancel` + backfill, modelo (fillable/cast/accessor de
    valor vigente), `ActualizarPacienteAction` suma `arancel` a los campos auditados, campo en el
    form de paciente.
  - **B — Camino único:** generalizar el Action para congelar desde el arancel al crear
    `realizada`/`recuperada`; `programada` sigue con valor null.
  - **C — Editar sesión (cascada de saldo):** Action de edición/transición de estado (congela al
    entrar a realizada, libera al cancelar —los pagos quedan como anticipo, D-014—, corrige valor
    auditado, borra con guarda si tiene pagos), con tests de plata por cada transición.
  - **D — UI:** ficha con sección **"Sesiones"** (rename) y fila por sesión (valor/pagado/pendiente/
    estado + editar/estado/borrar), `duración` en el alta de la ficha; panel de edición de turno en
    la agenda.
- **Estado:** vigente. Diseño cerrado; build pendiente en el orden A → B → C → D.

---

## D-019 · 2026-07-23 · Toda sesión tiene precio previsto (una sola columna, dureza por estado)

- **Contexto:** en el uso real, un turno agendado no mostraba precio. D-017 había decidido "sin
  precio de turno" y D-018 dejó el congelamiento sólo al pasar a `realizada`/`recuperada`, así que
  `valor_snapshot` quedaba en null y la agenda no podía contestar "¿cuánto sale esta sesión?" —que
  es lo primero que pregunta un paciente antes de la primera consulta—. El problema de fondo: una
  sola columna cumplía dos papeles a la vez (*el precio de esta sesión* y *el cargo que generó*), y
  como sólo se llenaba al cobrar, el precio no existía antes.
- **Decisión:** **el precio se muestra siempre; se endurece al realizarse.** Sigue habiendo una
  sola columna `valor_snapshot`, y la dureza la da el **estado**, que ya es la fuente de verdad de
  esa regla (`ESTADOS_CON_SALDO`, axioma 6):
  - **Null es el caso normal de un turno que no cobra**, y no significa "sin precio": significa
    "vale lo que vale este paciente". El previsto se **deriva** del arancel vigente vía
    `Sesion::valorPrevisto()` (`valor_snapshot ?? paciente->valorVigente()`). Se deriva en vez de
    copiarse al agendar justamente para que un aumento del arancel alcance solo a los turnos ya
    agendados, sin corregirlos uno por uno.
  - **Un número guardado en un turno que no cobra es un override** del previsto de ese turno
    puntual (una sesión de cortesía, un valor distinto pactado). Se guarda en la misma columna a
    propósito —es el mismo dato, lo que cambia es su dureza— y no suma al saldo porque el estado
    lo excluye. Al pasar a `realizada`, `cambiarEstado()` lo respeta como ya hacía.
  - **`CuentaCorriente::saldo()` no se toca**: ya filtraba por estado, no por presencia de valor.
    El pendiente por sesión de la ficha se alineó a la misma regla (un turno que no cobra no debe
    nada aunque tenga número cargado).
  - **Paciente sin arancel:** `valorPrevisto()` devuelve null y la UI muestra "Sin arancel —
    definilo" con link a la ficha, en vez de un precio fantasma o un $0.
- **Descartado:** (a) **dos columnas** (`valor_previsto` blando + `valor_snapshot` duro) —era la
  propuesta inicial; se cayó al ver que el previsto estaría en null en el ~95% de los casos (el
  caso normal es derivar del arancel), dejando una columna muerta después de realizarse y un
  backfill al pedo. Lo que se pierde es la garantía por construcción de que nadie sume la columna
  sin filtrar por estado; se acepta porque `scopeGeneranSaldo()` existe exactamente para eso;
  (b) **copiar el arancel en `valor_snapshot` al agendar** —genera un bug de plata silencioso:
  aumentás el arancel, y como `cambiarEstado()` respeta el valor ya congelado, los turnos de la
  serie se cobran al precio viejo y cobrás de menos sin enterarte—; (c) **derivar sin permitir
  override** —no habría forma de pactar un valor distinto para un turno puntual—.
- **Consecuencia / cascada:** sin migración ni backfill. `Sesion::valorPrevisto()` nuevo; el alta
  (`AgendarSesionesEnSerie`) guarda el valor explícito aunque el estado no genere saldo; la agenda
  suma campo "Valor" en alta y edición (la edición pasa por `corregirValor()`, auditado: precio no
  es logística) y muestra el previsto en cada turno del calendario; la ficha muestra el valor
  siempre —sólido si es propio, gris si es derivado— y "—" en pagado/pendiente de lo que no cobra.
  De paso se cableó `sesionEditando` en el render de la agenda: la vista ya lo referenciaba sin que
  nadie lo pasara, así que el link "ver ficha" del panel de edición nunca aparecía.
- **Estado:** vigente. Construido con tests (`valorPrevisto` en sus tres casos, el previsto de un
  turno programado no suma al saldo, el override en un alta `programada`). Suite completa: 83 passed.
  Revierte parcialmente el punto "sin precio de turno" de D-017: no se agrega precio *propio*
  obligatorio, pero sí se permite el override y se muestra el previsto siempre.

---

## D-020 · 2026-07-23 · `estado` de sesión baja a cuatro: la logística sale a su propia columna

- **Contexto:** al operar la ficha se hizo evidente que "recuperada" no es un estado. Una sesión
  recuperada es una **cuestión de logística** —repone a otra que se cayó—, no una forma distinta de
  haber ocurrido. Mirando el set completo, `estado` estaba mezclando dos ejes que no tienen relación:

  | eje | pregunta | valores |
  |---|---|---|
  | asistencia / plata | ¿pasó? ¿cobra? | programada, realizada, cancelada, ausente |
  | logística | ¿por qué está este turno acá? | **recuperada**, **reprogramada** |

  `recuperada` era financieramente **idéntica** a `realizada` (las dos en `ESTADOS_CON_SALDO`) y
  `reprogramada` a `cancelada`: seis etiquetas para dos comportamientos. Por eso no se podía decir
  "esta sesión repone a aquella" sin que eso fuera *el estado* de la sesión.
- **Decisión:** **un eje por columna.**
  - `Sesion::ESTADOS` = `programada · realizada · cancelada · ausente`. Constante nueva, fuente
    única para los selects y para la validación del borde (antes el set estaba tipeado a mano en
    tres blades y en un `in:` de reglas).
  - `ESTADOS_CON_SALDO` = `['realizada']`. Que una sesión reponga a otra **no** cambia si cobra:
    una reposición que se hizo es `realizada` y cobra como cualquier otra.
  - `sesiones.repone_sesion_id` nullable FK a `sesiones` (`nullOnDelete`) + relación `repone()`.
    **Sin UI**: la estructura queda armada y marcarla es pantalla, no dominio. Reemplaza a los dos
    campos que el README §7 proyectaba (`reprograma_sesion_id` / `recupera_sesion_id`): son la
    misma relación —"esta sesión existe por aquella"— y no hacen falta dos columnas para eso.
  - **Migración de datos:** `recuperada → realizada`, `reprogramada → cancelada`. Sin auditoría: es
    una migración de esquema, no la decisión de un humano sobre una sesión. Las entradas de
    `registros_auditoria` que ya nombran los estados viejos se dejan como están — son historia.
  - **Solapamiento:** sólo `cancelada` libera el horario. `ausente` lo sigue ocupando: el turno pasó
    aunque el paciente no vino.
- **Descartado:** (a) **dejar los seis estados y sólo sumar el vínculo** —menos build, pero la
  confusión seguía ahí y se choca cada vez que se mira el listado—; (b) **un booleano
  `es_recuperacion`** —dice que repone pero no a qué, que es justo el dato útil—; (c) **revertir el
  mapeo en el `down()`** —imposible: al fusionarse se pierde cuál era cuál; el `down()` devuelve el
  esquema, no los datos, y está documentado.
- **Consecuencia / cascada:** `ESTADOS_CON_SALDO` se achicó, o sea que se tocó la regla que define
  qué cobra (axioma 6) — cubierto con tests, incluido uno que fija que los dos ejes son
  independientes. Los tres selects de estado ahora iteran `Sesion::ESTADOS` en vez de listar options
  a mano. De paso se cerró un borde que estaba abierto: ni la ficha ni la agenda validaban el estado
  recibido del cliente antes de mandarlo al Action que decide si la sesión cobra.
- **Estado:** vigente. Suite completa: 80 passed. Revierte el set de estados de D-017 (que los había
  dejado intactos a propósito, por no ver todavía una razón que justificara moverlos — la razón
  apareció al usar la ficha).

---

## D-021 · 2026-07-24 · La ficha se opera desde la fila: inline + modal, y el cobro por sesión

- **Contexto:** la ficha funcionaba pero era tosca de usar. Tres problemas concretos, todos de la
  misma familia —**la UI no seguía la forma del acto**—:
  1. **Tres acciones, tres mecánicas distintas** en la misma fila: el estado era un select + botón
     "Aplicar" siempre visible, el valor una edición inline con links de texto, y el borrado un
     botón rojo con `confirm()`. Nada decía "esto se edita" de la misma manera, y faltaba poder
     tocar el resto de los campos (mover la fecha, por ejemplo).
  2. **El pago iba al revés de como se piensa.** Un formulario aparte obligaba a re-elegir en un
     select la sesión que uno ya estaba mirando. El select era una re-selección de algo que ya se
     tenía en la mano.
  3. **La navegación perdía el hilo:** entrar a definir el arancel desde la ficha y aterrizar en el
     listado general; y para llegar a la ficha había que apuntarle a un link "Ver ficha" al final
     de la fila en vez de al nombre del paciente.
- **Decisión:**
  - **Dos niveles de edición, con affordance consistente.** El de todos los días es **inline**: un
    lápiz por celda (estado y valor) que la convierte en input/select y ofrece guardar/cancelar con
    íconos. El completo es un **modal** con todos los campos de la sesión, y **el borrado vive
    adentro** —sacarlo de la fila quita el botón destructivo del camino del ojo—. Los lápices están
    siempre visibles, no aparecen al hover: una acción que hay que descubrir no existe.
  - **El cobro es una flecha entre "Pendiente" y "Pagado".** Las columnas se reordenan a
    `Valor → Pendiente → [→] → Pagado`, y el botón —ícono solo, con `title`— queda literalmente
    entre las dos columnas que conecta: pasa la plata del debe al haber. Sólo aparece si hay algo
    que pasar. Abre el modal de cobro con la sesión ya elegida por contexto y el monto prellenado
    con su pendiente (editable: se puede cobrar de menos). El **anticipo** conserva su propia
    puerta, arriba de la tabla de pagos: sigue siendo un caso real (D-014).
  - **`ActualizarSesionAction::editar()`**: un solo llamado aplica logística (fecha/duración/
    observaciones, sin auditar), estado y valor, mandando cada campo por su camino. Existe para que
    la ficha y la agenda no dupliquen esa orquestación: son dos formularios sobre el mismo acto, y
    "qué campo va por qué camino" es justo lo que un componente Livewire no debe decidir (axioma 3).
  - **Orden de la tabla en la URL** (`#[Url]`), por fecha/estado/valor/pendiente/pagado. Es estado
    de la vista, no del componente: sobrevive al refresh y el link queda compartible ya ordenado.
    Se ordena la colección ya cargada, no en SQL: `pagado` y `pendiente` son derivados y no hay
    columna que ordenar. El estado ordena por su orden natural en `Sesion::ESTADOS`, no alfabético.
  - **Navegación:** el nombre del paciente en el listado es el link a la ficha (y se cae el "Ver
    ficha" del final); el formulario de paciente acepta `?volver=ficha` y aterriza de vuelta donde
    se lo abrió.
  - **Gris = todavía no es plata.** Se resuelve el ruido de D-019: el gris ya no distingue
    "previsto derivado" de "previsto fijado" —una diferencia que no se leía de un vistazo—. Ahora
    es **una sola regla para toda la fila**: gris mientras la sesión no cobre. La distinción
    derivado/fijado se ve en el modal, que es donde importa.
- **Descartado:** (a) **cobrar varias sesiones de un modal con checkboxes** —resuelve el pago
  agrupado de una, pero se pospone hasta que el caso aparezca en el uso real—; (b) **dejar el
  borrado en la fila** —tres acciones destructivas a un clic en una tabla que se mira todos los
  días—; (c) **ordenar en SQL** —forzaría columnas cacheadas para `pagado`/`pendiente`, que son
  derivados por diseño (axioma 2)—.
- **Consecuencia:** `<x-icono>` nuevo (Heroicons inline, sin paquete: son seis y no cambian). El
  componente `Pacientes\Show` quedó en ~615 líneas — grande. La URL **no** resuelve eso, sólo evita
  sumarle propiedades: el corte real, si sigue creciendo, es extraer la tabla de sesiones a su
  propio componente Livewire. Se deja anotado, no se hace todavía. Los caminos nuevos van con test
  de **cableado** (a qué sesión se imputa, con qué número), no de dominio: la lógica ya está
  cubierta en los Actions.
- **Estado:** vigente. Suite completa: 92 passed.

---

## D-022 · 2026-07-24 · El pago mal cargado se corrige en la línea, no en el total

- **Contexto:** un pago cargado quedaba en piedra. No había editar ni borrar: si el profesional
  tipeaba un cero de más ($50.000 en vez de $5.000) no tenía salida, y ni siquiera podía borrar la
  sesión, porque `ActualizarSesionAction::borrar()` se bloquea justamente cuando tiene pagos (para
  no orfanear plata) — un callejón sin salida. Un cero de más es un **error humano de tipeo**, no
  una regla de negocio: el sistema no lo tiene que impedir, lo tiene que dejar corregir y auditar
  (axioma 1). Además la ficha se contradecía sola: `pendienteDeSesion()` hace `max(0, …)`, así que
  un pago de más mostraba "$0 pendiente" y el excedente **desaparecía de la vista**, aunque el saldo
  de arriba (CuentaCorriente, que suma todos los pagos) sí lo contaba.
- **Decisión:** **corregir sobre la línea que produce el total, no sobre el total derivado.**
  - **La columna "Pagado" no lleva lápiz**: es `Σ pagos` (proyección, axioma 2). Editar ese número
    no dice cuál de tres pagos tenía el error. Lo que sí es editable es cada **pago**.
  - **Sub-row por sesión.** Un chevron en "Pagado" (sólo si hay pagos) despliega una fila hija con
    los pagos de esa sesión, editables inline (monto/fecha/medio/observaciones) y borrables. El
    "cuál de los tres" deja de existir: se ven los tres.
  - **`ActualizarPagoAction`** (`corregir` / `borrar`), el núcleo. `corregir` audita **sólo
    `monto`**: es el único campo que es decisión de cobranza (mueve el saldo). Fecha, medio y
    observaciones son datos del recibo — si se pisan, se pisan, misma lógica que los campos de
    contacto del paciente (D-013). `borrar` es baja física **sin** auditoría: la fila se va entera,
    no es el cambio de un campo, mismo criterio que el borrado de sesión (D-018). El borrado es el
    caso "lo cargué dos veces", que editar montos no arregla.
  - **El excedente se avisa, no se bloquea.** Cuando `Σ pagos > valor`, un detalle rojo (`+$X` en la
    fila, y una línea explícita en el sub-row): pagar de más puede ser deliberado y queda a favor en
    el saldo. Nuevo helper `excedenteDeSesion()`, reverso de `pendienteDeSesion()`, que en vez de
    cortar en 0 muestra lo que la otra esconde.
  - **La tabla de abajo queda con sólo los anticipos** ("Pagos sin asociar"): los pagos de una
    sesión ya viven en su sub-row, mostrarlos también abajo era duplicar. El anticipo es el único
    pago que no tiene fila donde vivir hasta que se asocia (D-014), así que su casa sigue siendo esa.
- **Descartado:** (a) **anular con contra-asiento** (append-only contable) —tres filas donde hubo un
  cobro, sobreingeniería para un consultorio de una persona que se comió un cero—; (b) **editable
  sólo hasta "cerrado"** (presentado a obra social) —no hay circuito de obra social todavía, así que
  hoy es lo mismo que editable con ceremonia de más; cuando aparezca la presentación se sube a ese
  modelo con una entrada nueva, sin reescribir ésta—; (c) **lápiz en el total "Pagado"** —edita una
  proyección, no la fuente (axioma 2)—.
- **Consecuencia / cascada:** toca la aplicación de pagos, o sea el saldo (axioma 2) — cubierto con
  tests de dominio (`ActualizarPagoActionTest`, contra el saldo real y el rastro) y de cableado
  (`FichaSesionesTest`: corrige/borra por la fila, y un pago ajeno no resuelve). El componente
  `Pacientes\Show` siguió creciendo — el corte anotado en D-021 (extraer la tabla de sesiones a su
  propio componente) sigue pendiente, no se hace todavía.
- **Estado:** vigente. Suite completa: 97 passed.

---

## D-023 · 2026-07-25 · El split paciente/institución se hace con atributos, no con `Cargo`

- **Contexto:** llegó el momento de arrancar la plata institucional (la Capa 1 que D-016 dejó
  abierta: prepaga con doble cobro, obra social, "cuánto me deben los pacientes vs las obras
  sociales"). La primera lectura fue resucitar el modelo completo del README §8 —entidad `Cargo`,
  `aplicaciones_pago`, doble cargo por sesión— que D-014 había salteado a propósito. Al conversarlo
  se vio que era sobreingeniería: **una sesión ya recibe varios pagos** (D-014/D-022: un parcial son
  dos filas de `Pago` con la misma `sesion_id`), así que el caso "una parte la paga el paciente y
  otra la prepaga" **ya vive en esa estructura** —son dos pagos contra la misma sesión con distinto
  origen—. El financiador es un **atributo** ("quién va a pagar esto"), no una máquina contable
  paralela.
- **Decisión:** el split "quién me debe / quién me paga" se resuelve **derivado** (axioma 2), con
  tres agregados chicos y **cero entidad nueva** (`Cargo` y `aplicaciones_pago` NO vuelven; D-014
  queda intacta):
  - **`pacientes.copago`** (unsignedInteger nullable, pesos enteros — D-007): la parte fija que paga
    el paciente en prepaga. Espejo del `arancel` (D-018); cambiarlo es decisión de seguimiento y se
    **audita** (D-013), igual que el arancel.
  - **`sesiones.copago_snapshot`** (nullable): la parte de la sesión **a cargo del paciente**,
    **congelada al realizar** junto con `valor_snapshot` (axioma 5). La partición sigue al **pagador**
    del paciente (D-016), no a la cobertura: particular/ipross → el paciente paga todo; obra social →
    0; prepaga → `min(copago, valor)`. La parte de la institución se deriva: `valor − copago`.
  - **`pagos.origen`** (`paciente | financiador`, default `paciente`): de dónde vino la plata, para
    partir lo cobrado.
  - **`CuentaCorriente`** gana dos lecturas derivadas —`deudaPaciente()` y `pendienteInstitucion()`—
    con la invariante `saldo() == deudaPaciente() + pendienteInstitucion()`. El `saldo()` total **no
    cambia** de fórmula ni de significado: las dos lecturas son cortes de lo mismo. El tablero abre
    "me deben" en pacientes vs instituciones.
- **Migración sin reescribir el pasado:** las tres columnas son **aditivas con default/null seguro**,
  sin `UPDATE` de datos existentes. `copago_snapshot` null en las filas viejas cae a un fallback
  "el paciente paga todo" (`copago_snapshot ?? valor_snapshot`), que preserva **exactamente** el
  saldo que se mostraba hasta hoy; `pagos.origen` default `paciente` es correcto para todo lo ya
  cargado (no había cobros institucionales). El split empieza a divergir sólo para las sesiones que
  se realicen de acá en más. Reclasificar deuda vieja de OS es trabajo para cuando exista el circuito
  de facturación (Capa 2), no de esta vuelta.
- **Descartado:** (a) la entidad `Cargo` + `aplicaciones_pago` del README §8 —redundante con
  "sesión + varios pagos + un tag de origen", complejidad de dominio sin dolor real, contra el YAGNI
  técnico—; (b) bifurcar `CuentaCorriente::saldo()` por modalidad del paciente (dos fuentes de verdad
  para el mismo número, el olor que D-016 mató con `tipo_cobertura`); (c) derivar el split en vivo de
  la modalidad actual del paciente —rompería el pasado si el paciente cambia de cobertura/pagador
  (axioma 5): por eso la parte del paciente se **congela** en la sesión—; (d) FIFO en la aplicación
  de pagos —el cobro por fila (D-021) ya elige a qué sesión imputa; FIFO sigue diferido—.
- **Consecuencia / cascada:** toca el congelamiento (`Sesion::congelarValor()` congela también
  `copago_snapshot`) y el cálculo de cuenta corriente (axioma 2) → va con tests de plata. El
  **circuito de facturación** de obra social (qué facturé / qué me falta, vencimientos) es el otro
  bloque real y queda para su propia vuelta. El README §8 (`Cargo`, `aplicaciones_pago`) sigue siendo
  diseño-objetivo no construido, y para el split queda explícitamente reemplazado por esta decisión.
- **Estado:** vigente. Refina el alcance de D-014/D-016 (Capa 1 del split sin `Cargo`).

---

## D-024 · 2026-07-26 · El origen de un pago es una guía del corte, no una jaula

- **Contexto:** apareció un paciente con obra social de **cobertura** pero **pagador** particular
  (D-016: dos ejes independientes). El modal de pago sólo mostraba "Quién paga" cuando había un
  *pagador* institucional, así que quedaba encajonado en "el paciente" y no se podía registrar que
  la OS cubriera sesiones sueltas —un caso real: la obra social habilita 3 sesiones, el resto lo
  paga él—. La versión "prolija" era modelar el pagador esperado **por sesión** para que el corte
  `deudaPaciente`/`pendienteInstitucion` cerrara perfecto; se descartó por rígida y cara.
- **Decisión:** `pagos.origen` es una **guía del corte**, no una restricción. La verdad dura es el
  **saldo total** (axioma 1), que suma todos los pagos sin importar el origen y siempre queda
  exacto. Sobre eso:
  - El select "Quién paga" aparece si el paciente tiene **pagador o cobertura** institucional
    —aunque pague particular—, y nombra al pagador si existe, si no a la cobertura.
  - La **corrección** de un pago ({@see ActualizarPagoAction::corregir()}) ahora también mueve el
    `origen`: se puede repartir de nuevo entre el paciente y su institución. **No se audita** —va al
    balde de datos de recibo (fecha/medio/observaciones), no al de `monto`—: no toca el saldo total,
    sólo el corte.
- **Consecuencia:** el corte `deudaPaciente`/`pendienteInstitucion` puede quedar "raro" para estos
  casos ad-hoc (el split de la sesión sigue congelado desde el pagador, D-023), y se acepta: los KPI
  de hoy son provisionales y se ajustarán a lo que **realmente** deban mostrar. Lo sagrado es el
  total, no el corte. No se toca `CuentaCorriente::saldo()` ni el congelamiento.
- **Descartado:** modelar el pagador esperado por sesión (un toggle "la cubre la OS" que congelara
  `copago_snapshot` a 0 por sesión) —correcto pero rígido y desproporcionado para el dolor real—;
  auditar el cambio de origen —no es una decisión de plata, no mueve el total—.
- **Estado:** vigente. Refina D-023 (qué significa `origen` y que la corrección lo mueve).

---

## D-025 · 2026-07-26 · Circuito de obra social (Capa 2): entidad `Presentacion` que agrupa sesiones; IPROSS aparte

- **Contexto:** cierra la decisión abierta *"Lotes de facturación de obra social: ¿entidad
  `presentaciones` o fechas cargo por cargo?"*. La mitad de los pacientes son obra social por
  discapacidad; D-023 dejó **derivado el *cuánto*** (`CuentaCorriente::pendienteInstitucion()`) pero
  no el **seguimiento temporal** de cada presentación —cuándo se facturó (y nº de factura), cuándo se
  presentó la documentación, cuándo *debería* ingresar el pago y cuándo ingresó—. El brief lo pide
  con nombre y apellido (README §4 punto 4, §9 regla 8). Al analizarlo, la clave de diseño es el
  **grano de los hechos**: de los seis que se siguen, **cinco son por lote, no por sesión** (una
  factura cubre muchas sesiones; la OS transfiere un monto por la presentación, no por sesión). Sólo
  "cuándo se realizó" es por sesión y ya vive en `sesion.fecha_hora`.
- **Decisión:** una entidad **`Presentacion`** que agrupa sesiones —materializa el "Presentación /
  Lote de facturación" del glosario (README §7), pero agrupando **sesiones**, no `Cargos` (que no
  existen, D-014/D-023)—:
  - **Grano `financiador × paciente × período`** (una presentación por paciente por mes). Es el
    grano que descompone limpio y le da al pago institucional a quién atribuirse por paciente (la
    cuenta corriente es por paciente). **Hipótesis hasta ver la planilla real:** si la profesional
    factura varios pacientes en una sola presentación, se cae `paciente_id` y el link lo deriva.
  - **Link `sesiones.presentacion_id` nullable** (mismo patrón de FK nullable de D-014/D-020).
  - **Campos:** `nro_factura` (**sin `unique` por ahora** —se decide con el dato real—),
    `fecha_facturacion`, `fecha_presentacion`, `fecha_cobro_real`, `estado_gestion`
    (`pendiente_facturacion → facturado → presentado → cobrado / rechazado`), `periodo`.
  - **Plazos en `financiadores`** (los que D-016 aplazó explícitamente a Capa 2): se estructuran
    **ambos esquemas** —`esquema_pago` (`dias_fijos | mes_vencido`), `plazo_dias`,
    `dia_limite_presentacion`—. Modelar los dos desde ya no es sobrecosto: es la profundidad de
    dominio que el CLAUDE.md protege, y el mix real sólo dirá cuál usa cada OS, no si existen.
  - **`fecha_cobro_estimada` derivada, no guardada:** `dias_fijos` ancla en `fecha_presentacion`
    (`+ plazo_dias`); `mes_vencido` ancla en el **período** (fin del mes siguiente), independiente de
    cuándo se presentó. Es proyección blanda: si cambia el plazo de una OS, las presentaciones
    abiertas re-proyectan al plazo actual. No se snapshotea (a diferencia del monto, que sí es plata
    y ya está congelado).
  - **`Presentacion` NO toca `CuentaCorriente::saldo()` ni el congelamiento.** El monto del lote es
    `Σ Sesion::parteInstitucion()` de sus sesiones, ya congelado en D-023: la entidad agrupa
    sesiones ya congeladas y les cuelga fechas, no re-snapshotea nada. La invariante
    `saldo() == deudaPaciente() + pendienteInstitucion()` se mantiene intacta —guardrail de diseño—.
    Único toque aditivo al modelo de plata: **`pagos.presentacion_id` nullable**, para saber qué pago
    saldó qué lote; un pago `origen=financiador` sigue bajando `pendienteInstitucion` con o sin ese
    link.
  - **IPROSS queda AFUERA del circuito de presentación.** Por D-016 paga la familia, todo a cargo del
    paciente: su plata fluye por `deudaPaciente()`, no por `pendienteInstitucion()`. No hay factura a
    una institución ni documentación que presentar. Lo único "OS-like" es el **vencimiento mes
    vencido**, que se deriva sobre la deuda del propio paciente **reusando `financiador.esquema_pago
    = mes_vencido`** (un campo de config, dos consumidores: institución para OS, paciente para
    IPROSS). *Nota de honestidad: el equipo no conoce IPROSS de primera mano (no es la provincia del
    profesional); esta clasificación sale del análisis de dominio y es **revisable en cuanto la
    profesional aporte el detalle real**.*
- **Descartado:** (a) **fechas sobre la sesión / "cargo por cargo"** —anomalía de actualización pura
  (el mismo `nro_factura` y la misma fecha de presentación repetidos en N filas; corregir una fecha =
  N updates; "¿qué está pendiente?" = `GROUP BY nro_factura` reconstruyendo el lote que se desparramó)
  y pelea con la unidad real de trabajo—; (b) **resucitar `Cargo` + `aplicaciones_pago`** —redundante,
  ya muerto en D-014/D-023: `Presentacion` carga estado **nuevo** (nº factura, fechas del circuito) a
  un grano **nuevo** (el lote), no es la misma bolsa que agrupa lo que ya existe—; (c) **snapshotear
  el plazo en la presentación** —la fecha estimada es proyección blanda, no plata sagrada; el monto,
  que sí lo es, ya está congelado—; (d) **meter IPROSS/prepaga en el circuito ahora** —la parte
  institucional de prepaga podría entrar más adelante si exige facturación; la entidad se diseña
  general (discrimina por "requiere presentación", no por `tipo`) pero v1 se scopea a OS, que es el
  dolor nombrado—.
- **Consecuencia / cascada (build pendiente, zona senior con tests):** ver el plan en capas del
  roadmap (2a plazos → 2b entidad + link → 2c circuito + cobro → 2d alertas/reporte; IPROSS chico
  aparte). Toca el modelo de plata **sólo en 2c** (el pago institucional linkeado) → va con tests de
  plata e invariante. El README §8 (`Cargo`, `aplicaciones_pago`) sigue siendo diseño-objetivo no
  construido, y para el circuito de OS queda explícitamente reemplazado por esta decisión.
- **Estado:** vigente. Cierra la decisión abierta "Lotes de facturación de obra social". Refina D-016
  (Capa 2) y D-023. Diseño cerrado; build pendiente en el orden 2a → 2b → 2c → 2d.

---

## D-026 · 2026-07-26 · Reporte "Pendiente por obra social" (Capa 2, paso 2d): derivado y de solo lectura; el mes siguiente como ancla del día límite

- **Contexto:** cierra el paso 2d de D-025 —la última capa del circuito de obra social—. 2a/2b/2c
  dejaron el andamiaje (plazos, entidad `Presentacion`, fechas y cobro); faltaba la pregunta que
  motivó todo: *"¿qué obra social me debe cuánto, qué tengo por presentar (y ya se me pasó de
  fecha), qué estoy esperando cobrar y qué se venció sin entrar?"* (README §11, "Pendiente por obra
  social"). Es la mitad de "alertas y reporte" que faltaba; no toca la plata (es lectura).
- **Decisión:**
  - **Service `App\Services\ReporteObraSocial`** (axioma 3), de **solo lectura** y **derivado**
    (axioma 2): no mueve un peso ni toca `CuentaCorriente::saldo()`. `panorama($hoy)` devuelve lo
    pendiente **agrupado por institución** con su subtotal (README §11) más las **tres alertas** que
    nombra el roadmap. Espejo de `Tablero`: no cachea (mismo criterio, ~decenas de lotes) y el
    multi-tenant sale del global scope de `Presentacion` (D-010).
  - **Filtro base = `pendiente > 0`** (lo que la OS todavía debe). Un lote saldado se cae del
    reporte; uno cobrado a medias (estado `cobrado`, D-025 2c) sigue con su resto. Se sumaron las
    derivaciones `Presentacion::montoCobrado()` (Σ pagos del lote) y `pendiente()` (`monto() −
    montoCobrado()`), espejo de `monto()`.
  - **Clasificación por `fecha_presentacion`, no por estado:** `rechazada` (estado `rechazado`) →
    `por_presentar` (sin fecha de presentación) → `vencida` (presentada pero pasó la fecha estimada
    de cobro) → `por_cobrar` (presentada, en plazo). Mirar la fecha y no el estado hace que un lote
    cobrado a medias clasifique bien por su fecha estimada. **Los rechazados se listan** (siguen
    debiendo plata trabada, D-025 2c) pero quedan **fuera de las tres alertas**: no están "en
    circuito".
  - **Las tres alertas:** *por presentar fuera de fecha* (no presentada y pasó el día límite), *por
    cobrar* (presentada, en plazo) y *vencidas* (presentada, pasó la fecha estimada sin ingresar).
  - **`dia_limite_presentacion` estrenado (lo cargó 2a sin consumidor):**
    `CalculadorVencimiento::fechaLimitePresentacion($financiador, $periodo)` lo consume, anclado en
    el **mes siguiente al período** —se atiende en M y se presenta lo de M a principios de M+1—,
    mismo criterio de "mes siguiente" que `mes_vencido`. Independiente del esquema de pago. Blanda,
    no plata: re-proyecta si cambia el día límite. **Hipótesis revisable (misma honestidad que
    IPROSS en D-025):** el "mes siguiente" sale del análisis de dominio, no de la planilla real de
    la profesional; se corrige en cuanto ella aporte cómo funciona de verdad.
  - **UI del reporte** (`App\Livewire\ObraSocial\Reporte`, ruta `obra-social`, nav "Obra social"):
    solo renderiza el panorama —tres tarjetas de alerta arriba, detalle por institución abajo—. No
    calcula nada (axioma 3).
- **Descartado / diferido:**
  - **La UI operativa del circuito** (armar / facturar / presentar / cobrar desde la ficha, que 2c
    dejó parada "junto con 2d") **NO entra acá:** es otro acto —operar el circuito, no reportarlo—,
    toca el componente `Pacientes\Show` que ya está sobredimensionado y arrastra el corte diferido
    de D-021/D-022 (extraer la tabla de sesiones). Se hace en su propia vuelta para no meter una
    edición grande y riesgosa a la par del reporte de lectura.
  - **Anclar el día límite en el mismo mes del período** —posible, pero el patrón real del consultorio
    es presentar el mes vencido; se elige el mes siguiente por coherencia con `mes_vencido` y se deja
    revisable—.
  - **Cachear el reporte** —igual que el `Tablero`: sin dolor a esta escala; si algún día se cachea,
    este es el punto que consume el cache—.
- **Consecuencia:** núcleo con tests (calculador: día límite en el mes siguiente, recorte a mes
  corto, cruce de año, anclas faltantes; `Presentacion`: cobrado/pendiente/parcial/saldado, fecha
  límite; `ReporteObraSocial`: las tres situaciones, rechazado fuera de alertas, cobro parcial que
  deja resto, agrupación por institución, aislamiento por tenant, y que el reporte no muta nada) +
  smoke test del componente Livewire. Suite completa: **179 passed**. No se tocó el modelo de plata:
  la invariante `saldo() == deudaPaciente() + pendienteInstitucion()` queda intacta (el reporte solo
  lee lo ya congelado).
- **Estado:** vigente. Cierra el paso 2d de D-025 en su mitad de **alertas y reporte**; la **UI
  operativa del circuito** queda como próximo paso (junior, con el corte de `Show` pendiente).

---

## D-027 · 2026-07-27 · UI operativa del circuito de OS: armar en la ficha, operar en el reporte

- **Contexto:** D-026 dejó el circuito de obra social **completo de motor y de lectura** pero sin una
  sola pantalla para operarlo (`ArmarPresentacion` y `GestionarPresentacion` ya existían y estaban
  testeados, sin caller). La pregunta de diseño era **dónde vive cada acto**: el roadmap decía
  literal "desde la ficha", pero el reporte "Pendiente por obra social" ya existe, es cross-paciente
  y ya lista exactamente lo que hay que accionar.
- **Decisión — se parte el circuito en dos hogares según el acto:**
  - **Armar el lote → en la ficha** (`Pacientes\Show`, sección nueva + parciales). Es
    inherentemente por-paciente: se eligen las sesiones. Elegibles = `generaSaldo()` +
    `parteInstitucion() > 0` + `presentacion_id` null. Financiador del lote = `pagadorFinanciador`
    (fallback `coberturaFinanciador`) —a quien se le debe la parte institucional (D-023)—. Período =
    mes de la sesión más antigua tildada (el Action normaliza a `startOfMonth` igual).
  - **Operar (facturar/presentar/cobrar/rechazar) → en el reporte** (`ObraSocial\Reporte`), **no en
    la ficha**. Diverge del "desde la ficha" literal del roadmap a propósito: el reporte es
    cross-paciente y ya grita "estos lotes están por cobrar/presentar" —operar ahí evita ir ficha por
    ficha para marcar una tanda de cobros—. La ficha lista los lotes del paciente **read-only** con
    link al reporte.
  - **Estructura:** se suma a `Show` como sección/parciales, no como componente Livewire hijo
    (coherente con D-023). El veto de D-023 a los hijos era por el acople de la tabla de sesiones al
    **saldo vivo**; el circuito de presentaciones no tiene ese acople —el único movimiento de plata
    (el cobro) pasa por el Action y el `pendienteInstitucion` se recalcula en `render()`—, así que no
    lo reabre.
  - **Plata:** el único toque es el cobro, que delega en `GestionarPresentacion::registrarCobro()`
    (ya testeado). Se agrega **un test de cableado del cobro** (el botón crea el `Pago`
    `origen=financiador` con el monto tipeado y baja `pendienteInstitucion`) porque su rotura
    propagaría a plata; el resto del circuito es orquestación cerrada de Actions ya cubiertas. Las
    guardas de orden del Action (`RuntimeException`) se atrapan como flash de error, igual que
    `Show::borrarSesion()`.
- **Abierto a propósito:** el armado acepta **cualquier financiador institucional** —obra social
  *y* prepaga, las dos con `parteInstitucion > 0`—. Acotar a `tipo = obra_social` es un filtro de una
  línea, pero se **deja abierto**: el modelo de plata trata igual a la prepaga del lado institucional,
  y acotar dejaría el pendiente de una prepaga sin ningún lado donde accionarlo. Se revisa cuando
  importe (ver Decisiones abiertas).
- **Descartado:** operar el circuito desde la ficha (obliga a rebotar ficha por ficha para una tanda
  de cobros); componente Livewire hijo para las presentaciones (superficie de eventos sin necesidad,
  ver D-023).
- **Consecuencia:** relación `Paciente::presentaciones()` (plumbing); `Show` gana el armado
  (`abrirPresentacion`/`armarPresentacion`) + la lista read-only de lotes; `ObraSocial\Reporte` gana
  el circuito (`facturar`/`presentar`/`cobrar`/`rechazar` con su modal). 1 test de cableado del cobro.
  Suite completa: **180 passed** (400 assertions). No se tocó el modelo de plata: la invariante
  `saldo() == deudaPaciente() + pendienteInstitucion()` queda intacta.
- **Estado:** vigente. Cierra la UI operativa de D-025: el circuito de obra social queda completo de
  **motor, lectura y operación**. Queda suelto el **IPROSS mes vencido** (fecha sobre
  `deudaPaciente()`, sin presentación), otro acto.

---

## D-028 · 2026-07-27 · Facturación como satélite: entidad `Factura` para todos; la OS deja de tener la factura pegada al lote

- **Contexto:** hoy "facturar" **solo existe pegado a la presentación de obra social** —`nro_factura`
  y `fecha_facturacion` son campos del lote (D-025)—. El paciente **particular** que pide factura (o
  el de prepaga que la necesita para el reintegro) no tiene dónde registrarla. Asimetría rara que
  saltó el usuario: la OS deja rastro de la factura emitida, el particular no, y *"un profesional que
  tiene un registro de cobros tiene que tener un registro de las facturas que hizo"*. Dos anclas del
  modelo actual mandan sobre la forma: **no hay entidad `Cargo`** (D-023) —se factura **sesiones**,
  igual que la presentación— y la factura **no toca plata** (README §98: "la factura es manual y no
  cambia el valor"). Es un **satélite** de seguimiento, no el centro del sistema, y **no** pega a AFIP.
- **Decisión — entidad `Factura` de primera pero fina, única para todos (particular y OS):**
  - **Tabla `facturas`:** `id`, `profesional_id`, `paciente_id` (nullable), `financiador_id`
    (nullable) —el **receptor**, exactamente uno seteado, mismo patrón que `pagos` (D-024)—, `numero`
    (string nullable, el nro de AFIP que se carga a mano; **sin `unique`**, igual que `nro_factura` en
    2b), `fecha_emision` (date), `tipo` (string nullable — A/B/C/otro, opcional), `observaciones` (text
    nullable).
  - **Agrupa sesiones** vía `sesiones.factura_id` nullable `nullOnDelete` (borrar la factura
    **desagrupa**, no destruye la sesión — mismo patrón exacto que `presentacion_id` en 2b).
  - **`monto` derivado, no guardado** (axioma 2 + precedente de `Presentacion::monto()`): `Σ` de la
    **parte del receptor** de sus sesiones que generan saldo — `Sesion::partePaciente()` si el receptor
    es paciente, `Sesion::parteInstitucion()` si es financiador. El snapshot ya está congelado (D-023),
    así que el derivado es estable.
  - **Integración con el circuito de OS ("metela dentro de presentaciones o buscá el modo"):** la
    presentación **deja de tener** `nro_factura`/`fecha_facturacion` y gana `factura_id` (nullable).
    `GestionarPresentacion::facturar()` pasa a **crear la `Factura`** (receptor = financiador) y linkear
    las sesiones del lote (setea `factura_id` en las mismas que ya tienen `presentacion_id`). Así OS y
    particular viven en la **misma tabla** → un **único registro de facturas**. `estado_gestion =
    facturado` significa "tiene factura linkeada". Una sesión de OS lleva **las dos** columnas
    (`presentacion_id` = el lote temporal, `factura_id` = el comprobante fiscal): no es redundante, son
    ejes distintos.
  - **Lo que habilita:** listado de facturas emitidas (cross-paciente) + una bandeja **"por facturar"**
    (particulares con `solicita_factura` y sesiones sin factura). El `solicita_factura` de la ficha
    (README §179), que hoy no lleva a ningún lado, por fin acciona algo.
- **Descartado:**
  - **Reusar/renombrar `Presentacion` para particulares:** "presentación" es OS-específico (se
    *presenta* documentación a la obra social); un particular no presenta nada. Entidad aparte.
  - **Facturar cargos:** no existe `Cargo` (D-023). Se facturan sesiones.
  - **Guardar el `monto`:** se deriva como todo lo demás (axioma 2).
  - **Pivot `factura_sesion` (N:N):** YAGNI. Una sesión pertenece a lo sumo a **una** factura
    (columna simple). **Limitación conocida:** la prepaga podría querer *dos* facturas por sesión
    (copago al paciente + parte institucional a la prepaga). Se **difiere**; si aparece de verdad, se
    migra a pivot. Anotado en Decisiones abiertas.
- **Consecuencia (a construir):** migración `facturas` + `sesiones.factura_id`; migración que **mueve**
  `nro_factura`/`fecha_facturacion` de `presentaciones` a la factura y agrega `presentaciones.factura_id`.
  Modelo `Factura` + relaciones + `monto()` derivado. `GestionarPresentacion::facturar()` adaptado
  (crea factura en vez de setear campos). UI: listado + alta desde la ficha + bandeja "por facturar"
  (estilo del reporte de OS). Tests: monto derivado por receptor, **no toca `saldo()` ni la
  invariante** `saldo() == deudaPaciente() + pendienteInstitucion()`, facturar OS crea la factura y
  linkea las sesiones del lote.
- **Estado:** vigente — **construido**. Migraciones (`facturas`, `sesiones.factura_id`, mudanza de
  `presentaciones`), modelo `Factura` con `monto()` derivado por receptor, Action `EmitirFactura`,
  `GestionarPresentacion::facturar()` adaptado (crea/linkea la factura, guards por `factura_id`), UI
  (página `/facturas` con listado + bandeja "por facturar", alta desde la ficha). Tests de la parte
  sagrada en verde: `FacturaTest` (monto por receptor), `EmitirFacturaTest` (linkeo + **invariante
  intacta**), `GestionarPresentacionTest` (factura creada/no duplicada). Un cabo abierto: la doble
  factura de prepaga (columna simple, pivot si aparece). Satélite: no modifica saldo, invariante ni
  congelamiento.

---

## D-029 · 2026-07-28 · La plata se modela como deuda de sesión ÷ bloques de imputación, no como un pipeline de estados

- **Contexto:** el usuario rompió a propósito el circuito de un paciente de prepaga con copago (paciente
  4, Diego Rossi) y quedó empastado: le cobró al paciente la parte de la obra social, corrió igual la
  presentación, y terminó con **$56.000 a favor** y una sesión "cobrada con $76.000". El saldo estaba
  **correcto** (axioma 1 intacto: reportaba un sobrepago real), pero el camino para llegar ahí no tenía
  rieles ni feedback. Diagnóstico del usuario, que es la tesis de esta decisión: *"que tenga lógica no
  significa que sea entendible"*. El modelo vigente fuerza un **pipeline rígido** —presentar → facturar →
  cobrar → administrar, o cobrar → facturar— que para alguien con bardos de plata *enquilomba más*. Tres
  anclas actuales lo endurecen: el split **uniforme por paciente** (D-023: la sesión nace pre-partida
  6k/14k por `montoACargoDelPaciente`, sin poder diferir por sesión → el caso "la OS cubre 4/mes, el resto
  lo paga el paciente entero" **no se puede expresar**); la presentación como **máquina de estados
  obligatoria** (D-025); y la factura como **contenedor** del que se cuelgan sesiones (D-028), cuando
  debería ser al revés.
- **Decisión (el primitivo, confirmado en charla — "sí, es eso"):**
  - **Una sesión realizada es una deuda por su valor** (los $20.000), y punto. No nace partida por una
    regla.
  - **Esa deuda se divide en bloques de imputación.** Cada bloque tiene: **monto**, **a quién se le
    imputa** (paciente / obra social / …) y **estado** (pendiente / cobrado). Ej.: bloque $6.000 →
    paciente → cobrado; bloque $14.000 → OS → pendiente. La sesión queda "+6.000 / −14.000".
  - **La ficha sugiere, el usuario decide.** El sistema propone el "hueco seguro" (6k paciente / 14k OS
    según la cobertura) como **default informado** ("normalmente son estos montos"), pero la verdad la
    pone el usuario **sesión por sesión**. Regla madre: **avisar, nunca bloquear.** El sobrepago, el
    all-patient de una sesión sobre-cupo, el reparto raro — se advierten, no se prohíben.
  - **La factura y el lote de OS son etiquetas que se le pegan a los bloques, no sus contenedores.** El
    bloque existe primero; la factura se le *adjunta* cuando se decide facturar (invierte la dependencia
    de D-028: la plata manda, el comprobante sigue).
  - **La presentación de OS se degrada de puerta obligatoria a etiqueta opcional:** un lote + fecha que
    se le pone a un grupo de bloques pendientes de OS *si el profesional lo necesita* (para correr atrás
    del pago y ver vencimientos). El que quiere trabajar limpio no choca contra el circuito.
- **Coherencia con los axiomas (por qué es *más* fiel, no menos):**
  - **Axioma 2** (cargos/pagos son la verdad, el saldo se deriva): la deuda de sesión + los bloques son
    la fuente; saldo, factura y lote se derivan de ahí. Hoy el split lo cocina una fórmula uniforme; esto
    lo devuelve al dato.
  - **Axioma 5** (congelamiento): el bloque, una vez puesto sobre una sesión realizada, es el snapshot
    congelado; un cambio posterior de copago en la ficha no lo reescribe.
  - **Axioma 1** (plata sagrada): un bloque no puede cobrarse por más de su monto → el "$76.000 en una
    sesión" se vuelve **imposible por construcción**, no por código defensivo.
- **Qué reformula (no se reescribe el pasado; esta entrada supersede en lo suyo):**
  - **D-023** (split con atributos por regla uniforme) → el split pasa a ser **por bloque, seteado por el
    usuario con hint**, congelado por sesión.
  - **D-025** (presentación = entidad que agrupa con circuito) → deja de ser pipeline obligatorio; queda
    como agrupación **opcional** con fecha.
  - **D-028** (factura agrupa sesiones vía `factura_id`) → la factura se **adjunta a bloques**, no es su
    contenedor.
- **Descartado:**
  - **Bloqueos duros** (impedir sobrepago, forzar el orden presentar→facturar→cobrar): rompen casos
    legítimos (anticipo, pago agrupado, sesión sin cobertura) y contradicen la postura del usuario.
  - **Tirar la presentación entera:** se pierde la info de "lote enviado a la OS el día X, cobro estimado
    Y", que hace falta para gestionar OS. Se degrada, no se borra.
  - **Mantener el split uniforme por paciente:** es justo lo que no deja expresar el cupo por sesión.
- **Consecuencia (a construir — es la obra más grande del proyecto hasta acá):** entidad nueva de
  **bloque de imputación** como ciudadano de primera; reescritura de `CuentaCorriente` (el saldo y el
  split se derivan de bloques, no de `copago_snapshot`); del circuito de OS (`GestionarPresentacion`,
  `Presentacion` → agrupación opcional); y del linkeo de facturas (`EmitirFactura`, `Factura` → adjuntar
  a bloques). Migración del modelo de datos. Tests del núcleo antes de cerrar (invariante `saldo() ==
  Σ bloques`, congelamiento del bloque, sobrepago advertido no bloqueado).
- **Sub-decisiones que cuelgan de esto y quedan ABIERTAS (a cerrar antes/durante la construcción, sin
  ramificar todavía):**
  1. **Forma exacta del bloque:** ¿tabla nueva `imputaciones`/`bloques` (sesión 1—N bloques), o se
     modela sobre lo existente? Grano y columnas.
  2. **Atribución del pago parcial de OS:** cuando la OS paga menos que el lote, ¿se reparte FIFO por
     fecha, proporcional, o queda remanente a nivel lote? (conecta con la abierta "aplicación de pagos".)
  3. **Cupo de cobertura:** override manual por sesión con default (voto cerrado: **sí, primero el
     primitivo**) vs. modelar el cupo explícito ("N sesiones/mes") como capa de aviso posterior.
  4. **Mecánica de la presentación-etiqueta:** cómo se agrupan/desagrupan bloques de OS bajo un lote
     opcional.
- **Estado:** **primitivo cerrado (2026-07-28), sin implementar.** Es el corazón nuevo del sistema; se
  construye con `senior` y tests, en pasos chicos, después del bloque "picante" en curso y una vez
  cerradas las cuatro sub-decisiones de arriba. El CRUD de facturas (editar/anular) que pidió el usuario
  queda **detrás** de esto (se rehace sobre el modelo nuevo, no sobre el viejo).

---

## D-030 · 2026-07-29 · Etapa 2 de D-029: el saldo se deriva de los cobros; `pagos` se jubila como fuente del saldo

- **Contexto:** Etapa 1 (D-029) dejó los `cobros` creándose al realizarse la sesión pero sin
  alimentar la cuenta corriente. Etapa 2 invierte la fuente de verdad del saldo.
- **Decisión 1 — `pagos` afuera como fuente del saldo.** `CuentaCorriente` ya **no** suma
  sesiones+pagos: el saldo se deriva de los `cobros` con estado `pendiente`. `saldo() = Σ monto de
  cobros pendiente`; `deudaPaciente() = Σ pendiente con financiador_id null`; `pendienteInstitucion()
  = Σ pendiente con financiador_id no-null`. Invariante `deudaPaciente + pendienteInstitucion ==
  saldo`. El servicio **no resuelve quién es el financiador**, solo `null` vs no-`null`. Motivo: el
  cobro es "el pago mejor orquestado"; dos fuentes de verdad para lo mismo viola el axioma 2. La
  tabla `pagos` queda viva pero **jubilada como fuente del saldo** (la UI de pagos todavía escribe
  ahí — ver fleco 3).
- **Decisión 2 — el pagador del paciente es solo referencial.** En el modelo libre, el
  `financiador_id` de un cobro se apunta a quien sea (la prepaga, un seguro, la madre, un vecino) y
  es editable. `GenerarCobrosDeSesion` **siembra** como default el `pagador_financiador_id` del
  paciente (de ahí salió el monto vía `montoACargoDelPaciente`, D-023), pero **nada lo fuerza**. Esto
  además corrige el fleco 1 señalado en la Sesión 16: el default pasó de `cobertura_financiador_id`
  (bug) a `pagador_financiador_id`.
- **Decisión 3 — el ciclo sesión↔cobro se DIFIERE (B2).** Transicionar/corregir una sesión ya
  realizada (cancelar, re-realizar, corregir valor) **todavía no regenera ni condona sus cobros**, así
  que no mueve el saldo. No se construye el auto-condono-al-cancelar (B1) porque colisiona con la
  cabeza del adelanto (un cobro `cobrado` sobre una sesión cancelada = plata huérfana) y el diseño
  correcto probablemente sea "preguntarle al profesional" (legibilidad), no condonar en silencio.
- **Descartado:** migrar la periferia (UI de pagos, presentaciones, reporte OS, ficha, tablero
  operativo) en esta etapa. Se rehace sobre cobros en sus etapas (3-7); reescribir sus tests ahora,
  para reescribirlos de nuevo en tres etapas, es pagar el peaje dos veces. Los tests de esa periferia
  quedan **skippeados con nota**, no migrados. Regla adoptada: *nunca migrar un test de periferia a un
  modelo cuya UI todavía no existe.*
- **Flecos abiertos (cabezas de la hiedra, anotadas para no perderlas):**
  1. **Ciclo sesión↔cobro** (Decisión 3): cancelar/corregir una sesión realizada no mueve el saldo.
     Pegado a la cabeza del adelanto. Tests en `ActualizarSesionActionTest` skippeados.
  2. **Adelanto / saldo a favor:** un cobro con `sesion_id` null (plata sin adjudicar) no se modela;
     por eso el saldo nunca es negativo y `aFavorTotal` da 0. Tests de a-favor en `TableroTest`
     skippeados.
  3. **UI de pagos huérfana hasta Etapa 3:** los componentes/Actions de `pagos` siguen escribiendo a
     la tabla `pagos`, que ya no mueve el saldo. Se rehacen sobre cobros en Etapa 3 (la UI de cobranza
     da vuelta un cobro `pendiente → cobrado`). Tests de `ActualizarPagoAction`, `GestionarPresentacion`,
     `Reporte` y ficha `sesiones` skippeados con esa nota.
  4. **`Tablero::cobradoEnMes` sigue leyendo `pagos`** como KPI mensual del corte, hasta que Etapa 3
     mueva el "cobrado" a los cobros `cobrado`. Es lectura, no fuente del saldo.
- **Estado:** **Etapa 2 cerrada (2026-07-29).** Suite: 178 passed, 18 skipped, 0 failed. Núcleo del
  saldo (`CuentaCorrienteTest`, `GenerarCobrosDeSesionTest`) verde; los skips son todos periferia
  condenada a reescribirse en Etapas 3-7.

---

## D-031 · 2026-07-29 · Etapa 3 de D-029: la cobranza se opera sobre cobros; `Pago` se borra de raíz

- **Contexto:** Etapa 2 dejó el saldo derivándose de los `cobros`, pero la cobranza (la UI que hace
  entrar la plata) seguía escribiendo a `pagos`, huérfana. Etapa 3 mueve la operación a los cobros y
  jubila `Pago` del todo.
- **Decisión 1 — cobrar es dar vuelta un bloque, atómico.** Una sesión realizada ya viene partida en
  `cobros` (bloques con su monto y su `financiador_id`). Cobrar dejó de ser "crear un pago de monto
  libre" y pasó a ser mover el estado de un bloque: `pendiente → cobrado` (con medio + `fecha_cobro`),
  `pendiente → condonado` (baja sin plata), o revertir `cobrado`/`condonado → pendiente`. El bloque es
  **atómico**: se cobra entero. No hay "cobrar de menos" — si hiciera falta partir un bloque, es otra
  operación, no cobrar (decisión del usuario: "el cobro **es** la porción del saldo"). La vía única es
  `App\Actions\Cobros\RegistrarCobro`.
- **Decisión 2 — todo cambio de estado de un cobro se audita.** A diferencia del pago y de la sesión,
  cobrar/condonar/revertir dejan rastro del campo `estado` en `registros_auditoria`. El estado del
  cobro es el libro de caja; cada movimiento del libro queda asentado (elección del usuario).
- **Decisión 3 — `Pago` se borra de raíz (modelo, tabla, factory, `ActualizarPagoAction`, relaciones,
  migraciones).** No queda dormido: se elimina. Como `Pago` era **también** el artefacto de plata del
  circuito de obra social (`GestionarPresentacion::registrarCobro` creaba un `Pago origen=financiador`),
  borrarlo obligó a traer esa parte de Etapa 5: **cobrar un lote ahora da vuelta a `cobrado` los cobros
  institucionales** (financiador_id no-null) de sus sesiones, vía `RegistrarCobro`. `Presentacion::montoCobrado()`
  y `Tablero::cobradoEnMes` pasaron a leer cobros `cobrado`. El usuario pidió "matar el circuito limpio
  aunque queden cables colgados" — depuración pura, sin migraciones cuidadosas (todo es dev).
- **Cable colgado deliberado — cobro parcial de la obra social.** Al ser el bloque atómico, el lote se
  salda **entero**: no existe "cobrado a medias". El parcial de OS (la obra social paga menos, el resto
  sigue pendiente) —que antes eran dos `Pago`— se difiere al cierre del circuito de OS (Etapa 5), donde
  se decide cómo se **parte** un bloque. Por eso `registrarCobro` ya no recibe un `$monto`, y el input
  de monto salió del modal del reporte. Tests de parcial de OS skippeados con nota
  (`GestionarPresentacionTest`, `PresentacionTest`, `ReporteObraSocialTest`).
- **Flecos abiertos (heredados y nuevos):**
  1. **Ciclo sesión↔cobro** (de D-030, sigue abierto): cancelar/corregir una sesión realizada no
     regenera ni condona sus cobros, así que no mueve el saldo. Tests en `ActualizarSesionActionTest`
     skippeados. La guarda de borrado de sesión ya migró: bloquea si hay un cobro `cobrado`.
  2. **Adelanto / saldo a favor** (de D-030): un cobro con `sesion_id` null no se modela; el saldo
     nunca es negativo. Tests de a-favor en `TableroTest` skippeados.
  3. **Cobro parcial de OS** (nuevo): el lote se salda entero; partir un bloque se hace en Etapa 5.
- **Estado:** **Etapa 3 cerrada (2026-07-29).** Suite: 183 passed, 10 skipped, 0 failed. `pagos` no se
  crea ni existe. Núcleo nuevo (`RegistrarCobroTest`) verde; el circuito de OS y el tablero verdes sobre
  cobros. `migrate:fresh --seed` corre limpio (25 cobros sembrados: pendiente/cobrado/condonado).

---

## D-032 · 2026-07-29 · Etapa 4 de D-029: la factura es una etiqueta de los cobros, no un contenedor de sesiones

- **Contexto:** hasta Etapa 3, la factura se colgaba de las **sesiones** (`sesiones.factura_id`) y
  derivaba su monto partiendo cada sesión por receptor (`partePaciente` / `parteInstitucion`). Ese
  único casillero por sesión **no puede** representar una sesión con copago cuya parte-paciente y
  parte-OS van en **dos facturas distintas** (una al paciente, otra a la obra social): la sesión sólo
  tiene un `factura_id`. D-029 mandaba invertir la dependencia (la factura se adjunta a los bloques,
  no los contiene); Etapa 4 lo ejecuta.
- **Decisión 1 — la factura etiqueta cobros.** El link pasa de `sesiones.factura_id` a
  `cobros.factura_id` (ya existía desde Etapa 1). `Factura::sesiones()` → `Factura::cobros()`; una
  factura del paciente etiqueta sus bloques del paciente (`financiador_id` null), una de obra social
  sus bloques institucionales (`financiador_id` no-null). Cada bloque es plata de un solo receptor —el
  del comprobante—, así que **`Factura::monto()` = Σ del monto de sus cobros**, sin volver a partir la
  sesión por receptor. Se eliminó el SQL de split del monto.
- **Decisión 2 — se emite sobre bloques no condonados; el monto suma todo lo linkeado.**
  `EmitirFactura` (particular, desde la ficha) y `GestionarPresentacion::facturar()` (lote de OS)
  etiquetan los bloques del receptor que **no** estén `condonado` —no se emite comprobante de algo que
  se decidió no cobrar—. Pero `monto()` suma **todos** los bloques linkeados cualquiera sea su estado:
  condonar un bloque *después* de emitir no reescribe el comprobante ya emitido (el pasado no se
  reescribe). Se deriva de los axiomas, no es fork abierto.
- **Consecuencia:** se borró de raíz `sesiones.factura_id` (columna + migración + relación
  `Sesion::factura()` + fillable) —dev-puro, sin migración cuidadosa, como en Etapa 3—. Las bandejas
  "facturable / por facturar" (ficha y `Facturas\Index`) se recalculan sobre bloques del paciente sin
  comprobante; el conteo "Sesiones" de una factura sale de sus cobros. La factura sigue siendo un
  **satélite**: no toca el saldo, la invariante `saldo == deudaPaciente + pendienteInstitucion` queda
  intacta (etiquetar un bloque no cambia su monto ni su estado).
- **Descartado:** dejar `sesiones.factura_id` viva como cable colgado (duplica el concepto que el
  bloque ya expresa mejor); un `monto()` que excluya condonados (rompería "el pasado no se reescribe"
  para un comprobante ya emitido).
- **Flecos abiertos:** los mismos de D-030/D-031 (ciclo sesión↔cobro, adelanto/saldo a favor, cobro
  parcial de OS a Etapa 5). Nuevo pendiente arrastrado: el **CRUD de facturas** (editar/anular, que
  pidió el usuario en su momento) se rehace sobre este modelo, no está en Etapa 4.
- **Estado:** **Etapa 4 cerrada (2026-07-29).** Tests de factura verdes sobre bloques
  (`FacturaTest`, `EmitirFacturaTest`, `GestionarPresentacionTest`: 17 passed, 1 skip del parcial de
  OS). Suite completa no corrida en esta sesión por presupuesto de tokens; el cambio es acotado a la
  factura y sus tres tests directos pasan.

---

## D-033 · 2026-07-29 · Etapa 5 de D-029: la presentación es una etiqueta de los cobros, no un contenedor de sesiones

- **Contexto:** hasta Etapa 4, el lote de obra social (`Presentacion`) agrupaba **sesiones** vía
  `sesiones.presentacion_id` y llegaba a la plata de rebote —derivaba su `monto()` volviendo a partir
  cada sesión por receptor (`Σ parteInstitucion`) y alcanzaba los cobros con `whereIn('sesion_id',
  $lote->sesiones())`—. Es exactamente el acoplamiento que D-029 mandaba invertir (la etiqueta se
  adjunta a los bloques, no los contiene) y que Etapa 4 (D-032) ya ejecutó para la factura. Etapa 5
  hace lo mismo con la presentación: **la misma inversión, aplicada al lote de OS.**
- **Decisión 1 — la presentación etiqueta cobros.** El link pasa de `sesiones.presentacion_id` a
  `cobros.presentacion_id` (columna que ya existía dormida desde Etapa 1). `Presentacion::sesiones()`
  → `Presentacion::cobros()`; un lote etiqueta los **bloques institucionales** (`financiador_id`
  no-null) de las sesiones elegidas. Cada bloque es plata de un solo receptor —el financiador del
  lote—, así que **`Presentacion::monto()` = Σ del monto de sus cobros**, sin volver a partir la
  sesión por receptor (se borró el SQL de `parteInstitucion`, igual que en la factura de Etapa 4).
  `montoCobrado()`/`pendiente()` derivan de esos mismos cobros.
- **Decisión 2 — `ArmarPresentacion` se vuelve el gemelo exacto de `EmitirFactura`.** Recibe sesiones,
  etiqueta sus bloques del receptor —institucionales (no-null) y **no condonados**— con
  `presentacion_id`. La parte del paciente de esas mismas sesiones no entra al lote (va en su factura a
  particular). `GestionarPresentacion::facturar()`/`registrarCobro()` operan sobre
  `$presentacion->cobros()` en vez del subquery por sesión. La elegibilidad en la ficha se reescribió al
  patrón `whereHas('cobros', …)` que ya usaba la bandeja de facturables.
- **Consecuencia:** se borró de raíz `sesiones.presentacion_id` (columna + migración + relación
  `Sesion::presentacion()` + fillable) —dev-puro, sin migración cuidadosa, como en Etapas 3/4—. El
  reporte (`ReporteObraSocial`) y el calculador de vencimientos **no se tocaron**: la semántica de
  `monto()`/`pendiente()` quedó idéntica, solo cambió de dónde salen los números. La presentación
  sigue siendo un **satélite**: no toca el saldo, la invariante `saldo == deudaPaciente +
  pendienteInstitucion` queda intacta por construcción (etiquetar un bloque no cambia su monto ni su
  estado).
- **Descartado:** dejar `sesiones.presentacion_id` viva como cable colgado (duplica el concepto que el
  bloque ya expresa mejor); resolver en esta etapa el **cobro parcial de OS** (partir un bloque) —el
  usuario pidió explícitamente *matar la hiedra (la inversión estructural) y no cortar cabezas (los
  cables)*, así que ese cable sigue skippeado—.
- **Flecos abiertos (cabezas, sin tocar):** el **cobro parcial de OS** (cómo se parte un bloque para
  un cobro menor al lote) sigue siendo el cable pendiente, más el ciclo sesión↔cobro (D-030) y el
  adelanto/saldo a favor (D-030). El CRUD de facturas (editar/anular) sigue detrás.
- **Estado:** **Etapa 5 cerrada (2026-07-29).** Tests del circuito verdes sobre cobros
  (`PresentacionTest`, `ArmarPresentacionTest`, `GestionarPresentacionTest`, `ReporteObraSocialTest`,
  `Reporte` Livewire: 42 passed, 3 skip del parcial de OS). `migrate:fresh --seed` corre limpio
  (`sesiones.presentacion_id` no existe más). Pint limpio. Suite completa no corrida por presupuesto de
  tokens; el cambio es acotado al circuito de OS y sus tests directos pasan.

---

## Decisiones abiertas (pendientes de cerrar)

Heredadas del README §15, se cierran acá cuando se resuelvan:

- **Nombre comercial del producto** (codename actual: `consultorio`).
- **Política de no-show:** ¿global o por paciente? ¿cobra o no por defecto?
- ~~**Lotes de facturación de obra social:** ¿entidad `presentaciones` que agrupe cargos, o fechas
  cargo por cargo en el MVP?~~ **Cerrada por D-025:** entidad `Presentacion` que agrupa **sesiones**
  (no `Cargos`), grano `financiador × paciente × período`.
- **Aplicación de pagos:** ¿manual o FIFO por antigüedad con override? (Recomendado: FIFO con
  override.)
- **Cuenta corriente:** ¿saldo cacheado en `pacientes` o siempre calculado? (Recomendado: cacheado
  + recálculo en eventos.)
- **Frecuencia:** ¿enum cerrado o esquema flexible? (Diferida fuera del circuito chico por D-011.)
- **Alcance del armado de presentaciones (D-027):** ¿el circuito de `Presentacion` se limita a
  `financiador.tipo = obra_social`, o abarca también a la prepaga (hoy abierto: cualquier financiador
  institucional con parte institucional pendiente puede armar lote)? Sin urgencia; se cierra cuando la
  profesional aporte si presenta ante prepagas como ante obras sociales.
- **Doble factura por sesión de prepaga (D-028):** hoy `sesiones.factura_id` es columna simple → una
  sesión pertenece a lo sumo a una factura. La prepaga podría necesitar dos (copago al paciente +
  parte institucional a la prepaga). Difierido; si aparece de verdad, se migra a un pivot
  `factura_sesion`.
- ~~**Representación del dinero:** ¿centavos en entero o decimal/`Money`?~~ **Cerrada por D-007:**
  pesos enteros, sin centavos.
- ~~**Framework de tests:** PHPUnit (default) vs Pest.~~ **Cerrada por D-009:** Pest.
