# Análisis: necesidad de la clienta vs. estado actual

> Fecha: 2026-07-26. Contrasta el brief que mandó la profesional (amiga/clienta) contra lo que
> hoy está efectivamente construido. Fuente del "qué hay": `docs/ROADMAP.md`, `docs/DECISIONES.md`
> (D-001…D-023), `docs/BITACORA.md` y el código (`app/Models`, `app/Services`, `app/Actions`,
> `app/Livewire`). No es una decisión ni cambia el diseño — es una foto para conversar el rumbo.

---

## TL;DR

**Venimos bien, y venimos alineados.** Lo que ella puso como el dolor central —"no es la agenda,
es no saber quién me debe, cuánto cobré y cuánto me falta"— es exactamente el eje sobre el que se
construyó todo. El núcleo financiero para **particular, IPROSS y prepaga** está cerrado de punta a
punta: ficha, sesiones, cobros, corrección de errores, estado de cuenta por paciente y tablero
general. Suite en 114 tests verdes.

Quedan **dos huecos que importan**, y uno pesa más que el otro:

1. **El circuito de obra social por discapacidad** (facturé / presenté / cuándo me pagan / cuándo
   ingresó). Es la mitad de sus pacientes y hoy está a medio construir: sabemos *cuánto* le deben
   las obras sociales, pero no el *seguimiento temporal* de cada presentación. **Este es el que hay
   que priorizar.**
2. **La agenda + frecuencia** como ella la imagina (recuperaciones por feriados, campo de
   frecuencia en la ficha). Hay una base, falta la vuelta que la cierra. Menos urgente: ella misma
   dice que la agenda no es el problema.

---

## Cuadro de cobertura, punto por punto

Cada cosa que pidió, contra lo que hay. Leyenda: ✅ hecho · 🟡 parcial · ⛔ falta.

### Ficha del paciente

| Lo que pidió | Estado | Dónde vive / qué falta |
|---|:--:|---|
| Tipo de paciente (particular / OS / prepaga / IPROSS) | ✅ | Se **deriva** de la cobertura asignada, no se tipea suelto (D-016). Una sola fuente de verdad. |
| Valor actual de la sesión | ✅ | `pacientes.arancel`, editable por paciente (D-018). |
| Forma de pago (transferencia / efectivo) | ✅ | `forma_pago`. |
| Si solicita factura | ✅ | `solicita_factura`. |
| Observaciones | ✅ | `observaciones`. |
| Registro de pago | ✅ | Cobro por sesión + anticipos, con corregir/borrar el pago mal cargado (D-021/D-022). |
| Copago (prepaga) | ✅ | `pacientes.copago` + congelado por sesión (D-023). |
| **Fecha del último aumento** | 🟡 | Los cambios de arancel se **auditan** (quién/cuándo/valor viejo→nuevo, D-013/D-018), así que el dato existe y es rastreable. Falta mostrarlo como "último aumento: dd/mm" en la ficha, y no hay historial versionado de aranceles (`ValorSesion` sigue diferido, D-014). |
| **Frecuencia de atención** | ⛔ | **Diferida a propósito** (D-011): se consideró info de agenda, no del circuito de plata. No hay campo `frecuencia` en la ficha todavía. Es de las cosas más visibles que faltan del brief. |

### Sesiones

| Lo que pidió | Estado | Dónde vive / qué falta |
|---|:--:|---|
| Cada sesión registrada | ✅ | Modelo `Sesion`, alta desde la ficha y desde la agenda. |
| Marcar realizada / cancelada | ✅ | `estado` (D-020). |
| Marcar reprogramada / recuperada | 🟡 | Se rediseñó: "reprogramada/recuperada" ya no son *estados*, son **logística** — una sesión repone a otra vía `repone_sesion_id` (D-020). La estructura está; **falta la UI** para marcar "esta repone a aquella". Funcionalmente el cobro ya es correcto (una recuperación realizada cobra como cualquier otra). |
| Cancelación anticipada no se cobra | ✅ | Regla central: solo `realizada` genera saldo (axioma 6). |
| Congelar el valor al realizarse | ✅ | `valor_snapshot` + `copago_snapshot` (axioma 5). Un aumento no reescribe el pasado. |

### Estado de cuenta y visión del trabajo (el corazón del pedido)

| Lo que pidió | Estado | Dónde vive / qué falta |
|---|:--:|---|
| Quién está al día / quién debe / cuánto exacto | ✅ | `CuentaCorriente::saldo()` por paciente, visible en el listado y la ficha. |
| Estado de cuenta automático por paciente | ✅ | Ficha con detalle de sesiones y pagos. |
| Cuánto cobré este mes | ✅ | Tablero (`Services\Tablero`, D-015): cobrado del mes. |
| Cuánto trabajé este mes | ✅ | Tablero: facturado del mes (Σ sesiones realizadas). |
| Cuánto me falta cobrar | ✅ | Tablero: "me deben", abierto en **pacientes vs. instituciones** (D-023). |
| Cuánto tengo pendiente de las obras sociales (monto) | ✅ | `CuentaCorriente::pendienteInstitucion()`. El **cuánto** ya está. |
| Estado de cuenta imprimible por paciente | ⛔ | Anotado en el roadmap, no construido. |
| "Pacientes desactualizados" (bajo arancel de referencia) | ⛔ | Diseñado en el README, no construido. |

### Modalidades de pago

| Modalidad | Estado | Detalle |
|---|:--:|---|
| Particular con valor individual | ✅ | Arancel por paciente, ajuste caso por caso, auditado. Cubre "cada uno paga distinto". |
| Prepaga con copago | ✅ | El paciente paga el copago, la prepaga el resto; el split se deriva sin doble contabilidad (D-023). |
| IPROSS (familia paga, mes vencido) | 🟡 | Clasificado correctamente (paga la familia, todo a cargo del paciente). Falta modelar el **vencimiento "mes vencido"** como fecha esperada de cobro. |
| **Obra social por discapacidad** | 🟡 | **Ver sección aparte — es el hueco principal.** |

### Circuito de obra social — el hueco grande

Ella lo pidió con nombre y apellido: *"registrar cuándo se realizó la sesión, cuándo se facturó,
cuándo se presentó la documentación, cuándo debería ingresar el pago y cuándo efectivamente
ingresó."*

| Etapa | Estado |
|---|:--:|
| Cuánto me deben las obras sociales (monto total y por institución) | ✅ |
| Cada OS con su propio plazo de pago (60 días, mes vencido) | ⛔ |
| Cuándo se facturó / nº de factura | ⛔ |
| Cuándo se presentó la documentación | ⛔ |
| Cuándo *debería* ingresar (vencimiento estimado) | ⛔ |
| Cuándo ingresó efectivamente | ⛔ |
| Alerta de facturación por presentar fuera de fecha | ⛔ |

Esto es la **"Capa 2"** que las decisiones dejaron explícitamente para su propia vuelta (D-016,
D-023, y el ítem "Circuito de obra social" abierto en el roadmap). El modelo ya está preparado
para recibirlo (los financiadores existen, el paciente está clasificado, el pendiente institucional
se calcula) — falta construir el seguimiento temporal de cada presentación.

### Agenda

| Lo que pidió | Estado | Detalle |
|---|:--:|---|
| Ver los turnos / sesiones por paciente | 🟡 | Agenda liviana (D-017): vista semanal, alta simple y por serie (semanal/quincenal/mensual), validación de solapamiento. |
| Cambios de horario / reprogramaciones | 🟡 | Se puede editar el turno; falta el enganche fino con "repone a". |
| Recuperaciones por feriados / vacaciones | ⛔ | Feriados y vacaciones no están modelados (roadmap Fase 2). |

---

## Qué está bien logrado (para destacar)

1. **El eje es el correcto.** Ella dijo textual "lo que más me cuesta no es la agenda, es el
   control de los pagos". Todo el proyecto se ordenó alrededor de eso: la agenda es soporte, no
   núcleo. No hubo que reencauzar nada al leer su brief — ya estaba apuntado ahí.
2. **El saldo es confiable y auditable.** El estado de cuenta sale siempre de la misma fórmula
   (cargos − pagos), la ficha y el tablero no pueden divergir, y cada corrección de plata deja
   rastro de quién y por qué. Justo el dolor que ella describe ("recién semanas después descubro
   que quedó una sesión sin pagar") es lo que esto mata.
3. **Las cuatro modalidades ya están modeladas**, incluidos los casos finos: el copago de prepaga,
   el particular con valor propio ajustado caso por caso, la distinción entre "qué cobertura tiene"
   y "quién le paga" (que en su consultorio no siempre coinciden).
4. **El error humano tiene salida.** El cero de más al cargar un pago se corrige en su línea, con
   auditoría — no es un callejón sin salida (D-022). Es exactamente la clase de desprolijidad que
   ella menciona.
5. **Se cobra desde donde se piensa.** El cobro es una flecha entre "lo que debe" y "lo que pagó",
   sobre la sesión que estás mirando (D-021), en vez de un formulario aparte que te obliga a
   re-elegir. La UI sigue la forma del acto.

---

## Qué falta, por prioridad

**Prioridad 1 — Circuito de facturación de obra social (Capa 2).**
Es la mitad de sus pacientes y es lo único del brief que está sustancialmente sin construir. Sin
esto, ella sabe *cuánto* le deben las OS pero no puede contestar "¿esto ya lo presenté? ¿cuándo me
tendría que entrar? ¿se me pasó la fecha de presentación?". Es el complemento natural del split que
ya se hizo.

**Prioridad 2 — Frecuencia en la ficha.**
Barato y muy visible. Ella lo pidió explícito y hoy no está. Cierra la ficha tal como ella la
imagina (semanal / quincenal / mensual / 2x semana).

**Prioridad 3 — Cerrar la agenda.**
Feriados/vacaciones y el enganche de recuperaciones/reprogramaciones. Ella lo quiere, pero ella
misma lo pone como lo menos urgente.

**Prioridad 4 — Detalles del brief que suman poco esfuerzo:**
- Mostrar "fecha del último aumento" en la ficha (el dato ya se audita, falta exponerlo).
- Vencimiento "mes vencido" para IPROSS como fecha esperada.
- Estado de cuenta imprimible por paciente y reporte de "pacientes desactualizados" (ambos ya
  pensados en el diseño).

**Facilitador de arranque:** ella se ofreció a mandar una **planilla con sus ~32 pacientes reales
anonimizados**. Vale la pena aceptarla ya: valida el mix real (¿cuántas OS distintas? ¿qué plazos?)
justo antes de diseñar la Capa 2, que es donde ese detalle importa. También destraba el importador
de Excel del roadmap, que es la feature de adopción.

---

## Una frase para contestarle

> "Lo que más te dolía —saber en cualquier momento quién te debe, cuánto cobraste y cuánto te
> falta— ya está funcionando para particulares, IPROSS y prepagas, con el estado de cuenta al día
> por paciente. Lo que sigue es el seguimiento fino de las obras sociales (cuándo facturaste,
> cuándo presentaste, cuándo te tendrían que pagar), que es la mitad de tus pacientes y es lo
> próximo en la lista. Mandame la planilla anonimizada y arranco justo por ahí."
