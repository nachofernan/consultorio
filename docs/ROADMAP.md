# Roadmap

Las fases del proyecto, en orden. Se tachan a medida que avanzan. El detalle del negocio está en
`README.md` §14; acá está el estado real de ejecución.

**Regla de arranque:** el núcleo financiero (pacientes → sesiones → cargos → pagos → cuenta
corriente) viene antes que la agenda y antes que cualquier pantalla linda. Si el estado de cuenta
no es confiable, nada de lo demás vale la pena.

---

## Fase 0 — Base técnica ✅ (2026-07-21)

- [x] Proyecto Laravel 12 creado (`consultorio/`).
- [x] Livewire 4 instalado.
- [x] Tailwind 4 (viene integrado en el esqueleto vía Vite).
- [x] SQLite configurado, migraciones base corridas (`users`, `cache`, `jobs`).
- [x] Localización AR (timezone, locale `es`, faker `es_AR`).
- [x] Gobernanza del repo: `CLAUDE.md`, agentes (`mentor`/`senior`/`junior`), `docs/`.
- [x] Git inicializado, primer commit.

## Fase 1 — Núcleo financiero (MVP) ⏳

El orden interno es de menor a mayor dependencia; cada paso deja algo testeable.

- [x] **Profesional (tenant)** — modelo, migración y seeder del profesional único. `users.profesional_id`
      + auth mínima (login/logout) + dashboard shell. Global scope por `profesional_id` → resuelto con
      `pacientes` (trait `BelongsToProfesional`, D-010).
- [x] **Pacientes** — modelo + migración + global scope multi-tenant + CRUD Livewire (listado con
      búsqueda + baja lógica, ficha alta/edición) + tests (Pest). Ficha del circuito chico
      *particular* (sin `frecuencia` ni `financiador_id`, D-011). Layout `panel` con navegación.
- [~] **Financiadores** — *Capa 0 (D-016):* entidad `Financiador` (obra social / prepaga / IPROSS /
      otro) + CRUD Livewire + clasificación del paciente en dos ejes independientes
      (`cobertura_financiador_id` y `pagador_financiador_id`); `tipo_cobertura` pasa a derivarse de
      la cobertura. No toca la plata. *Falta (Capa 1/2):* plazos y esquemas de pago, entidad `Cargo`
      con doble cargo de prepaga, `Pago.origen`, saldo partido y circuito de obra social.
- [ ] **Valores de sesión** — historial de aranceles por paciente (versionado). Resuelve "valor
      actual" y "último aumento".
- [x] **Sesiones** — modelo + migración + estado + congelamiento de valor (`valor_snapshot`) al
      pasar a `realizada`/`recuperada`. Regla "genera saldo" centralizada (axioma 6). *Simplificado
      (D-014): sin `Financiador` ni `ValorSesion`; la sesión snapshotea el valor directo, no desde
      una tabla de aranceles.* UI de alta desde la ficha del paciente (`Pacientes\Show`).
- [ ] **Cargos** — generación desde sesiones (service). Doble cargo de prepaga. *Diferido (D-014):
      no hay entidad `Cargo` todavía; llega con el primer paciente no-particular.*
- [x] **Pagos y aplicaciones** — modelo + migración de `Pago` con `sesion_id` nullable.
      *Simplificado (D-014): sin tabla `aplicaciones_pago`; parciales y agrupados se modelan como
      varios registros de `Pago`, no repartiendo uno.* UI de alta desde la ficha del paciente, con
      asociación de anticipos a una sesión existente.
- [x] **Cuenta corriente** — cálculo (`App\Services\CuentaCorriente`, D-014) + UI: saldo visible en
      el listado de pacientes y en la ficha (con detalle de sesiones/pagos). Falta la estrategia de
      cache (decisión abierta) y el tablero agregado (ver "Tablero y reportes", que mira todos los
      pacientes a la vez en vez de uno).
- [ ] **Circuito de obra social** — estados de gestión, fechas, vencimiento estimado.
- [~] **Tablero y reportes** — *parcial (D-015):* tablero de cobros (`App\Services\Tablero` +
      `App\Livewire\Tablero`, reemplaza el dashboard) con cobrado/facturado del mes, me deben, a
      favor y lista de deudores. Los totales se derivan de `CuentaCorriente::saldo()` (axioma 2).
      Falta: pendiente por obra social (llega con financiadores), estado de cuenta imprimible por
      paciente y "pacientes desactualizados".
- [ ] **Importador de Excel/CSV** — onboarding desde planilla.

## Fase 2 — Agenda

- [~] **Agenda liviana (D-017)** — vista semanal de turnos + alta single/serie. `duracion_minutos`
      en la sesión (fin derivado), `duracion_sesion_min` recordada en el paciente, Action
      `AgendarSesionesEnSerie` (materializa sesiones `programada`, no toca la plata) y validación de
      solapamiento en el borde. *Descartada la plantilla viva `turnos_recurrentes`: la repetición es
      alta por lote.* Falta: feriados/vacaciones y el enganche de recuperaciones/reprogramaciones.
- [ ] Feriados / vacaciones.
- [ ] Recuperaciones y reprogramaciones enganchadas al circuito de cobros.

## Fase 3 — SaaS

- [ ] Registro de profesionales.
- [ ] Multi-tenancy efectiva (global scope + aislamiento).
- [ ] Back-office admin (acá se decide Filament — ver D-004).
- [ ] Planes y suscripción (MercadoPago).

## Fase 4 — Extras

- [ ] Recordatorios (WhatsApp/Telegram).
- [ ] Facturación electrónica AFIP.
- [ ] Conciliación bancaria automática.
- [ ] Portal del paciente.
