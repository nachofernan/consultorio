# Bitácora

Memoria de continuidad entre sesiones de trabajo. Cada entrada: qué se hizo, en qué estado quedó y
qué sigue. Se escribe al cerrar cada sesión. La más reciente arriba.

---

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
