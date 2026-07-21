# Changelog

Todos los cambios notables del proyecto se registran acá. Formato basado en
[Keep a Changelog](https://keepachangelog.com/es-ES/1.1.0/). El proyecto todavía no versiona
releases; hasta el primer corte usable, todo va bajo *No liberado*.

---

## [No liberado]

### Agregado

- Base técnica del proyecto: Laravel 12.64, Livewire 4.3, Tailwind 4.
- Configuración regional argentina (timezone Buenos Aires, locale `es`, faker `es_AR`).
- Base de datos SQLite con las migraciones base de Laravel (`users`, `cache`, `jobs`).
- Gobernanza del repositorio:
  - `CLAUDE.md` con los modos de trabajo, axiomas de arquitectura y principios de código.
  - Agentes `mentor`, `senior` y `junior` en `.claude/agents/`.
  - `docs/` con `DECISIONES.md`, `ROADMAP.md`, `CHANGELOG.md` y `BITACORA.md`.
- README del producto movido al proyecto y actualizado (§0 setup, §12 stack real).
- **Profesional (tenant):** modelo `Profesional` y tabla `profesionales`; `users.profesional_id`
  (FK) con relaciones `User↔Profesional`. Seeder del usuario único: Catalina Arnal
  (`cata@cata.com`).
- **Autenticación mínima a mano** (sin Breeze/Jetstream, D-008): componente Livewire de login con
  credenciales precargadas y estado de carga (spinner + inputs deshabilitados), logout, y guardas
  de ruta (`/` redirige según sesión, `/dashboard` protegido por `auth`).
- **Dashboard shell** pelado ("Hola, {nombre}") como punto de llegada tras el login.
- Decisiones D-007 (dinero: pesos enteros, sin centavos) y D-008 (auth mínima a mano).

### Sin construir todavía

- Entidades del dominio de cobranza (paciente, financiador, valores, sesión, cargo, pago). El
  siguiente paso del roadmap es el paciente, arrancando el circuito chico *particular*.
