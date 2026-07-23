# Bitácora

Memoria de continuidad entre sesiones de trabajo. Cada entrada: qué se hizo, en qué estado quedó y
qué sigue. Se escribe al cerrar cada sesión. La más reciente arriba.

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
