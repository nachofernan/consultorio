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

---

## Decisiones abiertas (pendientes de cerrar)

Heredadas del README §15, se cierran acá cuando se resuelvan:

- **Nombre comercial del producto** (codename actual: `consultorio`).
- **Política de no-show:** ¿global o por paciente? ¿cobra o no por defecto?
- **Lotes de facturación de obra social:** ¿entidad `presentaciones` que agrupe cargos, o fechas
  cargo por cargo en el MVP?
- **Aplicación de pagos:** ¿manual o FIFO por antigüedad con override? (Recomendado: FIFO con
  override.)
- **Cuenta corriente:** ¿saldo cacheado en `pacientes` o siempre calculado? (Recomendado: cacheado
  + recálculo en eventos.)
- **Frecuencia:** ¿enum cerrado o esquema flexible?
- **Representación del dinero:** ¿centavos en entero o decimal/`Money`? (Se cierra al construir el
  primer `Cargo`.)
- **Framework de tests:** PHPUnit (default) vs Pest (habilitado en `composer.json`).
