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
- **Paciente (modelo):** modelo `Paciente` y tabla `pacientes` con la ficha del circuito chico
  *particular* (nombre, apellido, contacto, `tipo_cobertura`, `estado`, `forma_pago`,
  `solicita_factura`, observaciones, `fecha_alta`). Sin `frecuencia` ni `financiador_id` todavía
  (D-011).
- **Aislamiento multi-tenant:** trait `BelongsToProfesional` + global scope `ProfesionalScope`
  (acota por `profesional_id` del user logueado y lo autocompleta al crear). Es la pieza que
  heredará todo el dominio (D-010).
- **Tests con Pest** (D-009): primer test real del proyecto —`PacienteTest` cubre el aislamiento
  multi-tenant (scope, autocompletado, override explícito, contexto de seeder). Factories de
  `Profesional` y `Paciente`.
- Decisiones D-007 (dinero: pesos enteros), D-008 (auth mínima), D-009 (Pest), D-010 (global scope
  multi-tenant), D-011 (alcance de la ficha del Paciente).

### Sin construir todavía

- CRUD del paciente (componente Livewire + ficha) — es el siguiente paso, sobre el modelo ya firme.
- Resto del dominio de cobranza (financiador, valores, sesión, cargo, pago).
