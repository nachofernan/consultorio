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
- **CRUD del paciente** (Livewire 4): listado con búsqueda y baja lógica (`Pacientes\Index`) y
  ficha de alta/edición (`Pacientes\Form`). La modalidad queda fija en *Particular* (D-011); un
  paciente no se borra, se archiva (`estado` → `inactivo`). Rutas `pacientes.*`.
- **Layout `panel`**: shell autenticado con barra de navegación (Inicio / Pacientes / cerrar
  sesión). El dashboard pasa a usarlo y suma un acceso a Pacientes.
- **Tests con Pest** (D-009): primer test real del proyecto. `PacienteTest` cubre el aislamiento
  multi-tenant del modelo (scope, autocompletado, override explícito, contexto de seeder);
  `PacienteCrudTest` lo verifica a través de los componentes (listado acotado, alta con
  `profesional_id` correcto, edición ajena → 404, baja lógica). Factories de `Profesional` y
  `Paciente`; 6 pacientes de ejemplo en el seeder.
- Decisiones D-007 (dinero: pesos enteros), D-008 (auth mínima), D-009 (Pest), D-010 (global scope
  multi-tenant), D-011 (alcance de la ficha del Paciente).
- **Registro de auditoría por campo** (D-013): tabla polimórfica `registros_auditoria`
  (`profesional_id`, `usuario_id`, `auditable_type/_id`, `campo`, `valor_anterior`, `valor_nuevo`,
  solo `created_at` — append-only e inmutable) y modelo `RegistroAuditoria` con
  `RegistroAuditoria::registrar()`, que audita **por campo explícito** (sin Observers, axioma 3) e
  ignora los no-cambios. `ActualizarPacienteAction` (primera pieza de `app/Actions/`) aplica la
  edición del paciente y deja el rastro de sus campos de seguimiento (`estado`, `forma_pago`); los
  de contacto quedan afuera a propósito. El componente `Pacientes\Form` pasa a editar vía esta
  Action.

- **Sesión y Pago del circuito chico** (D-014): modelos `Sesion` y `Pago` con sus migraciones,
  ambos multi-tenant (trait `BelongsToProfesional`). Se **saltean** `Financiador`, `ValorSesion` y
  `Cargo` como entidades separadas (sobreingeniería para un solo profesional con pacientes
  `particular`):
  - `Sesion` congela el valor del paciente en `valor_snapshot` (nullable hasta `realizada`/
    `recuperada`, axioma 5). La regla de qué estados generan saldo (axioma 6) vive centralizada en
    el modelo (`ESTADOS_CON_SALDO`, `generaSaldo()`, scope `generanSaldo`), no en la UI.
  - `Pago` con `sesion_id` **nullable** en vez de tabla `aplicaciones_pago`: un pago sin sesión es
    un anticipo; parciales y agrupados son varios registros de `Pago`.
  - `App\Services\CuentaCorriente::saldo()` deriva el saldo del paciente (`Σ valor_snapshot de
    sesiones que generan saldo − Σ pagos`), sin tabla `Cargo` ni cache (axioma 2). Plata en
    `unsignedInteger` de pesos enteros (D-007).
  - Relaciones inversas `Paciente::sesiones()/pagos()` y `Sesion::pagos()`. Factories de `Sesion`
    y `Pago`. Tests Pest: regla "genera saldo" por estado (`SesionTest`) y cálculo de saldo con
    casos felices y feos —anticipo, parcial que no salda, dos parciales que sí, saldo a favor—
    (`CuentaCorrienteTest`).
- Decisión D-014 (Sesión y Pago sin Financiador/ValorSesion/Cargo).

### Sin construir todavía

- Entidades diferidas del dominio (D-014): `Financiador`, `ValorSesion` y `Cargo`, que llegan con
  el primer paciente no-particular (obra social / prepaga / IPROSS). Estrategia de cache del saldo
  y feature de tablero/reportes (el cálculo de saldo ya existe como service).
