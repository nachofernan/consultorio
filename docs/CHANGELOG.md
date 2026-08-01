# Changelog

Todos los cambios notables del proyecto se registran acá. Formato basado en
[Keep a Changelog](https://keepachangelog.com/es-ES/1.1.0/). El proyecto todavía no versiona
releases; hasta el primer corte usable, todo va bajo *No liberado*.

---

## [No liberado]

### Cambiado

- **Facturas con monto libre + ver/editar + link a la presentación (D-028 revisado).** El `monto` de
  la factura dejó de derivarse: ahora es un **campo guardado, precargado y pisable**. La UI lo
  precarga con la Σ de lo que agrupa, pero el usuario escribe el número fiscal (habitual que la OS
  reconozca un tope y la factura diga menos que la sesión); si se despega, hay **aviso blando**, no
  bloqueo. Se agregó la emisión de la factura de **obra social** (`FacturarPresentacion`): el botón
  *Facturar* de cada presentación factura el lote al financiador y la factura cuelga por
  `presentacion_id` (**link directo, opción A** — antes desacoplada). Y el **ver/editar** de las
  facturas del paciente (`EditarFactura`): tocando su fila se corrigen los campos, se re-elige qué
  sesiones cubre o se elimina. Todo sigue siendo satélite: no mueve el saldo ni la invariante (suite
  147 passed). Se retiró `Factura::monto()` derivado y el test que lo cubría.
- **Ficha del paciente ordenada + retiro del split automático por pagador (D-023 → D-034).** Los
  datos personales quedaron separados de los de facturación/sesiones. Se **eliminó el eje `pagador`**
  del paciente: la cobertura es hoy el único financiador de la ficha, y quién pone la plata de cada
  sesión lo decide cada cobro (D-034), no un pagador fijo. Con eso se retiró toda la maquinaria del
  split por sesión —`Paciente::montoACargoDelPaciente()`, `sesiones.copago_snapshot`,
  `Sesion::partePaciente()`/`parteInstitucion()` y la relación `Financiador::pacientesPagador()`—,
  que ya no alimentaba el saldo. `copago` queda como dato de referencia en la ficha. `corregirValor()`
  dejó de reacomodar el copago congelado. **No mueve el saldo** (sale entero de los cobros): la suite
  de plata pasa igual (136 passed).
- **Circuito de obra social reconstruido como "presentaciones" simples.** Se reemplazó la máquina
  de estados con facturación/cobro (`pendiente_facturacion → facturado → presentado → cobrado`) por
  una etiqueta liviana con estados `creada → presentada → cobrada / rechazada`. **Hoy son etiquetas:**
  cambiar el estado no mueve plata (el efecto en cascada de *cobrada* y las fechas del circuito se
  difieren). `Presentacion` adelgazado (queda `monto()` derivado + relaciones); `GestionarPresentacion`
  reducido a un `cambiarEstado()`; `ArmarPresentacion` acepta período opcional y filtra por el
  financiador elegido.
- **La presentación se opera enteramente desde la ficha del paciente:** armar, **editar** (cambiar
  sesiones, período y estado, vía el nuevo `EditarPresentacion`) y avanzar la etiqueta. El período es
  opcional (un mes o "sin período") y puede cruzar meses. El financiador se elige entre los que tiene
  el paciente. Bajo cada presentación se listan sus sesiones con monto, estado del cobro y forma.
- **La factura quedó desacoplada de la presentación:** se fueron `presentaciones.factura_id` y las
  columnas de facturación. (La asociación `Presentacion ↔ Factura` se recableó después por el otro
  lado — `facturas.presentacion_id`, link directo; ver la entrada de facturas arriba.)

### Eliminado

- **Sección transversal "Obra social"**: se borraron el reporte `ReporteObraSocial`, su Livewire
  `ObraSocial\Reporte`, la vista, la ruta `/obra-social` y el link del nav. En su lugar quedó el
  nuevo visualizador de presentaciones (ver *Agregado*).

### Agregado

- **Campos nuevos del paciente:** datos personales `fecha_nacimiento` y `dni`, y
  `frecuencia_atencion` (`semanal` | `dos_semanales` | `quincenal` | `mensual`, nullable) como
  referencia de cadencia. La frecuencia es decisión de seguimiento: se **audita** al cambiar.
- **Visualizador de presentaciones** (`/presentaciones`): el listado cross-paciente de todos los
  lotes presentados, con buscador (por paciente o financiador) y filtro por estado. Columnas:
  creación, período, paciente, financiador, estado y monto. Un "Ver más" despliega el modal con
  las sesiones que agrupa el lote y su total. Solo lectura: armar/editar sigue en la ficha.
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

- **Ficha del paciente** (`Pacientes\Show`, UI): pantalla de detalle a la que se llega desde el
  listado ("Ver ficha"). Muestra cards de resumen —saldo (`CuentaCorriente::saldo()`, en rojo si
  debe/verde si a favor/gris al día), última sesión, frecuencia observada (promedio de días entre
  sesiones consecutivas) y variación de valor en los últimos 6 meses— y dos altas rápidas:
  - **Cargar sesión**: precarga el valor con el de la última sesión (y con el recién cargado, para
    no reescribir el número al cargar varias seguidas).
  - **Registrar pago**: preselecciona automáticamente la sesión pendiente más antigua (si el
    paciente debe alguna) con su monto pendiente ya prefillado; si está al día, queda en "sin
    asociar" (anticipo) con el último monto pagado como placeholder. El medio de pago prioriza el
    último usado → la `forma_pago` de la ficha → transferencia.
  - Los anticipos (pagos sin sesión) se pueden asociar después a una sesión existente desde la
    tabla de pagos, sin recalcular nada: la fórmula de saldo suma todos los pagos tengan o no
    sesión (D-014).
  - **Listado de pacientes:** nueva columna "Saldo" con el mismo criterio de color.
- **Tablero de cobros** (D-015): service `App\Services\Tablero` + componente `App\Livewire\Tablero`
  (reemplaza el dashboard placeholder, sigue siendo el landing post-login). Mira todos los
  pacientes a la vez con cuatro cards —cobrado del mes (Σ pagos del mes), facturado del mes
  (Σ `valor_snapshot` de sesiones que generan saldo del mes), me deben (Σ saldos positivos) y a
  favor (Σ saldos negativos)— más la lista de deudores ordenada de mayor a menor con link a la
  ficha. Los acumulados se derivan de `CuentaCorriente::saldo()`, no de un cálculo paralelo, así el
  total no diverge de la ficha (axioma 2). El pendiente de obras sociales queda afuera hasta que
  haya financiadores. Cubierto con tests de flujos del mes, deudores, saldo a favor que no descuenta
  deuda ajena y aislamiento por tenant.

- **Financiadores — Capa 0** (D-016): modelo `Financiador` y tabla `financiadores` (multi-tenant vía
  trait; `nombre`, `tipo` = obra_social/prepaga/ipross/otro, `observaciones`, baja lógica `activo`),
  con CRUD Livewire espejo del de `Pacientes` (`Financiadores\Index` + `Form`, rutas
  `financiadores.*`, link en la navegación) y factory. **Clasificación del paciente en dos ejes
  independientes:** `cobertura_financiador_id` (qué tiene) y `pagador_financiador_id` (quién le paga;
  null = particular), que pueden no coincidir (obra social que paga particular, IPROSS que paga una
  prepaga). Se **elimina** la columna `tipo_cobertura`: ahora se deriva de la cobertura (accessor
  `tipoCobertura`). La ficha (`Pacientes\Form`) suma los dos selects; el listado y la ficha muestran
  la cobertura. Cambiar cobertura o pagador se **audita** (D-013). No toca `CuentaCorriente` ni el
  tablero: ningún paciente genera plata institucional todavía (Cargo/circuito son Capa 1/2). Tests:
  aislamiento del financiador, su CRUD, tipo derivado, ejes independientes y auditoría de
  cobertura/pagador. Seeder con tres financiadores de ejemplo y los dos casos divergentes.
- Decisión D-016 (Financiador Capa 0: dos ejes, tipo_cobertura derivado).

- **Agenda liviana** (D-017): vista semanal de turnos (`Agenda\Index`, ruta `agenda.index`, link en
  la navegación) que muestra los turnos de la semana por día, coloreados por estado, con navegación
  semana anterior/hoy/siguiente. Alta de turno single o **en serie** desde un panel: elegís paciente,
  fecha/hora y duración, y opcionalmente "repetir" semanal/quincenal/mensual por N ocurrencias.
  - `sesiones.duracion_minutos` (default 50); el fin del turno se **deriva** (`Sesion::finEstimado()`),
    no se guarda. `pacientes.duracion_sesion_min`: el paciente **recuerda** su duración habitual —el
    alta la precarga y, si se cambia, se reescribe para la próxima (no se audita: es logística, D-013).
  - `App\Actions\Sesiones\AgendarSesionesEnSerie` materializa N sesiones `programada` (una sola si no
    se repite: el alta simple es el lote de largo 1). **No toca la plata:** nacen sin `valor_snapshot`
    y `programada` no genera saldo (axioma 6); el valor sigue heredándose del paciente y congelándose
    al realizarse (axioma 5). Expone `ocurrencias()` para previsualizar la serie sin persistir.
  - **Validación de solapamiento** en el borde del componente: ninguna ocurrencia puede pisar un turno
    ya agendado del profesional (los `cancelada`/`reprogramada` no ocupan horario). El `bisemanal`
    (2x semana) se resuelve con dos series semanales, no como frecuencia.
  - Tests del Action (`AgendarSesionesEnSerieTest`): cantidad, espaciado de las tres frecuencias,
    duración, que todo nazca `programada` sin generar saldo, y aislamiento por tenant.
- Decisión D-017 (agenda liviana: duración + alta por lote, sin plantilla viva).

- **Arancel del paciente — Bloque A de D-018:** `pacientes.arancel` (`unsignedInteger` nullable,
  pesos enteros D-007), la **fuente única del "valor vigente"** del axioma 5 (hasta ahora implícito
  en la última sesión). Nullable a propósito: sin arancel, el alta de sesión sigue cayendo al
  ingreso manual. La migración hace **backfill** de los pacientes existentes desde el `valor_snapshot`
  de su última sesión valorada (los sin sesión valorada quedan en null). El modelo suma `arancel`
  (fillable + cast entero) y expone `Paciente::valorVigente()`, el punto único que el Bloque B
  consumirá para congelar. Cambiar el arancel es una **decisión de seguimiento** →
  `ActualizarPacienteAction` lo suma a sus campos auditados (D-013). La ficha (`Pacientes\Form`) suma
  el campo con validación `nullable|integer|min:0`; la factory genera un arancel redondo. Tests de
  auditoría del arancel (cambio auditado + no-cambio que no audita). **No toca** la fórmula de saldo,
  las transiciones de estado ni el prefill de la ficha: eso es Bloque B/C/D.

- **Camino único de creación de sesión + congelamiento desde el arancel — Bloque B de D-018:** el
  Action `AgendarSesionesEnSerie` deja de crear siempre `programada` sin valor y pasa a ser el
  **único camino de alta** para las dos entradas (agenda y ficha). `ejecutar()` acepta ahora
  `estado`, un `valor` opcional y `observaciones`: si el estado genera saldo (`realizada`/
  `recuperada`, axioma 6) **congela** el valor —el `valor` explícito si viene (override del arancel
  tipeado a mano), o el `Paciente::valorVigente()` (arancel, Bloque A) si no—; `programada` sigue con
  `valor_snapshot` null. El congelamiento vive en un **punto único reutilizable**,
  `Sesion::congelarValor(?int $explicito = null)` (fija `valor_snapshot = $explicito ??
  $paciente->valorVigente()`, sin persistir), que el Bloque C reusará al transicionar una sesión ya
  existente a realizada. La ficha (`Pacientes\Show::guardarSesion()`) ahora crea **a través del
  Action** (serie de largo 1, con la `duracion_sesion_min` del paciente como duración) en vez de
  `create()` directo; converge con la agenda sin forzar un form idéntico. La agenda no cambia: su
  llamada queda cubierta por el default `estado = 'programada'`. **Toca la plata:** cambia qué número
  aterriza en `valor_snapshot` en el alta con estado que genera saldo. Tests: `realizada` sin valor
  congela el arancel, `realizada` con valor overridea, `programada` queda null aunque haya arancel,
  la serie de D-017 intacta, y test directo de `congelarValor()` (explícito, fallback al arancel, y
  null sin arancel).
- **Transición / corrección / borrado de una sesión existente — Bloque C de D-018:** Action
  `Actions\Sesiones\ActualizarSesionAction` (vía única para mutar una sesión ya cargada, espejo de
  `ActualizarPacienteAction`) con tres operaciones que **tocan la plata**: `cambiarEstado()` congela
  el valor al entrar a un estado con saldo **solo si `valor_snapshot` está en null** (un cancel→
  realizar respeta el número ya congelado; un estado sin saldo deja el snapshot inerte y los pagos
  quedan como anticipo/a favor, D-014); `corregirValor()` corrige a mano el `valor_snapshot` (una
  corrección auditada, **no** un recálculo — la distinción del axioma 5); `borrar()` con **guarda**:
  bloquea el borrado si la sesión tiene pagos asociados (`RuntimeException`, no orfana plata) y
  elimina si no. **Auditoría de `Sesion` (extiende D-013):** `cambiarEstado` audita `estado` y
  `corregirValor` audita `valor_snapshot` vía `RegistroAuditoria::registrar` (polimórfico, sin
  migración). Mover fecha/hora/duración no se audita (logística de agenda). **Solapamiento
  reutilizable:** el chequeo de superposición de turnos se movió de `Agenda\Index` (método
  protegido) a `Sesion::ocurrenciasSuperpuestas(Collection, int, ?int $exceptoSesionId = null)`,
  estático y con exclusión de una sesión (para el mover-turno del Bloque D); la agenda lo consume
  sin cambiar su comportamiento. Tests de plata por transición (congela y sube saldo, libera al
  cancelar, a favor con pago, respeta el snapshot, corrige + audita, audita estado, borra con/sin
  pagos) y de solapamiento (incluido excluyéndose a sí misma). Suite completa verde.
- **Corrección y borrado de pagos — D-022:** un pago mal cargado (el clásico cero de más) ya se
  corrige, y uno cargado dos veces se borra. Action `Actions\Pagos\ActualizarPagoAction` con
  `corregir()` —**audita solo `monto`** (decisión de cobranza que mueve el saldo); fecha/medio/
  observaciones son datos del recibo y no dejan rastro (misma lógica que los campos de contacto,
  D-013)— y `borrar()` —baja física sin auditoría, la fila se va entera—. En la ficha, un **chevron**
  en "Pagado" despliega un **sub-row** con los pagos de esa sesión, editables inline y borrables
  (con `wire:confirm`): se corrige la línea que produce el total, no el total derivado (axioma 2).
  Nuevo helper `excedenteDeSesion()` (reverso de `pendienteDeSesion`, que cortaba en 0 y escondía el
  excedente): cuando `Σ pagos > valor`, un detalle **rojo** avisa sin bloquear (pagar de más puede
  ser deliberado, queda a favor). La tabla de pagos de abajo pasa a mostrar **solo los anticipos**
  ("Pagos sin asociar"): los pagos de una sesión ya viven en su sub-row. Tests de dominio
  (`ActualizarPagoActionTest`, contra el saldo y el rastro) y de cableado (`FichaSesionesTest`).
  Suite **97 passed**.

- **Split paciente/institución — D-023:** "quién me debe / quién me paga" partido, **sin entidad
  `Cargo`** (D-014 queda intacta): el financiador es un atributo, y como una sesión ya recibe varios
  pagos, el caso "una parte la paga el paciente y otra la institución" ya vive en esa estructura.
  - Migración aditiva (sin backfill, todo con default/null seguro): `pacientes.copago` (la parte
    fija que paga el paciente en prepaga, espejo del arancel), `sesiones.copago_snapshot` (esa parte
    **congelada al realizar**, axioma 5) y `pagos.origen` (`paciente`/`financiador`). Las filas
    previas caen a un fallback "el paciente paga todo" que preserva exacto el saldo anterior.
  - `Paciente::montoACargoDelPaciente()` parte el valor según el **pagador** (no la cobertura):
    particular/IPROSS paga todo, obra social nada, prepaga el copago (acotado al valor).
    `Sesion::congelarValor()` congela `copago_snapshot` junto al valor; `partePaciente()` /
    `parteInstitucion()` derivan el corte. `corregirValor` reacomoda el copago; `copago` se **audita**
    como el arancel (D-013).
  - `CuentaCorriente` suma `deudaPaciente()` y `pendienteInstitucion()`, con la invariante testeada
    `deudaPaciente + pendienteInstitucion == saldo`. El tablero abre "me deben" en **pacientes** vs
    **instituciones** (resuelve el placeholder que esperaba financiadores). La ficha muestra el split
    en la tarjeta de saldo y el modal de cobro suma "quién paga". El form del paciente suma el copago.
  - Tests de plata: partición por pagador, congelamiento del copago por modalidad, las dos lecturas
    de `CuentaCorriente` y su invariante, y el pendiente institucional del tablero. Seeder rearmado
    con escenarios de las cuatro modalidades. Suite **114 passed**.
- Decisión D-023 (split con atributos, sin `Cargo`; refina D-014/D-016).
- **Circuito de facturación de obra social — Capa 2, pasos 2a + 2b** (D-025): el andamiaje del
  seguimiento de presentaciones, todavía sin tocar la plata.
  - *Plazos en el financiador (2a):* `esquema_pago` (`dias_fijos` | `mes_vencido`), `plazo_dias` y
    `dia_limite_presentacion` (los tres nullable; los que D-016 había aplazado a propósito). Service
    puro `CalculadorVencimiento` que proyecta la fecha estimada de cobro —`dias_fijos` ancla en la
    presentación (`+ plazo_dias`), `mes_vencido` en el período (fin del mes siguiente)—. Es
    proyección blanda: no se snapshotea, re-proyecta si cambia el plazo. Base compartida OS + IPROSS.
    Tests del calculador en ambos esquemas y bordes de fecha.
  - *Entidad `Presentacion` + link (2b):* tabla `presentaciones` (grano `financiador × paciente ×
    período`, tabla completa, `nro_factura` **sin `unique`**) y `sesiones.presentacion_id` nullable
    con `nullOnDelete` (borrar un lote desagrupa la sesión, no la destruye: la sesión es la fuente de
    verdad de la plata). Modelo con `monto()` **derivado** de `Σ parteInstitucion` de las sesiones que
    generan saldo (mismo criterio que `pendienteInstitucion`, para que no diverjan). Action
    `Presentaciones\ArmarPresentacion`: crea el lote en `pendiente_facturacion`, linkea las sesiones
    y corta si una es de otro paciente. **No mueve `saldo()` ni la invariante
    `deuda + pendiente == saldo`.** 11 tests; suite **141 passed**.
- Decisión D-025 (circuito de OS con entidad `Presentacion` que agrupa sesiones; IPROSS aparte;
  cierra la abierta "lotes de facturación de obra social"; refina D-016/D-023).
- **Circuito de facturación de obra social — Capa 2, paso 2c** (D-025): el circuito de fechas y el
  **cobro** del lote —el primer y único toque de plata de la Capa 2—.
  - *Link de plata:* `pagos.presentacion_id` nullable con `nullOnDelete` (el único toque aditivo al
    modelo de plata que D-025 previó): un pago `origen=financiador` puede colgar del lote que saldó,
    sin entrar en la fórmula del saldo —`pendienteInstitucion` lo cuenta con o sin el link; la columna
    es trazabilidad—. Borrar un lote desasocia el pago, nunca lo evapora.
  - *Fecha estimada de cobro derivada:* `Presentacion::fechaCobroEstimada()` proyecta vía el
    `CalculadorVencimiento` de 2a (`dias_fijos` ancla en la presentación, `mes_vencido` en el período).
    Proyección blanda, no se guarda; la fecha **real** vive en `fecha_cobro_real`.
  - *Action `Presentaciones\GestionarPresentacion`* (vía única del circuito, espejo de
    `ActualizarSesionAction`): `facturar` (nº + fecha → `facturado`), `presentar` (fecha →
    `presentado`), `registrarCobro` (**toca la plata**: crea el `Pago` `origen=financiador` a nivel
    lote —`sesion_id` null, la OS transfiere por la presentación— que baja `pendienteInstitucion`,
    marca `fecha_cobro_real` y `cobrado`) y `rechazar` (solo marca estado, **no** reasigna ni da de
    baja la plata: eso es una decisión aparte). Monto del cobro **editable** (prefill a `monto()`): un
    cobro parcial deja el resto pendiente, como el circuito chico modela un pago parcial. Guardas
    mínimas de orden (no se presenta/cobra sin facturar, no se cobra ni rechaza un lote incoherente).
    Las transiciones **no se auditan** (D-013): la `Presentacion` con sus fechas es el registro del
    circuito; el único evento de plata —el cobro— deja su rastro como `Pago`.
  - **No mueve la invariante** `saldo == deudaPaciente + pendienteInstitucion`: el cobro es
    `origen=financiador`, así que resta del pendiente sin desbalancear el saldo. 14 tests nuevos
    (transiciones, guardas, cobro total/parcial, invariante intacta, `fechaCobroEstimada` en ambos
    esquemas). Suite **155 passed**.
- **Circuito de facturación de obra social — Capa 2, paso 2d** (D-026): las **alertas y el reporte**
  "Pendiente por obra social" (README §11), de solo lectura y derivado —no toca la plata—.
  - *Service `ReporteObraSocial`* (axioma 3): `panorama($hoy)` agrupa lo pendiente **por institución**
    con subtotal y arma las **tres alertas** —por presentar fuera de fecha, por cobrar (en plazo) y
    vencidas (pasó la fecha estimada sin ingresar)—. Filtra por `pendiente > 0`: un lote saldado se
    cae, uno cobrado a medias sigue con su resto. Clasifica por `fecha_presentacion` (no por estado);
    los rechazados se listan pero quedan fuera de las alertas. Espejo de `Tablero`: no cachea, tenant
    del global scope.
  - *Derivaciones nuevas:* `Presentacion::montoCobrado()` (Σ pagos del lote) y `pendiente()` (`monto()
    − montoCobrado()`); `CalculadorVencimiento::fechaLimitePresentacion()` estrena el
    `dia_limite_presentacion` que 2a había cargado sin consumidor, anclado en el **mes siguiente al
    período** (hipótesis revisable, misma honestidad que IPROSS en D-025).
  - *UI de reporte:* `App\Livewire\ObraSocial\Reporte` (ruta `obra-social`, nav "Obra social"), solo
    renderiza el panorama. 26 tests nuevos (calculador, `Presentacion`, service y smoke del
    componente). No mueve la invariante `saldo == deudaPaciente + pendienteInstitucion`. Suite
    **179 passed**.
- **UI operativa del circuito de obra social** (D-027): las pantallas que disparan el motor de
  2b/2c, partidas en dos hogares según el acto.
  - *Armar el lote — en la ficha* (`Pacientes\Show`, sección nueva): modal con las sesiones
    elegibles del paciente (`generaSaldo` + parte institucional > 0 + sin lote todavía) → llama a
    `ArmarPresentacion`. Financiador = el institucional del paciente (pagador, o cobertura si no
    hay); período = el mes de la sesión más antigua tildada. Una lista **read-only** de los lotes ya
    armados del paciente, con link al reporte. Relación `Paciente::presentaciones()` agregada.
  - *Operar el circuito — en el reporte* (`ObraSocial\Reporte`): botones por fila según el estado
    (facturar → presentar → cobrar → rechazar) con un modal → `GestionarPresentacion`. El cobro
    prefillea el monto con lo facturado, editable (cobro parcial). Las guardas de orden del Action
    (`RuntimeException`) se muestran como flash de error. Desde la ficha **no** se opera: se rebota
    al reporte, que es cross-paciente y evita ir ficha por ficha.
  - *Test de cableado del cobro* (el único punto de plata de la UI): el botón "Cobrar" crea el `Pago`
    `origen=financiador` con el monto tipeado y baja `pendienteInstitucion`. Suite **180 passed**. No
    se tocó el modelo de plata: la invariante queda intacta.
- Decisión D-027 (UI operativa del circuito de OS: armar en la ficha, operar en el reporte; el
  alcance prepaga vs solo obra social queda abierto).
- **Facturación como satélite** (D-028): entidad `Factura` **única para todos** los receptores —el
  paciente (particular / copago) o el financiador (parte institucional)—, para que el profesional
  tenga un registro de las facturas emitidas como lo tiene de los cobros. **No toca la plata, ni el
  saldo, ni AFIP** (el número se carga a mano).
  - *Modelo y migraciones:* tabla `facturas` (receptor `paciente_id`/`financiador_id`, `numero` sin
    `unique`, `fecha_emision`, `tipo` nullable, `observaciones`), `sesiones.factura_id`
    (`nullOnDelete`). `Factura::monto()` **derivado** de la parte del receptor de sus sesiones
    (`partePaciente`/`parteInstitucion`), como la presentación.
  - *Integración con obra social:* `nro_factura`/`fecha_facturacion` se **mudaron** de
    `presentaciones` a la factura; la presentación ganó `factura_id`; `GestionarPresentacion::facturar()`
    ahora crea la factura y le linkea las sesiones del lote (re-facturar corrige sin duplicar). Los
    guards de `presentar`/`cobrar` miran `factura_id`.
  - *Alta:* Action `EmitirFactura` (particular, desde la ficha, gemelo de `ArmarPresentacion`).
  - *UI:* página `/facturas` (nav "Facturas") con listado cross-paciente + bandeja **"por facturar"**
    (pacientes con `solicita_factura` y sesiones sin comprobante); sección "Facturas" + modal en la
    ficha.
  - *Tests* de la parte sagrada en verde: `FacturaTest` (monto por receptor), `EmitirFacturaTest`
    (linkeo + **invariante intacta**), `GestionarPresentacionTest` (factura creada / no duplicada).
- Decisión D-028 (facturación como satélite; entidad `Factura` única; abierto: doble factura de
  prepaga).
- **Cobro como bloque de imputación libre — Etapa 1 de D-029:** primer ladrillo del corazón nuevo
  del sistema. La deuda de una sesión realizada se parte en **1 o N cobros**, cada uno imputado a
  quien sea (paciente o una institución), con su propio monto y estado
  (`pendiente | cobrado | condonado`). El bloque es **libre**: nada obliga a un reparto fijo, todo
  es editable/partible después (esa flexibilidad es de etapas siguientes). La factura y el lote de
  OS pasan a ser **etiquetas** que se le pegan al cobro (`factura_id`/`presentacion_id`), no
  contenedores.
  - *Modelo y migración:* tabla `cobros` (multi-tenant vía `BelongsToProfesional`) con `sesion_id`
    nullable (deja lugar al "adelanto / plata sin adjudicar", sin modelarlo aún), `financiador_id`
    nullable (`null` = lo paga el paciente), `monto` en pesos enteros (D-007), `estado`, las dos
    etiquetas y `medio_pago`/`fecha_cobro` (que se llenan solo al cobrar). Modelo `Cobro` con sus
    relaciones y `Sesion::cobros()`.
  - *El Action siembra un default, no una estructura fija:* `GenerarCobrosDeSesion` planta el "hueco
    seguro" que sugiere la ficha —el reparto por defecto según la cobertura del paciente (partición
    ya congelada en `partePaciente`/`parteInstitucion`, D-023)— cuando una sesión pasa a `realizada`.
    Un bloque por cada parte con monto > 0, todos `pendiente`, y la suma iguala exacto la deuda de la
    sesión. Es un punto de partida sugerido; el usuario reparte distinto después.
  - *Enganche:* cuelga de los dos puntos donde una sesión cruza a `realizada` y congela su valor
    (`AgendarSesionesEnSerie` y `ActualizarSesionAction::cambiarEstado`), atado al mismo umbral que
    el congelamiento para no duplicar en un `cancel → realizar`.
  - *Todavía no toca la plata:* `CuentaCorriente`, `Pago`, `Factura` y `Presentacion` siguen igual;
    nada lee `cobros` para el saldo (eso es Etapa 2). Los cobros se crean y se testean, nada más.
  - *Tests* del núcleo en verde (`GenerarCobrosDeSesionTest`, 11 casos): particular (un bloque),
    prepaga con copago (dos bloques con los montos del split), obra social (un bloque a la
    institución), la suma iguala la deuda, sesión sin valor no siembra nada, y los dos enganches
    (realizada siembra / programada no; `cancel → realizar` no duplica).
- **La presentación es una etiqueta de los cobros — Etapa 5 de D-029 (D-033):** misma inversión que
  la factura, aplicada al lote de obra social. El link pasó de `sesiones.presentacion_id` a
  `cobros.presentacion_id`; `Presentacion::sesiones()` → `Presentacion::cobros()` y
  `Presentacion::monto()` = **Σ del monto de sus cobros** (se acabó el `Σ parteInstitucion`).
  `ArmarPresentacion` quedó como gemelo exacto de `EmitirFactura` (etiqueta los bloques
  institucionales no condonados de las sesiones elegidas); `GestionarPresentacion` factura/cobra sobre
  `$presentacion->cobros()`. Se **borró de raíz** `sesiones.presentacion_id` (columna, migración,
  relación `Sesion::presentacion()`). El reporte de OS no se tocó (misma semántica). Sigue siendo
  satélite: no mueve el saldo. Tests del circuito verdes sobre cobros (42 passed, 3 skip del parcial de
  OS, que sigue diferido).
- **La factura es una etiqueta de los cobros — Etapa 4 de D-029 (D-032):** el link se invirtió de
  `sesiones.factura_id` a `cobros.factura_id`. Una factura al paciente etiqueta sus bloques del paciente,
  una de obra social sus bloques institucionales; `Factura::monto()` = **Σ del monto de sus bloques**
  (se acabó el split por receptor). `EmitirFactura` y `GestionarPresentacion::facturar` etiquetan los
  bloques del receptor (no los condonados). Se **borró de raíz** `sesiones.factura_id` (columna,
  migración, relación `Sesion::factura()`). Sigue siendo satélite: no mueve el saldo. Tests de factura
  verdes sobre bloques (17 passed, 1 skip del parcial de OS).
- **La cobranza se opera sobre cobros; `Pago` se borra — Etapa 3 de D-029 (D-031):** cobrar dejó de
  ser "crear un pago de monto libre" y pasó a mover el estado de un bloque (`cobro`) vía la Action nueva
  `RegistrarCobro`: `pendiente → cobrado` (medio + fecha), `condonado` (baja sin plata) o `revertir`
  (vuelve a pendiente). El bloque es **atómico** (se cobra entero) y todo cambio de estado se **audita**.
  La ficha del paciente opera los bloques por sub-row de la sesión; se sacó todo el aparato de pagos.
  El circuito de obra social (`GestionarPresentacion::registrarCobro`) ahora **da vuelta los cobros
  institucionales del lote** en vez de crear un pago; `Presentacion::montoCobrado` y `Tablero::cobradoEnMes`
  leen cobros `cobrado`. **`Pago` se elimina de raíz** (modelo, tabla, factory, Action, relaciones,
  migraciones). Cable colgado deliberado: el **cobro parcial de OS** se difiere a Etapa 5 (el lote se
  salda entero). Suite: 183 passed, 10 skipped; `migrate:fresh --seed` limpio.
- **El saldo se deriva de los cobros — Etapa 2 de D-029 (D-030):** `CuentaCorriente` dejó de sumar
  sesiones+pagos y ahora deriva el saldo de los `cobros` con estado `pendiente`:
  `saldo = Σ pendiente`, `deudaPaciente = pendiente con financiador null`, `pendienteInstitucion =
  pendiente con financiador no-null` (invariante `deuda + pendiente == saldo`). La tabla `pagos`
  queda **jubilada como fuente del saldo** (una sola fuente de verdad, axioma 2). El `financiador_id`
  del cobro que siembra `GenerarCobrosDeSesion` pasó a ser el **pagador** del paciente —default
  referencial y editable, sin enforcement (antes usaba, por error, la cobertura). Seeder remodelado
  a `cobros`. Núcleo del saldo con tests en verde; el ciclo sesión↔cobro y la periferia de pagos/OS
  quedan **diferidos y anotados** como flecos (ver D-030). Suite: 178 passed, 18 skipped.
- Decisión D-029 (la plata se modela como deuda de sesión ÷ bloques de imputación libres; el
  primitivo `Cobro`; Etapa 1 construida, `CuentaCorriente` y el circuito de OS/factura se rehacen
  sobre él en etapas siguientes).
- **Manual de uso (estilo B):** página estática `/manual` (link *Ayuda* en la barra) con el layout
  `panel` real y datos de ejemplo escritos a mano (sin base sembrada). Diez secciones que calcan el
  sistema como existe, con capturas-maqueta que reusan los mismos componentes/Tailwind de las
  pantallas reales (`resources/views/manual.blade.php`, ruta `Route::view`).
- **README puesto al día:** las secciones §0/§7/§8/§9/§10/§14/§15 reflejaban el modelo *planeado*
  (con `Cargo`, `aplicaciones_pago`, `valores_sesion`, `turnos_recurrentes`) y ahora describen el
  modelo **construido** (split derivado, `Presentacion`, `Factura`, saldo partido, auditoría), con
  una nota de divergencia arriba y las decisiones abiertas/cerradas actualizadas.

### Sin construir todavía

- **IPROSS mes vencido** chico (D-025, aparte del circuito de presentación): fecha esperada de cobro
  sobre `deudaPaciente()` reusando `financiador.esquema_pago = mes_vencido`. `ValorSesion` (versionado
  de aranceles, D-014). Estrategia de cache del saldo y los reportes que faltan (estado de cuenta
  imprimible por paciente, pacientes desactualizados).
- **UI de edición de sesión — Bloque D de D-018:** cablear el motor del Bloque C a la vista —sección
  "Sesiones" en la ficha (fila por sesión con valor/pagado/pendiente/estado + editar estado /
  corregir valor / borrar) y panel de mover-turno en la agenda (que consume
  `Sesion::ocurrenciasSuperpuestas` con `$exceptoSesionId`)—. Es trabajo de `junior`.
