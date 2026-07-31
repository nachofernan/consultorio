# Consultorio — Reglas del proyecto

Sistema de gestión de pacientes y **cobros** para profesionales de la salud. Web, multi-tenant
desde el diseño aunque el primer usuario sea único. El eje del producto **no es la agenda**: es
el **circuito de dinero**. La pregunta que el sistema tiene que poder contestar en cualquier
momento es *"¿quién me debe, cuánto, cuánto cobré este mes, cuánto me falta y cuánto está
pendiente de las obras sociales?"*. Todo lo demás (agenda incluida) es soporte de eso.

El contexto completo del negocio, el modelo de datos y las reglas están en `README.md`. Este
documento es cómo **se trabaja** el proyecto, no qué hace. Si hay contradicción entre este archivo
y una decisión registrada en `docs/DECISIONES.md`, manda la decisión más reciente.

Es a la vez un **proyecto real** y una **escuela**: se construye bien y se explica por qué. El
criterio para agregar algo no es "completitud técnica", es "¿esto le resuelve un dolor real de
cobranza al profesional?". Una feature que no cambia una decisión del usuario, o que no acerca
plata a estar bajo control, no se construye todavía.

## Principio cero: nada está escrito en piedra

Ninguna decisión de este proyecto —y **menos que ninguna las técnicas**— es un contrato. El
stack, la base de datos, Livewire vs Filament, la estructura de carpetas: todo es hipótesis de
trabajo revisable cuando aparece un motivo real. Lo que **sí** es estable son los axiomas de
arquitectura de más abajo, y aun esos se cambian con una charla explícita, no de contrabando.
Cuando algo se decide o se revierte, se anota en `docs/DECISIONES.md`, que es una **referencia
viva**, no una bitácora: si una decisión se rompe, se reescribe ahí mismo con el motivo nuevo, no se
apila una entrada que la derogue.

## Los modos de trabajo

Este proyecto se conversa antes de codearse. **El hilo principal —donde vos y el usuario piensan,
deciden y tocan la plata— es el centro.** Ahí se discute dominio, se cierra un diseño y se
implementa todo lo que toca el circuito de dinero: la exactitud de la plata se protege con
*presencia* (el usuario en la conversación), no con potencia. La plata no se delega.

Los agentes de `.claude/agents/` **no son rangos** (un junior, un senior, un jefe): son **fases del
trabajo**. Un subagente no le sirve al usuario, le sirve al hilo principal: es una función acotada
que corre en su propia ventana de contexto y devuelve un resultado destilado, para no ensuciar la
conversación con material crudo. Se delega el trabajo *mecánico o de fan-out*, no el juicio.

- **Explorador** (`explorador` — Haiku, solo lectura). El sabueso: rastrea dónde vive una lógica,
  cómo se conecta algo, si ya existe un service para X, y **devuelve la conclusión con rutas
  exactas, no el volcado de archivos.** Se usa cuando contestar algo implica barrer muchos archivos
  y solo importa el resultado. Buscar bien es mecánico y barato; por eso es Haiku, no porque sea
  tonto.
- **Ejecutor** (`ejecutor` — Sonnet, edita). Ejecuta **decisiones ya tomadas** en la **periferia**:
  CRUD Livewire, Blade, Tailwind, textos, tweaks de UI. Cumple con poco preámbulo y sin reabrir lo
  decidido. Si el pedido roza un nervio de plata (`app/Services/`, `app/Actions/`, saldos, cobros,
  montos), **corta y avisa**: eso vuelve al hilo principal.
- **Testeador** (`testeador` — Haiku, solo corre y reporta). Corre `php artisan test` y devuelve un
  veredicto destilado —`142 passed`, o los que fallan con su detalle— sin cargar el volcado verde
  en la conversación. **No arregla:** un test que falla nunca se maquilla para que pase; el arreglo
  se decide en el hilo principal.

Regla que ordena todo: **planear y ejecutar la plata pasan por el hilo principal, con el usuario
presente.** Los subagentes están para lo que *no* es esa decisión — encontrar, ejecutar periferia,
verificar. Si dudás de si algo es plata o periferia, es plata: preguntá antes de delegar.

### Cómo se pregunta

- Si algo no se entiende o hay ambigüedad, se pregunta **con opciones concretas** (A / B / C), no
  con un "¿cómo querés que lo haga?" abierto.
- Si el concepto es lo bastante grande como para que la respuesta correcta dependa de cosas que
  todavía no están decididas, no se ofrecen opciones: se pide charlarlo. Ejemplo: "esto toca cómo
  un cobro imputa una sesión y afecta el split paciente/institución, que todavía no está cerrado —
  conviene hablarlo antes de que escriba nada."
- Nunca se resuelve una ambigüedad de **diseño** eligiendo por cuenta propia y avisando después.
  Una ambigüedad de **implementación** (nombre de una variable, orden de dos métodos), sí.

## Cómo se trabaja

- Antes de tocar archivos, se explica qué se va a crear/modificar y por qué. Se espera confirmación
  antes de avanzar con un paso de alcance nuevo.
- Cada paso es un cambio lógico chico (una migración, un modelo, un service, un componente), no
  varios cambios de golpe.
- Si un cambio obliga a tocar otra capa, se marca explícitamente como **efecto en cascada** antes
  de hacerlo. Nunca silencioso.
- **Tocar el cálculo de saldos, o cómo un cobro imputa una sesión = efecto en cascada
  garantizado.** Cambia lo que ve el profesional en cada estado de cuenta. No se toca sin avisarlo
  como lo que es y sin un test que lo respalde.
- Si en el camino aparece algo necesario que no estaba pedido, se explica después, con el motivo.
- Git: commit al cerrar un **bloque grande**, no cada pantalla ni cada capa suelta. Una tanda de
  cambios chicos (colores, tamaños, una validación tonta, treinta tweaks de UI) se commitea junto,
  como un solo bloque. No se deja un bloque terminado sin commitear, ni se commitea a mitad de un
  cambio. El seguimiento fino de qué se hizo va al roadmap, no al historial de commits. Antes de
  tocar archivos con cambios sin commitear, se revisa `git status` / `git diff`.

## Axiomas de arquitectura

Son las reglas que no se negocian sin una conversación explícita. Todo lo demás es táctica.

1. **La exactitud de la plata es sagrada.** El estado de cuenta de un paciente tiene que ser
   siempre correcto, explicable y auditable. Si hay que elegir entre una pantalla más linda y un
   saldo confiable, gana el saldo. Ningún redondeo, ninguna suma, ningún vencimiento se calcula "a
   ojo" en una vista.

   El "auditable" también aplica al seguimiento del paciente: los cambios de **campos que son una
   decisión de seguimiento** (estado de alta/pausa, frecuencia, forma de pago, financiador/cobertura
   asignado) quedan registrados en `registros_auditoria` (tabla polimórfica: quién, a qué, qué campo,
   valor anterior/nuevo, cuándo — append-only, sin `updated_at`). Se audita **por campo explícito**,
   no el modelo completo: cada Action que cambia un campo auditable llama al registro a mano, sin
   Observers ni Events genéricos. Campos de contacto (nombre, teléfono, email) no se auditan — si se
   pisan, se pisan, no son una decisión de seguimiento. Ver `docs/DECISIONES.md` → Auditoría.

2. **Sesiones y cobros son la fuente de verdad; el saldo se deriva.** No hay entidad `Cargo`: una
   sesión realizada es una deuda por su valor congelado, y un **cobro** es un bloque de imputación
   sobre esa deuda (con su `financiador_id` —null = el paciente— y su estado). El saldo es
   `Σ sesiones que cobran − Σ cobros resueltos`, partido en `deudaPaciente + pendienteInstitucion`
   con la invariante `deuda + pendiente == saldo`. Nunca se calcula "a ojo" en una vista. Hoy no se
   cachea (a esta escala el recálculo sobra); si algún día se cachea, el cache es una proyección, no
   la verdad.

3. **La lógica de negocio vive en `app/Services/` y `app/Actions/`, no en controllers ni en
   componentes Livewire.** Creación e imputación de cobros, congelamiento de valor, cuenta
   corriente, circuito de obra social: todo eso es lógica pura de dominio, testeable sin HTTP y sin
   Livewire. Un componente Livewire orquesta y muestra; no decide cuánto debe alguien.

4. **`profesional_id` viaja en TODAS las tablas del dominio desde el día uno.** Aunque en el MVP
   haya un solo profesional. El aislamiento multi-tenant se prepara ahora (FK + global scope), no
   se improvisa con una migración dolorosa cuando aparezca el segundo usuario.

5. **Congelamiento de valor.** Una sesión, al pasar a `realizada`, snapshotea el valor vigente del
   paciente (`valor_snapshot`). Si después cambia el arancel, las sesiones ya realizadas **no** se
   recalculan. El pasado no se reescribe.

6. **Solo las sesiones `realizada` generan saldo.** `programada`, `cancelada` y `ausente` no. La
   cancelación con anticipación no se cobra; el no-show (`ausente`) es política configurable. Que
   una sesión reponga a otra (`repone_sesion_id`, eje logístico separado del estado) no cambia si
   cobra. Estas reglas viven centralizadas en el modelo `Sesion`, no dispersas en la UI.

7. **El dominio se nombra en castellano y respeta el glosario.** Paciente, financiador, cobertura,
   sesión, arancel, cobro, cuenta corriente, presentación, factura. Los nombres de modelos, tablas,
   variables y vistas siguen el glosario del `README.md` §7. Nada de mezclar `Patient` con
   `paciente`, ni de resucitar `Cargo`/`Pago`: la entidad es `Cobro`.

## Principios de código

- La sencillez que se busca es de implementación, no de dominio. YAGNI aplica a la capa técnica; no
  aplica a la profundidad de las reglas de cobranza. Si el valor está en modelar bien las cuatro
  modalidades de pago y sus plazos, eso se construye con la profundidad que haga falta.
- YAGNI explícito en lo técnico: sin Observers, Jobs, Events/Listeners, Repositories genéricos ni
  paquetes de más hasta que algo concreto los pida. Convenciones Laravel estándar en todo lo demás;
  nada donde Laravel no lo espera.
- **Excepción deliberada:** el núcleo financiero vive en `app/Services/` y `app/Actions/`. No es
  abstracción prematura: es lógica de negocio determinista y testeable que no tiene por qué saber
  que existe HTTP ni Livewire. Se testea sin levantar un navegador.
- Sin código defensivo para casos que no pueden pasar. Validación en los bordes (form requests,
  reglas de Livewire).
- Tres líneas repetidas son mejores que una abstracción prematura.
- Plata: **pesos enteros, sin centavos** (el dominio no genera fracciones — D-007); `unsignedInteger`,
  se formatea con separador de miles solo en la vista. Nunca `float`. Se reevalúa si aparece un caso
  real con fracciones (IVA, dólar).

## Testing

El default es **no testear**. La plata que importa lleva test; casi todo lo demás, no. La trampa a
evitar es la que ya pasó: testear un cambio de color, y de ahí el bloque, y de ahí la suite entera.
Escribir tests con IA salió barato, y "barato" tienta a testear de más — pero un test que nadie iba
a romper es esfuerzo tirado y ruido que tapa a los que sí importan. Este es un consultorio, no un
ERP: la plata son cinco cuentas de enteros, no un balance con cien proveedores.

**Lo que sí lleva test (y no se discute):** las reglas del núcleo de plata en `app/Services/` y
`app/Actions/`. Que una sesión realizada deba su valor, que un cobro baje el saldo, que si falta se
vea y si sobra también, que el congelamiento no se recalcule, que la invariante
`deudaPaciente + pendienteInstitucion == saldo` valga. No porque las cuentas sean difíciles, sino
porque son **el producto**: si el saldo miente, no hay sistema. Se prueba el caso feo además del
feliz cuando el feo es plausible (un cobro que excede la sesión, una sesión cancelada que no genera
deuda). Esta lógica se testea sin levantar Livewire: si para probar un saldo hay que montar un
componente, está en el lugar equivocado.

**Lo que no lleva test:** la periferia. Un color, un texto, el formato de un input, una validación
tonta, un componente de CRUD aislado. Se da por bueno con que la suite no se rompa. Test solo si la
rotura **puede propagar** a la plata o a otra pantalla — y ahí es *un* test, no tres.

**Cuándo se corre qué:**

- Durante el trabajo, **solo el/los test relevantes** a lo que se tocó (`--filter`). Nunca la suite
  entera por un cambio chico.
- La **suite completa** es un evento raro: cerrar un bloque grande de plata antes de commitear, o
  tocar algo transversal (un modelo base, un scope global, config). No después de mover un input.
- Se reporta el **resumen** (`180 passed`, o los que fallan con su detalle), no el volcado verde. El
  costo no es correr los tests: es cargar su output en la conversación.

**Framework:** Pest (sobre PHPUnit). **Testeo visual:** no lo hace Claude —nada de `curl`,
Playwright ni navegador, salvo pedido explícito—; lo mira el usuario y, si hace falta, manda un
screenshot.

## Documentación

- Comentarios inline solo cuando el *por qué* no es obvio.
- Toda función/método nuevo, o modificado sustancialmente, en el núcleo financiero lleva docblock
  (PHPDoc) que explica para qué sirve y cómo se conecta: quién lo llama, qué dispara, de qué
  depende.
- Ese docblock **nombra el test que lo cubre** (por nombre del test, no por archivo:línea), para
  poder tirar solo ese test sin barrer la suite buscando cuál era. Solo cuando el método tiene
  lógica real (un cálculo, una regla) — no en getters ni en un cambio de `true`/`false`. Si el test
  se renombra o se mueve, se actualiza el docblock: es una línea.
- `README.md` — el documento del producto: visión, dominio, modelo de datos, reglas de negocio,
  roadmap. Es la fuente de verdad del *qué*. Se actualiza cuando cambia el diseño o se agrega un
  paso de setup relevante.
- `docs/DECISIONES.md` — **referencia viva** de las decisiones de diseño y arquitectura y su
  porqué, organizada por tema (no por número). Cuando una charla cierra algo, se anota acá; si una
  decisión se rompe, se reescribe en su lugar con el motivo nuevo. No es una legislación: es una
  referencia. Donde el motivo de un cambio importa para no repetir el error, queda una línea; el
  resto del arqueo no se guarda.
- `docs/ROADMAP.md` — las fases del proyecto, se tachan a medida que avanzan.
- `docs/CHANGELOG.md` — qué cambió y cuándo, en formato *Keep a Changelog*. Se actualiza al cerrar
  cada etapa que deja algo funcionando.
- `docs/BITACORA.md` — la bitácora de trabajo: qué se hizo en cada sesión, en qué estado quedó y
  qué sigue. Es la memoria de continuidad entre sesiones.

## Stack

- Laravel 12. PHP 8.2+.
- Livewire 4 (+ Alpine.js, que viene con Livewire) para la interactividad. `fetch`/endpoints solo
  si algún caso puntual lo pide.
- Tailwind CSS 4 para estilos (ya integrado vía el plugin de Vite).
- SQLite en desarrollo, y por un buen tiempo. El motor más potente (MariaDB/MySQL u otro) es un
  horizonte lejano; el esquema se diseña agnóstico para que el cambio no duela.
- Filament, en evaluación y con dudas, **solo** para el back-office admin del SaaS. La UI del
  profesional se hace custom con Livewire. No se instala hasta que se decida.
- Importador de Excel/CSV (maatwebsite/excel) para el onboarding — feature de adopción clave,
  cuando toque.
- Entorno de desarrollo: Windows + XAMPP. Producción es futuro, no una restricción de hoy.

## Estado

El **núcleo financiero está construido y andando**: pacientes con cobertura, sesiones con
congelamiento de valor, cobros como bloques de imputación, cuenta corriente derivada (con el split
paciente/institución), presentaciones de obra social como etiquetas de seguimiento, facturas
satélite, tablero de cobros y manual de uso. La suite ronda los ~180 tests en verde. Se está
entrando a la **agenda** (Fase 2). El estado fino y ordenado por fase vive en `docs/ROADMAP.md`; el
*por qué* de cada decisión, en `docs/DECISIONES.md`. Los dos mandan sobre este párrafo si divergen.

Lo que sigue **abierto** —y se decide charlando— vive en `docs/DECISIONES.md` → *Decisiones
abiertas*: la política de no-show, el enum de frecuencia, el nombre comercial, y el cableado de
plata del circuito de presentaciones (hoy son etiquetas que no mueven saldo). Varias cosas que este
documento listaba como abiertas ya se **cerraron**: los tests son **Pest**, la plata va en **pesos
enteros** sin centavos, el saldo **no se cachea** a esta escala, y los lotes de OS se modelaron como
`Presentacion`.

**Regla de arranque (sigue vigente):** el núcleo financiero viene antes que la agenda y antes que
cualquier pantalla linda. Si el estado de cuenta no es confiable, nada de lo demás vale la pena.
