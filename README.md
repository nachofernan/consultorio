# Sistema de gestión de pacientes y cobros para profesionales de la salud

> **Nombre provisional:** *Consultorio* (a definir — ver *Decisiones abiertas*).
> **Estado:** núcleo financiero funcionando de punta a punta (Laravel 12 + Livewire 4 + Tailwind 4). Pacientes, sesiones, cobros, cuenta corriente, presentaciones de obra social (etiqueta de seguimiento), facturación y tablero, con la agenda liviana como soporte.
> **Vertical inicial:** psicología (consultorio unipersonal). Pensado para escalar a otros profesionales de la salud que hoy administran todo en Excel.

> ⚠️ **Nota sobre el modelo de datos.** Este README describe el sistema **como está construido hoy**. El diseño *real* difiere del plan original en dos puntos grandes, ya decididos y registrados en `docs/DECISIONES.md`: **no existe la entidad `Cargo` ni la tabla `aplicaciones_pago`** (el "debe" se deriva de las sesiones realizadas y el "haber" de los cobros — D-014/D-034), y **no existe `valores_sesion`** (el arancel vive en el paciente y la sesión lo congela — D-018/D-019). Las secciones §8 y §9 reflejan el modelo vigente; si algo choca con `docs/DECISIONES.md`, manda la decisión más reciente.

---

## 0. Estado del proyecto y cómo levantarlo

El **núcleo financiero está construido y probado**: pacientes con multi-tenant, sesiones con congelamiento de valor, cobros (bloques de imputación), cuenta corriente con saldo partido paciente/institución, presentaciones de obra social como etiqueta de seguimiento, facturas de seguimiento, el tablero de cobros y una agenda liviana. Se sigue trabajando en pasos chicos siguiendo el `CLAUDE.md`.

**Requisitos:** PHP 8.2+, Composer 2, Node 18+. En Windows, XAMPP ya trae PHP y la base.

**Levantar en desarrollo:**

```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate --seed  # crea las tablas sobre SQLite y siembra datos de ejemplo
npm install
npm run dev                 # Vite en watch (assets)
php artisan serve           # http://127.0.0.1:8000
```

La base de datos de desarrollo es **SQLite** (`database/database.sqlite`, se crea sola). No hace falta configurar MariaDB/MySQL para trabajar. El seeder deja un profesional de ejemplo (`cata@cata.com` / `password`) con pacientes de las cuatro modalidades.

Hay un **manual de uso** dentro de la propia app, en la ruta `/manual` (link *Ayuda* en la barra): documenta cada pantalla con capturas-maqueta y datos de ejemplo.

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
Pacientes → Sesiones → Cobros → Cuenta corriente → Reportes (sin entidad `Cargo`: el "debe" se deriva).
Con esto solo ya se resuelve el 80% del dolor. **Ya construido y en verde.**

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

- **Paciente**: persona atendida. Tiene una **cobertura** (quién lo cubre; puede no tener = particular).
- **Financiador**: institución que paga o co-paga (obra social, prepaga, IPROSS). Los particulares no tienen financiador.
- **Cobertura**: el único eje financiador del paciente. La **cobertura** (`cobertura_financiador_id`) es quién lo afilia; el `tipo_cobertura` (particular / obra_social / prepaga / ipross) se deriva de ella. Quién termina poniendo la plata de cada sesión lo decide cada **cobro** (D-034), no un pagador fijo del paciente.
- **Sesión**: un turno atendido o previsto. Tiene un estado y, al pasar a `realizada`, **congela** el valor vigente del paciente (`valor_snapshot`).
- **Arancel**: el importe de la sesión de un paciente. Vive en el paciente (`pacientes.arancel`), no en una tabla de versiones. Los cambios se auditan en `registros_auditoria`; el "valor vigente" es el arancel actual y el "último aumento" sale de la auditoría.
- **Cargo**: *concepto, no entidad.* El "debe" **no** se materializa en una tabla: se **deriva** de las sesiones que generan saldo (`realizada`), menos los cobros ya resueltos (D-034). El reparto paciente/institución lo llevan los cobros, no una fórmula por sesión.
- **Cobro**: un **bloque de imputación** sobre la deuda de una sesión (el primitivo técnico es "imputación"; se llama `Cobro` por legibilidad). Cada uno tiene `monto`, a quién se le imputa (`financiador_id`; null = el paciente) y un `estado` (`pendiente` | `cobrado` | `condonado`). Una sesión realizada puede tener de 0 a N cobros: el usuario los crea al decidir algo sobre una tajada de la deuda; la sesión **no** los siembra sola (D-034). `sesion_id` nullable (un adelanto suelto queda previsto, sin modelar aún). `medio_pago`/`fecha_cobro` se llenan solo cuando pasa a `cobrado`.
- **Cuenta corriente**: `Σ valor_snapshot de sesiones que cobran − Σ cobros cobrado/condonado` de un paciente. Saldo 0 = al día; > 0 = deuda; < 0 = a favor. Se parte en `deudaPaciente()` + `pendienteInstitucion()`, con la invariante `deuda + pendiente == saldo`.
- **Presentación**: etiqueta simple sobre los **cobros institucionales** de un paciente que se presentan juntos a una obra social/prestador. Recorre `creada → presentada → cobrada / rechazada` (hoy son **etiquetas**: cambiar el estado no mueve plata). Su `monto()` se deriva de la Σ de esos cobros; el período es opcional. Se arma y edita desde la ficha (D-025).
- **Factura**: comprobante de **seguimiento**, único para particular y obra social (D-028). Agrupa sesiones y deriva su monto; **no toca el saldo ni AFIP**.
- **Arancel de referencia**: valor mínimo recomendado configurable, usado para detectar pacientes con valores desactualizados.

---

## 8. Modelo de datos

> **El "debe" no es una tabla.** El diseño construido **no tiene** entidad `Cargo` ni `aplicaciones_pago` ni `valores_sesion` (D-014/D-034). El "debe" se **deriva** de las sesiones que generan saldo, menos los cobros ya resueltos; el reparto paciente/institución lo llevan los cobros. El diagrama refleja el esquema real.

### 8.1 Diagrama de entidades

```mermaid
erDiagram
    PROFESIONAL ||--o{ PACIENTE : atiende
    PROFESIONAL ||--o{ FINANCIADOR : configura
    PACIENTE }o--o| FINANCIADOR : "cobertura"
    PACIENTE ||--o{ SESION : tiene
    SESION ||--o{ COBRO : "imputa (0..N)"
    COBRO }o--o| FINANCIADOR : "a cargo de (null = paciente)"
    COBRO }o--o| PRESENTACION : "etiqueta (obra social)"
    COBRO }o--o| FACTURA : "etiqueta (comprobante)"
    PRESENTACION }o--|| FINANCIADOR : "se presenta a"
    REGISTRO_AUDITORIA }o--|| PACIENTE : "audita campos"
```

### 8.2 Entidades (detalle)

#### `profesionales`
El tenant. En el MVP hay uno solo, pero el `profesional_id` va en **todas** las tablas del dominio (axioma 4), con global scope.
- `id`, `nombre`, `email`, datos de contacto
- *(Futuro)* `arancel_referencia`, settings (política de no-show). Aún no construidos.

#### `financiadores`
Obras sociales, prepagas e IPROSS. Configurables por profesional. CRUD Livewire propio.
- `id`, `profesional_id`, `nombre`
- `tipo`: `obra_social` | `prepaga` | `ipross` | `otro`
- `esquema_pago`: `dias_fijos` | `mes_vencido` (nullable) — cómo se calcula la fecha estimada de cobro.
- `plazo_dias`: nullable (usado por `dias_fijos`: presentación + N días).
- `dia_limite_presentacion`: nullable (día del mes hasta el que hay que presentar; ancla la alerta "por presentar fuera de fecha").
- `activo`: bool (baja lógica; no se borra).
- `observaciones`

#### `pacientes`
- `id`, `profesional_id`, `nombre`, `apellido`, `fecha_nacimiento` (date, nullable), `dni` (nullable), `telefono`, `email`
- `estado`: `activo` | `pausado` | `en_alta` | `inactivo` (baja lógica)
- `tipo_cobertura`: `particular` | `obra_social` | `prepaga` | `ipross` — **se deriva** de la cobertura.
- `cobertura_financiador_id`: nullable — único eje financiador. Quién cubre al paciente (null = particular). Quién paga cada sesión lo decide cada cobro (D-034).
- `frecuencia_atencion`: nullable — `semanal` | `dos_semanales` | `quincenal` | `mensual`. Referencia de cadencia; la real la define cada sesión. Sus cambios se auditan.
- `arancel`: nullable — el valor vigente de la sesión (D-018). Sus cambios se auditan.
- `copago`: nullable — dato de referencia (la parte fija que paga el paciente en prepaga). Sin lógica que lo dispare desde que el split vive en los cobros (D-034).
- `forma_pago`: `transferencia` | `efectivo` (default de la ficha; el medio real vive en cada cobro).
- `duracion_sesion_min`: duración habitual, para prellenar el alta de turnos.
- `solicita_factura`: bool. `observaciones`: text. `fecha_alta`: date.
- **Derivados** (no se guardan): `valorVigente()`, "último aumento" (de la auditoría), `saldo` y su split.

#### `sesiones`
- `id`, `paciente_id`, `profesional_id`, `fecha_hora`, `duracion_minutos` (default 50)
- `estado`: `programada` | `realizada` | `cancelada` | `ausente` — contesta **una** pregunta: ¿pasó y cobra? (D-020). La regla de qué estados generan saldo vive centralizada en el modelo `Sesion`, no en la columna.
- `repone_sesion_id`: nullable. Eje **logístico** separado del estado: esta sesión repone a aquella. Reemplaza a los viejos `recuperada`/`reprogramada` (D-020).
- `valor_snapshot`: **se congela** al pasar a `realizada` (axioma 5; no se recalcula si después cambia el arancel). Antes, la sesión muestra su valor previsto derivado del arancel del paciente (D-019). Enteros de pesos (D-007). El reparto paciente/institución no vive acá: lo llevan los cobros (D-034).
- `observaciones`
- La sesión **no** carga las etiquetas de presentación ni de factura: esas viven en cada cobro (`cobros.presentacion_id` / `cobros.factura_id`, D-029), no en la sesión.
- **Relación:** `cobros()` (los bloques de imputación de su deuda, 0..N). **Derivados:** `generaSaldo()`, `valorPrevisto()`.

#### `cobros` (los bloques de imputación — D-029/D-034)
Cada cobro es una tajada de la deuda de una sesión. **No hay tabla de aplicaciones** (D-014): un cobro agrupado de varias sesiones son varios registros; un parcial, dos registros con la misma `sesion_id`.
- `id`, `profesional_id`, `monto` (entero, D-007)
- `sesion_id`: nullable (`nullOnDelete`) — la sesión cuya deuda divide. Null = plata sin adjudicar / adelanto (caso previsto, sin modelar en Etapa 1).
- `financiador_id`: nullable (`nullOnDelete`) — a quién se le imputa. **Null = lo paga el paciente**; con valor = esa obra social / prepaga / financiador.
- `estado`: `pendiente` | `cobrado` | `condonado` (`Cobro::ESTADOS`; string, sin enum de DB). `pendiente` = aún no entró la plata; `cobrado` = entró; `condonado` = baja de la deuda sin plata.
- `presentacion_id`: nullable (`nullOnDelete`) — **etiqueta** de lote de obra social, si se agrupó (D-029).
- `factura_id`: nullable (`nullOnDelete`) — **etiqueta** de comprobante, si se facturó (D-029).
- `medio_pago`: `transferencia` | `efectivo`… (nullable, sin enum). `fecha_cobro`: date (nullable). Ambos se llenan **solo** al pasar a `cobrado`.

#### `presentaciones` (etiqueta de obra social — D-025)
Etiqueta sobre los cobros institucionales de un paciente (vía `cobros.presentacion_id`) que se presentan juntos. No materializa plata: su monto se deriva.
- `id`, `profesional_id`, `financiador_id`, `paciente_id`
- `periodo`: date **nullable** (un mes, normalizado al primer día; o sin período — puede cruzar meses)
- `estado`: `creada` → `presentada` → `cobrada` / `rechazada` (**etiquetas**: no mueven plata todavía)
- `fecha_presentacion`, `fecha_cobro_real`: nullable (columnas dormidas hasta cablear las acciones)
- **Derivado:** `monto()` (Σ del monto de sus cobros).
- La **factura** está desacoplada: la presentación ya no la carga; su asociación con `Factura` se cablea más adelante.

#### `facturas` (comprobante de seguimiento — D-028)
Registro de comprobantes emitidos, **único** para particular y obra social. Fino: **no toca plata, ni el saldo, ni AFIP**.
- `id`, `profesional_id`
- `paciente_id` **o** `financiador_id` (exactamente uno, según receptor — patrón de D-024, validado en el borde)
- `numero` (sin `unique`), `fecha_emision`, `tipo` (A/B/C, nullable), `observaciones`
- Agrupa **cobros** vía `cobros.factura_id` (D-029, no sesiones). **Derivado:** `monto()` (Σ del monto de sus cobros).

#### `registros_auditoria` (append-only — D-013)
Tabla polimórfica que registra los cambios de **campos de seguimiento** (arancel, estado, forma de pago, copago, cobertura, valor/estado de sesión): quién, a qué, qué campo, valor anterior/nuevo, cuándo. Sin `updated_at`. Se audita por campo explícito desde cada Action, sin Observers. Los campos de contacto no se auditan.

#### Agenda: sin `turnos_recurrentes`
La plantilla viva de recurrencia se **descartó** (D-017): la repetición es **alta en lote** (el Action `AgendarSesionesEnSerie` materializa N sesiones `programada`). La agenda se apoya sobre `sesiones`, no al lado.

---

## 9. Reglas de negocio

Estas reglas son el corazón del sistema. Deben implementarse de forma centralizada (services / actions), no dispersas en controllers.

1. **Congelamiento de valor.** El valor de una sesión se snapshotea al pasar a `realizada` (junto con el copago). Si después cambia el arancel del paciente, las sesiones ya realizadas **no** se recalculan. Una sesión que todavía no congeló igual muestra su precio previsto, derivado del arancel vigente (D-019).
2. **Qué genera saldo.** Solo generan saldo las sesiones que `generaSaldo()` (`realizada`). `programada`, `cancelada` y `ausente` **no**. Que una sesión reponga a otra (`repone_sesion_id`) no cambia esto (D-020). No hay entidad `Cargo`: el "debe" se deriva de estas sesiones (D-014).
3. **Cancelación con anticipación → no se cobra.** Es el caso explícito del profesional.
4. **Ausencia (no-show)** sin aviso: política **configurable** (por defecto no genera saldo). *Aún no implementada como setting.*
5. **Reprogramación / recuperación.** La logística se traza con `repone_sesion_id`, independiente del estado (D-020): una sesión que se hizo es `realizada` y cobra como cualquier otra, reponga o no a otra.
6. **Split paciente / institución (D-034).** Una sesión realizada es una deuda por su valor; el reparto lo pone el usuario armando **cobros** sobre esa deuda (cada uno con su `financiador_id`: null = el paciente, no-null = la institución). Particular/IPROSS: todo en cobros del paciente; obra social: un cobro institucional; prepaga: un cobro del paciente (el copago) más uno institucional. **No hay doble cargo ni fórmula fija**: es una sesión con varios cobros.
7. **Obra social = etiqueta de seguimiento (D-025).** Los cobros institucionales se agrupan en una `Presentacion` que recorre `creada → presentada → cobrada` (o `rechazada`). Hoy son **etiquetas**: cambiar el estado no mueve plata. Que *cobrada* salde los cobros del lote (efecto en cascada) y las fechas del circuito se difieren hasta unificar cables con los cobros de las sesiones.
8. **IPROSS = familia, mes vencido.** El saldo es del paciente/familia, pero con vencimiento el mes siguiente. Fuera del circuito de presentación (no hay factura que presentar).
9. **Un cobro por tajada (D-014).** Sin `aplicaciones_pago`: un cobro agrupado de varias sesiones son varios `Cobro`; un parcial, dos registros con la misma sesión. El saldo se recalcula sobre las filas de `Cobro`.
10. **Cuenta corriente (axioma 2).** `saldo = Σ valor_snapshot de sesiones que cobran − Σ cobros cobrado/condonado`, partido en `deudaPaciente() + pendienteInstitucion()` con la invariante `deuda + pendiente == saldo`. La fuente de verdad son las sesiones y los cobros. **No se cachea** (a ~32 pacientes el recálculo on-the-fly sobra); si algún día se cachea, el cache es una proyección.
11. **Aranceles individuales.** El arancel vive en el paciente y cada cambio se **audita** (D-018); no hay aumentos globales automáticos.
12. **Facturación desacoplada (D-028).** Emitir una `Factura` es seguimiento: **no** mueve el saldo. Que la plata entre (el `Cobro` a `cobrado`) es un acto aparte.

---

## 10. Flujos principales

**Registrar una sesión realizada (particular)**
1. El profesional marca la sesión como `realizada`.
2. El sistema snapshotea el valor vigente (y el copago). La sesión pasa a generar saldo.
3. La cuenta corriente del paciente refleja la deuda (derivada, no un `Cargo`).

**Cobrar (agrupado o parcial)**
1. El profesional crea uno o más `Cobro` sobre la deuda de la sesión (uno por sesión, o varios si reparte).
2. Un cobro pasa a `cobrado` cuando entra la plata (ahí se llenan `medio_pago` y `fecha_cobro`); un parcial deja el resto de la deuda pendiente.
3. El saldo se recalcula sobre las sesiones y los cobros resueltos. No hay entidad `Cargo` que mover.

**Sesión de prepaga**
1. Al marcarla `realizada` se congela el valor. La sesión **no** se parte sola (D-034): nace como una deuda entera.
2. El usuario arma **dos cobros** sobre esa deuda: uno al paciente (el copago, `financiador_id` null) y uno a la institución (el resto, con `financiador_id`). La parte institucional sigue su circuito de obra social.

**Gestión de obra social**
1. Se arma una `Presentacion` desde la ficha: se elige el financiador (de los que tiene el paciente), un período opcional y las sesiones a presentar (con su cobro institucional).
2. Se puede **editar** (cambiar sesiones, período y estado) y avanzar la etiqueta: `presentada`, `cobrada` o `rechazada`.
3. Se opera desde la ficha del paciente; además hay un **visualizador transversal** (cross-paciente) de solo lectura en `/presentaciones` (`Presentaciones\Index`).

---

## 11. Reportes y tablero

Vistas que responden directamente a los dolores del profesional:

- **Resumen del mes:** sesiones realizadas (cuánto trabajé), cobros ingresados (cuánto cobré), deuda pendiente (cuánto falta cobrar).
- **Pendiente por obra social:** visualizador transversal de presentaciones en `/presentaciones` (cross-paciente, solo lectura), con buscador y filtro por estado. *El reporte agregado anterior se desguazó junto con el circuito viejo.*
- **Deudores:** pacientes con saldo > 0, monto exacto y antigüedad de la deuda.
- **Estado de cuenta por paciente:** detalle de sesiones y cobros, saldo al día.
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
- **Lógica de negocio en services/actions**, no en controllers ni en componentes Livewire, para que las reglas (cobros, saldo, circuito de obra social) sean testeables y reutilizables entre la UI y una futura API.

---

## 14. Roadmap por fases

**Fase 1 — Núcleo financiero (MVP)** — *casi completa.*
Pacientes, financiadores, sesiones (con congelamiento), cobros, cuenta corriente con split, circuito de obra social, facturación, tablero y reportes. **Falta:** importador de Excel, estado de cuenta imprimible, IPROSS mes vencido, campos `frecuencia`/"último aumento" en la ficha. Ver `docs/ROADMAP.md`.

**Fase 2 — Agenda**
Turnos recurrentes, materialización de sesiones, feriados/vacaciones, recuperaciones y reprogramaciones enganchadas al circuito de cobros.

**Fase 3 — SaaS**
Registro de profesionales, multi-tenancy, planes y suscripción (MercadoPago), superadmin.

**Fase 4 — Extras**
Recordatorios (WhatsApp/Telegram), facturación electrónica AFIP, conciliación bancaria automática, portal del paciente.

---

## 15. Decisiones abiertas

- **Nombre del producto.** *Consultorio* es provisional. Otras direcciones: algo que comunique "control de cobros" más que "agenda".
- **Política de no-show:** ¿global o por paciente? ¿cobra o no cobra por defecto? (Aún no implementada como setting.)
- **Cuenta corriente:** ¿saldo cacheado en `pacientes` o siempre calculado on-the-fly? Hoy se calcula on-the-fly (~32 pacientes sobran); el cache es el punto a decidir si el volumen lo pide.
- **Frecuencia del paciente:** enum vs esquema flexible; el campo sigue diferido (D-011).
- **Alcance del circuito de OS ante prepagas:** si se presenta lote ante prepagas o solo ante obras sociales (D-027, abierto).

**Cerradas** (ver `docs/DECISIONES.md`): lotes de facturación de obra social → entidad `Presentacion` (D-025). Aplicación de pagos → **sin** tabla de aplicaciones; parciales y agrupados son varios `Cobro` (D-014). Doble cargo de prepaga → split armado como cobros sobre la sesión, sin entidad `Cargo` (D-034; superó el split por copago de D-023). Facturación → entidad `Factura` satélite (D-028).
