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

### Sin construir todavía

- Ninguna entidad del dominio (paciente, financiador, sesión, cargo, pago). Es el punto de partida
  deliberado: se construye desde los cimientos siguiendo el roadmap.
