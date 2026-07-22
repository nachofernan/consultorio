# Bitácora

Memoria de continuidad entre sesiones de trabajo. Cada entrada: qué se hizo, en qué estado quedó y
qué sigue. Se escribe al cerrar cada sesión. La más reciente arriba.

---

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
