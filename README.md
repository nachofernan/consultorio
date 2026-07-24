# Sistema de gestión de pacientes y cobros para profesionales de la salud

> **Nombre provisional:** *Consultorio* (a definir — ver *Decisiones abiertas*).
> **Estado:** base técnica montada (Laravel 12 + Livewire 4 + Tailwind 4). Sin modelos del dominio todavía — arrancando desde los cimientos.
> **Vertical inicial:** psicología (consultorio unipersonal). Pensado para escalar a otros profesionales de la salud que hoy administran todo en Excel.

---

## 0. Estado del proyecto y cómo levantarlo

Este repo es el **esqueleto base**: Laravel instalado y configurado, sin ninguna entidad del dominio construida. La lógica de negocio (pacientes, sesiones, cargos, pagos) se construye desde acá, en pasos chicos, siguiendo el `CLAUDE.md`.

**Requisitos:** PHP 8.2+, Composer 2, Node 18+. En Windows, XAMPP ya trae PHP y la base.

**Levantar en desarrollo:**

```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate        # crea las tablas base sobre SQLite
npm install
npm run dev                # Vite en watch (assets)
php artisan serve          # http://127.0.0.1:8000
```

La base de datos de desarrollo es **SQLite** (`database/database.sqlite`, se crea sola). No hace falta configurar MariaDB/MySQL para trabajar.

**Documentación viva:** ver `docs/` — decisiones (`DECISIONES.md`), roadmap (`ROADMAP.md`), changelog (`CHANGELOG.md`) y bitácora (`BITACORA.md`). Las reglas de cómo se trabaja el proyecto están en `CLAUDE.md`.

---

## 1. Visión

Una aplicación web que le permita a un profesional de la salud tener **control total de su facturación y sus cobros** sin depender de planillas manuales.

El eje del producto **no** es la agenda: es el **circuito de dinero**. La pregunta central que el sistema tiene que poder responder en cualquier momento es:

> *"¿Quién me debe, cuánto me debe, cuánto cobré este mes, cuánto me falta cobrar y cuánto tengo pendiente de las obras sociales?"*

La agenda existe y se integra, pero como soporte del circuito de cobros, no como núcleo.

El objetivo de fondo es que esto sea el **primer SaaS multi-profesional**: la lógica de negocio se diseña genérica desde el día uno, aunque el primer usuario real sea un consultorio único.

---

## 2. El problema (contexto real)

El profesional atiende ~32 pacientes con **modalidades de pago heterogéneas** y hoy lleva todo en Excel. Los dolores concretos:

- **No hay control paciente por paciente.** No se sabe con certeza si alguien quedó al día. Un paciente pregunta si ya pagó todo y semanas después aparece una sesión impaga.
- **No hay visión del trabajo.** Se puede estimar cuánto se trabajó, pero no cuánto se cobró realmente, cuánto falta cobrar ni cuánto está pendiente de las obras sociales.
- **Los tiempos de cobro son distintos por paciente y por financiador.** Algunos pagan apenas terminan la sesión, otros a las 1–2 semanas, otros todo el mes junto cuando cobran su sueldo, y algunos arrastran deuda.
- **Las obras sociales pagan a plazo** (mes vencido o ~60 días), con fechas de presentación de documentación que, si se pasan, atrasan el cobro.
- **Los aranceles se actualizan caso por caso**, no de forma general. Cada paciente tiene su propio valor y su propia historia de aumentos.
- **Cancelaciones**: si un paciente cancela con anticipación, esa sesión no se cobra.

El circuito actual (bajar los movimientos del banco cada 15 días y cargarlos a mano) no permite cerrar el estado de cuenta por paciente.

---

## 3. Modalidades de pago (clave del dominio)

Existen cuatro modalidades, que se diferencian por **quién paga** y **con qué plazo**:

| Modalidad | ¿Quién paga? | Plazo típico | Particularidad |
|---|---|---|---|
| **Particular** | El paciente / su familia | Variable (al momento, a la semana, o todo el mes junto) | Cada paciente tiene su propio valor, ajustado individualmente. |
| **IPROSS** | La familia del paciente | Mes vencido | Ej.: las sesiones de junio se pagan a fines de julio. Flujo similar a particular pero con vencimiento fijo. |
| **Obra social (discapacidad)** | La obra social, a la cuenta del profesional | ~60 días o mes vencido | Requiere facturar y presentar documentación en fechas. Cada obra social tiene su propio plazo. |
| **Prepaga** | **Copago** el paciente + **resto** la prepaga | Copago inmediato / prepaga a plazo | Una misma sesión genera **dos cobros**: uno al paciente y otro a la institución. |

Esta tabla es la que justifica gran parte del modelo de datos que sigue.

---

## 4. Objetivos del producto

1. Ficha completa por paciente (modalidad, frecuencia, valor actual, último aumento, forma de pago, si pide factura, observaciones).
2. Registro de cada sesión con su estado (programada / realizada / cancelada / ausente) y, aparte, si repone a otra.
3. **Estado de cuenta automático por paciente**: al día, con deuda, monto exacto adeudado.
4. **Circuito de obras sociales**: cuándo se realizó la sesión, cuándo se facturó, cuándo se presentó, cuándo debería ingresar el pago y cuándo ingresó efectivamente.
5. **Tablero financiero**: cuánto se trabajó, cuánto se cobró, cuánto falta cobrar, cuánto está pendiente por obra social.
6. Agenda integrada (fase posterior): turnos recurrentes, feriados, vacaciones, recuperaciones y reprogramaciones.

---

## 5. Alcance del MVP y qué queda fuera

**MVP (primero y con prioridad): núcleo financiero.**
Pacientes → Sesiones → Cargos → Pagos → Cuenta corriente → Reportes.
Con esto solo ya se resuelve el 80% del dolor.

**Fase siguiente:** agenda (turnos, recurrencias, feriados, recuperaciones).

**Fuera de alcance por ahora (no diseñar todavía):**
- Historia clínica / notas de sesión (esto es administrativo, no clínico).
- Facturación electrónica AFIP automática (se contempla como futuro; por ahora la factura es manual y no cambia el valor).
- Conciliación automática con el extracto bancario (futuro).
- Portal para el paciente.
- App móvil nativa.

Mantener el scope acotado es una decisión explícita: el valor está en el control de cobros, no en llenar de features.

---

## 6. Usuarios y roles

- **Profesional (tenant):** dueño de sus pacientes, sesiones y cobros. En el MVP es el único rol operativo.
- **(Futuro) Secretaría / asistente:** rol con permisos acotados.
- **(Futuro) Superadmin:** gestión de la plataforma SaaS.

Aunque el primer usuario real sea único, **todas las tablas del dominio llevan `profesional_id` desde el día uno** para no tener que migrar el esquema cuando esto pase a multi-tenant.

---

## 7. Glosario del dominio

Definiciones que Claude Code debe respetar en todo el código (nombres de modelos, variables, vistas):

- **Paciente**: persona atendida. Tiene una **cobertura** (modalidad de pago) vigente.
- **Financiador**: institución que paga o co-paga (obra social, prepaga, IPROSS). Los particulares no tienen financiador.
- **Cobertura**: la modalidad de pago del paciente (particular / obra_social / prepaga / ipross).
- **Sesión**: un turno atendido o previsto. Tiene un estado y, si corresponde, **congela** el valor vigente al momento de realizarse.
- **Arancel / Valor de sesión**: el importe de la sesión de un paciente. Se versiona (historial de aumentos).
- **Cargo**: una obligación de cobro generada por una sesión. Indica **quién debe pagar** (el paciente o un financiador) y **cuánto**. Es el "debe" de la cuenta corriente.
- **Pago**: dinero efectivamente recibido. Es el "haber". Un pago puede aplicarse a varios cargos.
- **Aplicación de pago**: la asignación de un pago (o parte de él) a un cargo puntual. Permite cobros mensuales agrupados y pagos parciales.
- **Cuenta corriente**: la diferencia entre cargos y pagos de un paciente. Saldo 0 = al día; saldo > 0 = deuda.
- **Presentación / Lote de facturación**: agrupación de cargos de obra social que se facturan y presentan juntos en un período.
- **Arancel de referencia**: valor mínimo recomendado configurable, usado para detectar pacientes con valores desactualizados.

---

## 8. Modelo de datos

### 8.1 Diagrama de entidades

```mermaid
erDiagram
    PROFESIONAL ||--o{ PACIENTE : atiende
    PROFESIONAL ||--o{ FINANCIADOR : configura
    PACIENTE }o--o| FINANCIADOR : "cubierto por"
    PACIENTE ||--o{ VALOR_SESION : "historial de aranceles"
    PACIENTE ||--o{ SESION : tiene
    SESION ||--o{ CARGO : genera
    CARGO }o--o| FINANCIADOR : "responsable (si aplica)"
    PAGO ||--o{ APLICACION_PAGO : distribuye
    CARGO ||--o{ APLICACION_PAGO : recibe
    PACIENTE ||--o{ PAGO : "abona (particular)"
    FINANCIADOR ||--o{ PAGO : "abona (institución)"
```

### 8.2 Entidades (detalle)

#### `profesionales`
El tenant. En el MVP hay uno solo, pero el FK va en todas las tablas.
- `id`, `nombre`, `email`, datos de contacto/fiscales
- `arancel_referencia` (valor mínimo recomendado, para alertas)
- settings varios (política de no-show, etc.)

#### `financiadores`
Obras sociales, prepagas e IPROSS. Configurables por profesional.
- `id`, `profesional_id`, `nombre`
- `tipo`: `obra_social` | `prepaga` | `ipross` | `otro`
- `modalidad_cobro`: `paga_institucion` (obra social) | `paga_familia` (IPROSS) | `copago` (prepaga)
- `plazo_pago_dias` (ej. 60) o `esquema_pago`: `mes_vencido` | `dias_fijos`
- `requiere_facturacion`: bool
- `dia_limite_presentacion` / `fecha_corte`: para calcular cuándo hay que presentar
- `observaciones`

#### `pacientes`
- `id`, `profesional_id`, `nombre`, `apellido`, contacto
- `estado`: `activo` | `pausado` | `en_alta` | `inactivo`
- `tipo_cobertura`: `particular` | `obra_social` | `prepaga` | `ipross`
- `financiador_id` (nullable — null si es particular)
- `frecuencia`: `semanal` | `quincenal` | `mensual` | `bisemanal` (2x semana)
- `forma_pago`: `transferencia` | `efectivo`
- `solicita_factura`: bool (default false)
- `observaciones`: text
- `fecha_alta` (inicio de tratamiento)
- **Derivados** (no se guardan, se calculan): `valor_actual`, `fecha_ultimo_aumento`, `saldo`.

> Se modela `financiador_id` en el paciente (no un enum suelto) para poder configurar plazos y reglas por institución.

#### `valores_sesion` (historial de aranceles)
Versiona el valor de cada paciente. Resuelve "valor actual" y "fecha del último aumento" sin perder historia.
- `id`, `paciente_id`
- `valor_total`: importe total de la sesión
- `copago`: nullable (solo prepaga — lo que paga el paciente; el resto lo paga la institución)
- `vigente_desde`: date
- El **valor actual** es el registro con `vigente_desde` más reciente. El **último aumento** es su fecha.

#### `sesiones`
- `id`, `paciente_id`, `profesional_id`
- `fecha_hora`
- `estado`: `programada` | `realizada` | `cancelada` | `ausente` — contesta **una** pregunta: ¿pasó y cobra? (D-020)
- `repone_sesion_id`: nullable. El eje **logístico**, separado del estado: esta sesión repone a aquella. Reemplaza a los viejos estados `recuperada`/`reprogramada`, que eran el mismo comportamiento financiero con otra etiqueta.
- `valor_total_snapshot`, `copago_snapshot`: **se congelan** al pasar a `realizada` (no se recalculan si después cambia el arancel). Antes de eso la sesión igual tiene precio: se deriva del arancel del paciente (D-019).
- `genera_cargo`: bool derivado, override manual posible (ver reglas).
- `motivo`: nullable (para canceladas)
- `observaciones`

#### `cargos` (el "debe")
Una obligación de cobro. Una sesión de prepaga genera **dos** cargos (paciente + financiador).
- `id`, `sesion_id`, `paciente_id`, `profesional_id`
- `responsable`: `paciente` | `financiador`
- `financiador_id`: nullable (solo si responsable = financiador)
- `monto`
- `estado`: `pendiente` | `cobrado_parcial` | `cobrado` | `anulado`
- **Campos de gestión (solo cargos de financiador / obra social):**
  - `estado_gestion`: `pendiente_facturacion` | `facturado` | `presentado` | `cobrado` | `rechazado`
  - `fecha_facturacion`, `nro_factura`
  - `fecha_presentacion`
  - `fecha_estimada_cobro` (calculada: presentación + plazo del financiador)
  - `fecha_cobro_real`
- **Derivado:** `saldo` = `monto` − suma de aplicaciones de pago.

#### `pagos` (el "haber")
Dinero recibido. Puede cubrir varias sesiones.
- `id`, `profesional_id`, `fecha`, `monto`
- `medio`: `transferencia` | `efectivo`
- `origen`: `paciente` | `financiador`
- `paciente_id` / `financiador_id` (según origen)
- `referencia`: nro de operación / comprobante (nullable)

#### `aplicaciones_pago` (pivot pago ↔ cargo)
Distribuye un pago entre uno o varios cargos. Es lo que permite:
- pago por sesión individual,
- pago mensual agrupado ("me pagó todo junio junto"),
- pagos parciales / deuda arrastrada.

Campos: `id`, `pago_id`, `cargo_id`, `monto_aplicado`.

#### (Fase agenda) `turnos_recurrentes`
Plantilla de recurrencia que genera sesiones `programada` a futuro (día, hora, frecuencia). La agenda se materializa en `sesiones`.

---

## 9. Reglas de negocio

Estas reglas son el corazón del sistema. Deben implementarse de forma centralizada (services / actions), no dispersas en controllers.

1. **Congelamiento de valor.** El valor de una sesión se snapshotea al pasar a `realizada`. Si después cambia el arancel del paciente, las sesiones ya realizadas **no** se recalculan. Una sesión que todavía no congeló igual muestra su precio previsto, derivado del arancel vigente (D-019).
2. **Generación de cargos.** Solo generan cargo las sesiones en estado `realizada`. `programada`, `cancelada` y `ausente` **no** generan cargo. Que una sesión reponga a otra no cambia nada de esto (D-020).
3. **Cancelación con anticipación → no se cobra.** Es el caso explícito del profesional.
4. **Ausencia (no-show)** sin aviso: política **configurable** (por defecto no genera cargo; se puede marcar como cobrable por paciente o global).
5. **Reprogramación.** La sesión original queda `cancelada` (sin cargo) y se crea una nueva que traza a ella vía `repone_sesion_id`.
6. **Recuperación.** Una sesión que compensa a otra perdida por feriado/vacaciones traza a la original vía `repone_sesion_id`. Su estado es el que corresponda: si se hizo es `realizada` y cobra como cualquier otra.
7. **Prepaga = doble cargo.** Una sesión de prepaga genera un cargo `paciente` por el `copago` y un cargo `financiador` por el resto (`valor_total − copago`).
8. **Obra social = circuito de gestión.** El cargo de obra social recorre `pendiente_facturacion → facturado → presentado → cobrado`. La `fecha_estimada_cobro` se calcula según el `plazo`/`esquema` del financiador.
9. **IPROSS = familia, mes vencido.** El cargo es al paciente/familia, pero con vencimiento el mes siguiente.
10. **Un pago, varios cargos.** Vía `aplicaciones_pago`. El saldo de cada cargo y la cuenta corriente del paciente se recalculan a partir de las aplicaciones.
11. **Cuenta corriente.** `saldo_paciente = Σ cargos_responsable_paciente − Σ pagos_aplicados`. Al día = 0; deuda = > 0. Se recomienda cachear el saldo por performance, pero la fuente de verdad son cargos + aplicaciones.
12. **Aranceles individuales.** Cada aumento se registra por paciente en `valores_sesion`. No hay aumentos globales automáticos (aunque puede ofrecerse un asistente de aumento masivo opcional).

---

## 10. Flujos principales

**Registrar una sesión realizada (particular)**
1. El profesional marca la sesión como `realizada`.
2. El sistema snapshotea el valor vigente y genera un cargo `pendiente` al paciente.
3. La cuenta corriente del paciente refleja la deuda.

**Cobrar (pago mensual agrupado)**
1. El profesional registra un pago por transferencia de $X.
2. Selecciona a qué cargos pendientes se aplica (o el sistema aplica FIFO por antigüedad).
3. Los cargos pasan a `cobrado`/`cobrado_parcial`; el saldo se actualiza.

**Sesión de prepaga**
1. Al marcarla `realizada` se generan dos cargos: copago (paciente) y resto (prepaga).
2. Se cobran por separado, cada uno con su circuito.

**Gestión de obra social**
1. Sesiones realizadas del mes → cargos de financiador `pendiente_facturacion`.
2. Se facturan y presentan (se cargan fechas) → `presentado`, con `fecha_estimada_cobro`.
3. Cuando ingresa el pago → `cobrado`, con `fecha_cobro_real`.

---

## 11. Reportes y tablero

Vistas que responden directamente a los dolores del profesional:

- **Resumen del mes:** sesiones realizadas (cuánto trabajé), pagos recibidos (cuánto cobré), cargos pendientes (cuánto falta cobrar).
- **Pendiente por obra social:** por institución, con montos y fechas estimadas de cobro; alerta de facturaciones por presentar.
- **Deudores:** pacientes con saldo > 0, monto exacto y antigüedad de la deuda.
- **Estado de cuenta por paciente:** detalle de cargos y pagos, saldo al día.
- **Pacientes desactualizados:** por debajo del `arancel_referencia` o sin aumento hace más de N meses (candidatos a ajuste).
- **(Con agenda) Proyección de ingresos:** sesiones agendadas × valor.

---

## 12. Stack técnico

> **Nada de esto está escrito en piedra — menos que nada lo técnico.** El stack es una hipótesis de trabajo, no un contrato. Cada elección se revisa cuando aparece un motivo real. Las versiones y decisiones vigentes se registran en `docs/DECISIONES.md`.

- **Backend:** Laravel 12
- **Interactividad:** Livewire 4 (+ Alpine.js, que viene con Livewire). *El README original decía Livewire 3; se adoptó la 4 por ser el estable actual — ver decisión en `docs/DECISIONES.md`.*
- **Estilos:** Tailwind CSS 4 (ya integrado vía el plugin de Vite).
- **Base de datos:** **SQLite** en desarrollo, y por un buen tiempo. El salto a MariaDB/MySQL (u otro motor más potente) queda para mucho más adelante, cuando el volumen o el multi-tenant lo justifiquen. El esquema se diseña agnóstico para que el cambio no duela.
- **Entorno de desarrollo:** Windows + XAMPP. Producción (Linux/Apache) es un horizonte futuro, no una restricción de hoy.
- **Agenda (fase 2):** FullCalendar integrado vía Alpine, o vista de calendario propia en Livewire.
- **Importación:** lector de Excel/CSV (maatwebsite/excel) para el onboarding — casi todos los usuarios objetivo vienen de Excel.
- **Filament (en evaluación, con dudas):** se contempla **solo para el back-office de administración** (gestión de las cuentas del SaaS / superadmin). La **UI del profesional (usuario común) se hace custom** con Livewire, no con Filament. Decisión abierta.

---

## 13. Arquitectura y consideraciones SaaS (multi-tenant)

- **Multi-tenancy recomendada para el MVP: single-database con `profesional_id` + global scope.** Con estos volúmenes (~32 pacientes por profesional) alcanza y sobra, y evita la complejidad de DB-por-tenant.
- Si más adelante se necesita aislamiento fuerte de datos, evaluar `stancl/tenancy` (DB por tenant). El esquema ya está preparado porque el `profesional_id` viaja en todas las tablas.
- **Suscripciones (futuro):** Laravel Cashier, o integración con **MercadoPago** por el mercado argentino.
- **Onboarding:** el importador de Excel es una feature de adopción clave — baja la fricción de migrar desde la planilla.
- **Lógica de negocio en services/actions**, no en controllers ni en componentes Livewire, para que las reglas (cargos, aplicaciones, circuito de obra social) sean testeables y reutilizables entre la UI y una futura API.

---

## 14. Roadmap por fases

**Fase 1 — Núcleo financiero (MVP)**
Pacientes, financiadores, valores/aumentos, sesiones, cargos, pagos, aplicaciones, cuenta corriente, tablero y reportes. Importador de Excel.

**Fase 2 — Agenda**
Turnos recurrentes, materialización de sesiones, feriados/vacaciones, recuperaciones y reprogramaciones enganchadas al circuito de cobros.

**Fase 3 — SaaS**
Registro de profesionales, multi-tenancy, planes y suscripción (MercadoPago), superadmin.

**Fase 4 — Extras**
Recordatorios (WhatsApp/Telegram), facturación electrónica AFIP, conciliación bancaria automática, portal del paciente.

---

## 15. Decisiones abiertas

- **Nombre del producto.** *Consultorio* es provisional. Otras direcciones: algo que comunique "control de cobros" más que "agenda".
- **Política de no-show:** ¿global o por paciente? ¿cobra o no cobra por defecto?
- **Lotes de facturación de obra social:** ¿modelar una entidad `presentaciones` que agrupe cargos, o manejar las fechas cargo por cargo en el MVP y agrupar después?
- **Aplicación de pagos:** ¿manual (el profesional elige a qué cargos) o automática FIFO por antigüedad, con override manual? (Recomendado: automática con override.)
- **Cuenta corriente:** ¿saldo cacheado en `pacientes` o siempre calculado on-the-fly? (Recomendado: cacheado + recálculo en eventos.)
- **Frecuencia:** ¿enum cerrado o esquema flexible para casos raros?
