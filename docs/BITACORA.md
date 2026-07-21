# Bitácora

Memoria de continuidad entre sesiones de trabajo. Cada entrada: qué se hizo, en qué estado quedó y
qué sigue. Se escribe al cerrar cada sesión. La más reciente arriba.

---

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
