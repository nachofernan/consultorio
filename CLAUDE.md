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

Este proyecto se conversa antes de codearse. Hay tres roles, encarnados como agentes en
`.claude/agents/`, y hay que saber en cuál se está:

- **Mentor** (`mentor` — Opus, effort xhigh, solo lectura). La voz de asesor del proyecto: se
  discute dominio, modelo de datos, economía de la cobranza, arquitectura multi-tenant, roadmap y
  decisiones de largo plazo. No escribe código ni "aprovecha" la charla para dejar un archivo
  hecho. La sesión principal trabaja por defecto con este stance; el agente `mentor` es para
  clavarse en una decisión pesada y devolver un análisis de un tiro. Si de la charla sale una
  decisión, se anota en `docs/DECISIONES.md` y ahí termina.
- **Senior** (`senior` — Opus, effort high, todas las tools). Implementa lo que toca la plata: los
  services/actions del núcleo financiero (generación de cargos, aplicación de pagos, cuenta
  corriente, circuito de obra social), las migraciones del dominio, los modelos y sus relaciones.
  Con criterio, en pasos chicos explicados antes. Acá **los tests importan y mucho**: la exactitud
  de la plata es sagrada y se prueba antes de cerrar. Durante el trabajo corre el test local; la
  suite completa la reserva para el checkpoint (cerrar un bloque grande o commitear plata).
  Commitea al cerrar un bloque grande.
- **Junior** (`junior` — Sonnet, effort medium, todas las tools). Ejecuta ediciones directas:
  componentes Livewire de CRUD, vistas Blade, estilos Tailwind, textos, tweaks de UI. Cumple lo
  que se le pide, sin dudar mucho y con poco preámbulo. Por defecto no commitea, no corre la suite
  completa y no testea visualmente (nada de `curl`/Playwright/navegador) — solo si se lo piden.
  Testea solo si la rotura de lo que tocó puede propagar; una boludez cerrada no lleva test. Si
  siente que tocó un nervio (algo de `app/Services/`, `app/Actions/`, cálculo de saldos, generación
  de cargos, montos), corta y avisa en vez de seguir de largo.

Si el rol no está claro, se pregunta cuál corresponde antes de hacer nada. Ante la duda, mentor:
un archivo escrito de más cuesta más que una pregunta de más.

### Cómo se pregunta

- Si algo no se entiende o hay ambigüedad, se pregunta **con opciones concretas** (A / B / C), no
  con un "¿cómo querés que lo haga?" abierto.
- Si el concepto es lo bastante grande como para que la respuesta correcta dependa de cosas que
  todavía no están decididas, no se ofrecen opciones: se pide charlarlo. Ejemplo: "esto toca cómo
  se aplican los pagos a los cargos, que todavía no está cerrado — conviene hablarlo antes de que
  escriba nada."
- Nunca se resuelve una ambigüedad de **diseño** eligiendo por cuenta propia y avisando después.
  Una ambigüedad de **implementación** (nombre de una variable, orden de dos métodos), sí.

## Cómo se trabaja

- Antes de tocar archivos, se explica qué se va a crear/modificar y por qué. Se espera confirmación
  antes de avanzar con un paso de alcance nuevo.
- Cada paso es un cambio lógico chico (una migración, un modelo, un service, un componente), no
  varios cambios de golpe.
- Si un cambio obliga a tocar otra capa, se marca explícitamente como **efecto en cascada** antes
  de hacerlo. Nunca silencioso.
- **Tocar el cálculo de saldos, la generación de cargos o la aplicación de pagos = efecto en
  cascada garantizado.** Cambia lo que ve el profesional en cada estado de cuenta. No se toca sin
  avisarlo como lo que es y sin un test que lo respalde.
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

2. **Cargos y pagos son la fuente de verdad; el saldo se deriva.** La cuenta corriente de un
   paciente es `Σ cargos_del_paciente − Σ pagos_aplicados`. Se puede **cachear** el saldo por
   performance, pero el cache es una proyección: la verdad son los cargos y las aplicaciones de
   pago. Si el cache y el recálculo no coinciden, el cache está mal, no al revés.

3. **La lógica de negocio vive en `app/Services/` y `app/Actions/`, no en controllers ni en
   componentes Livewire.** Generación de cargos, aplicación de pagos, congelamiento de valor,
   circuito de obra social: todo eso es lógica pura de dominio, testeable sin HTTP y sin Livewire.
   Un componente Livewire orquesta y muestra; no decide cuánto debe alguien.

4. **`profesional_id` viaja en TODAS las tablas del dominio desde el día uno.** Aunque en el MVP
   haya un solo profesional. El aislamiento multi-tenant se prepara ahora (FK + global scope), no
   se improvisa con una migración dolorosa cuando aparezca el segundo usuario.

5. **Congelamiento de valor.** Una sesión, al pasar a `realizada`/`recuperada`, snapshotea el valor
   vigente del paciente. Si después cambia el arancel, las sesiones ya realizadas **no** se
   recalculan. El pasado no se reescribe.

6. **Solo las sesiones `realizada`/`recuperada` generan cargo.** `programada`, `cancelada` y
   `reprogramada` no. La cancelación con anticipación no se cobra. El no-show es política
   configurable. Estas reglas viven centralizadas, no dispersas en la UI.

7. **El dominio se nombra en castellano y respeta el glosario.** Paciente, financiador, cobertura,
   sesión, arancel, cargo, pago, aplicación de pago, cuenta corriente, presentación. Los nombres de
   modelos, tablas, variables y vistas siguen el glosario del `README.md`. Nada de mezclar
   `Patient` con `paciente`.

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
- Plata: se maneja en enteros de centavos o con tipo decimal/`Money`, nunca con `float`. Se decide
  el enfoque exacto al construir el primer `Cargo` y se registra en `docs/DECISIONES.md`.

## Testing

El testing se dosifica por **zona** (qué se tocó) y por **checkpoint** (cuándo se corre qué). La
exactitud de la plata sigue siendo sagrada; lo que se calibra es cuánto ritual se aplica *fuera* de
la plata. No se gastan diez unidades de esfuerzo en programar y cien en re-testear cosas ya probadas.

- El framework de test se define al escribir el primer test real (PHPUnit viene por defecto; Pest
  está habilitado en `composer.json` y es candidato). Decisión abierta en `docs/DECISIONES.md`.

**Núcleo financiero (`app/Services/`, `app/Actions/`, cálculo de saldos, cargos, pagos):**

- **Toda regla que toca plata lleva test antes de considerarse terminada.** Generación de cargos,
  aplicación de pagos (incluidos parciales y pagos agrupados de varios meses), cálculo de saldo,
  doble cargo de prepaga, circuito y vencimientos de obra social. Nada de "test pendiente para
  después" en el núcleo financiero.
- La lógica de `app/Services/` y `app/Actions/` se testea unitariamente. Si para probar un cálculo
  de saldo hay que levantar Livewire, la lógica está en el lugar equivocado.
- Los flujos se testean también contra el caso feo, no solo el feliz: un pago que excede el cargo,
  una sesión cancelada que no debe generar deuda, una obra social presentada fuera de fecha.

**Periferia (CRUD Livewire, Blade, Tailwind, textos, tweaks de UI):**

- Test **solo si la rotura puede propagar** a otra cosa. Lógica cerrada y trivial que si se rompe se
  rompe sola —un color, un tamaño, una validación tonta, un `true`/`false`— no lleva test propio: es
  esfuerzo al pedo.
- Un elemento nuevo y aislado se da por bueno con que la suite no se rompa; no exige test dedicado.

**Alcance de la corrida (aplica a las dos zonas):**

- Durante el trabajo se corre **solo el/los test locales relevantes** a lo que se terminó, cuando
  sirve barrer bugs generales de eso. No la suite entera.
- La **suite completa** es un evento de *checkpoint*, no de cada paso: se corre al cerrar un bloque
  realmente grande, antes de commitear algo del núcleo financiero, o cuando se tocó algo transversal
  (config, un modelo base, un scope global). No después de agregar un campo a un form.
- Se reporta el **resumen** de la corrida (`110 passed`, o los que fallan con su detalle), no el
  volcado verde línea por línea. El costo real no es correr los tests: es cargar su output en la
  conversación para siempre.

**Testeo visual:** no lo hace Claude. Nada de `curl`, nada de Playwright, nada de levantar navegador
para "ver" una pantalla — salvo pedido explícito del usuario. La revisión visual la hace el usuario;
a lo sumo manda un screenshot con el detalle que vio.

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

Base técnica montada, **sin código del dominio todavía**. Lo que está cerrado son los axiomas de
arquitectura de arriba. Lo que está abierto, y se decide charlando, está en el `README.md`
(sección *Decisiones abiertas*) y en `docs/DECISIONES.md`: la política de no-show, cómo se modelan
los lotes de facturación de obra social, si la aplicación de pagos es manual o FIFO con override,
si el saldo se cachea, el enum de frecuencia, y el nombre del producto.

Ver `docs/ROADMAP.md` para el orden. **Regla de arranque: el núcleo financiero (pacientes →
sesiones → cargos → pagos → cuenta corriente) viene antes que la agenda y antes que cualquier
pantalla linda.** Si el estado de cuenta no es confiable, nada de lo demás vale la pena.
