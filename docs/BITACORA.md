# Bitácora

Memoria de continuidad entre sesiones de trabajo. Cada entrada: qué se hizo, en qué estado quedó y
qué sigue. Se escribe al cerrar cada sesión. La más reciente arriba.

---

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

**Estado en que quedó:**

- Modelo del Paciente firme y probado. Migración aplicada a la base de desarrollo. Suite: 4/4.
- Falta el **CRUD** del paciente (componente Livewire + ficha) — es junior-flavored y va sobre este
  modelo ya cerrado.

**Qué sigue (próxima sesión):**

- **Paso B: CRUD del Paciente** (listado + alta/edición con ficha) en Livewire.
- Después, siguiendo el circuito chico: `valor_sesion` (precio) → `sesion` → y ahí entra el
  núcleo financiero (`cargo`/`pago`/`aplicación`) con el `senior` y tests de plata.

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
