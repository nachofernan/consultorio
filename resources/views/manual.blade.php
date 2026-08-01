<x-layouts.panel title="Manual de uso">
    {{--
        Manual de uso (estilo B, ROADMAP Fase 1). Página estática que documenta el sistema
        *como existe hoy*. No depende de una base sembrada: todos los datos de las capturas
        están escritos a mano acá. Reusa los mismos componentes/Tailwind de las pantallas
        reales para que la maqueta se vea como el producto. Si una pantalla cambia, esta
        página se actualiza a mano — es documentación, no un espejo vivo.
    --}}
    @php
        // Índice de secciones — el orden en que se leen y los anclas de la navegación lateral.
        $secciones = [
            'bienvenida' => 'Bienvenida',
            'tablero' => 'Inicio · el tablero',
            'pacientes' => 'Pacientes y la ficha',
            'sesiones' => 'Sesiones y cobros',
            'modalidades' => 'Las cuatro modalidades',
            'obra-social' => 'Circuito de obra social',
            'facturas' => 'Facturas',
            'financiadores' => 'Financiadores',
            'agenda' => 'Agenda',
            'saldo' => 'Cómo se calcula el saldo',
        ];
        // Clases repetidas de las maquetas, para no ensuciar cada bloque.
        $card = 'rounded-xl border border-gray-200 bg-white p-5 shadow-sm';
        $kpiRotulo = 'text-xs font-medium uppercase tracking-wide text-gray-500';
        $tablaWrap = 'overflow-x-auto rounded-xl border border-gray-200 bg-white shadow-sm';
        $th = 'border-b border-gray-200 bg-gray-50 text-left text-xs font-medium uppercase tracking-wide text-gray-600';
        // Subtítulo de sección: separador entre bloques (borde inferior) + tick ladrillo al
        // frente (terracota-600). El tick sale del pseudo ::before, sin markup extra por bloque.
        $subtitulo = 'mb-5 flex items-center gap-3 border-b border-gray-200 pb-2.5 text-xl font-semibold text-gray-900 before:block before:h-5 before:w-1 before:rounded-full before:bg-terracota-600 before:content-[""]';
    @endphp

    <div class="mb-8">
        <h1 class="text-2xl font-semibold text-gray-900">Manual de uso</h1>
        <p class="mt-1 text-sm text-gray-500">
            Cómo funciona el sistema, pantalla por pantalla. Todo lo que ves acá son ejemplos
            de mentira para ilustrar — tu información real vive en las pantallas de arriba.
        </p>
    </div>

    <div class="lg:grid lg:grid-cols-[13rem_1fr] lg:gap-10">
        {{-- Navegación lateral: índice con anclas. Pegajosa en desktop, apilada en mobile. --}}
        <nav class="mb-8 lg:mb-0">
            <div class="lg:sticky lg:top-8">
                <div class="{{ $kpiRotulo }} mb-2">En esta página</div>
                <ul class="space-y-1 text-sm">
                    @foreach ($secciones as $ancla => $titulo)
                        <li>
                            <a href="#{{ $ancla }}" class="block rounded-md px-2 py-1 text-gray-600 transition hover:bg-gray-100 hover:text-gray-900">
                                {{ $titulo }}
                            </a>
                        </li>
                    @endforeach
                </ul>
            </div>
        </nav>

        <div class="max-w-3xl space-y-14">

            {{-- ============================================================= BIENVENIDA --}}
            <section id="bienvenida" class="scroll-mt-8">
                <h2 class="{{ $subtitulo }}">Bienvenida</h2>
                <div class="mt-3 space-y-4 text-sm leading-relaxed text-gray-600">
                    <p>
                        Este sistema tiene <span class="font-medium text-gray-900">un solo objetivo</span>:
                        que puedas contestar, en cualquier momento, la pregunta que te quita el sueño con la planilla:
                    </p>
                    <blockquote class="rounded-lg border-l-4 border-gray-300 bg-gray-50 px-4 py-3 text-gray-700">
                        “¿Quién me debe, cuánto, cuánto cobré este mes, cuánto me falta y cuánto está
                        pendiente de las obras sociales?”
                    </blockquote>
                    <p>
                        Todo lo demás —la agenda incluida— es soporte de eso. El corazón del sistema es el
                        <span class="font-medium text-gray-900">circuito de la plata</span>: cada sesión que
                        atendés genera una deuda, cada pago la salda, y el saldo de cada paciente se calcula
                        solo. Vos nunca sumás a mano.
                    </p>
                    <div class="{{ $card }}">
                        <div class="text-sm font-semibold text-gray-900">El recorrido en una línea</div>
                        <div class="mt-3 flex flex-wrap items-center gap-2 text-sm">
                            @foreach (['Paciente', 'Sesión', 'Cobro', 'Saldo', 'Tablero'] as $i => $paso)
                                <span class="rounded-full bg-gray-100 px-3 py-1 font-medium text-gray-700">{{ $paso }}</span>
                                @if ($i < 4)
                                    <x-icono name="flecha-derecha" class="h-4 w-4 text-gray-400" />
                                @endif
                            @endforeach
                        </div>
                    </div>
                    <p>
                        Cargás tus pacientes una vez, registrás las sesiones a medida que atendés, anotás los
                        pagos cuando entran, y el sistema mantiene el estado de cuenta al día por vos. Empecemos.
                    </p>
                </div>
            </section>

            {{-- ============================================================= TABLERO --}}
            <section id="tablero" class="scroll-mt-8">
                <h2 class="{{ $subtitulo }}">Inicio · el tablero</h2>
                <div class="mt-3 space-y-4 text-sm leading-relaxed text-gray-600">
                    <p>
                        Es la primera pantalla que ves al entrar (<span class="font-medium text-gray-900">Inicio</span>).
                        Tu cobranza de un vistazo, para todo el mes en curso: cuánto entró, cuánto facturaste,
                        quién te debe y cuánto está esperando en las obras sociales.
                    </p>

                    {{-- Maqueta: las cuatro tarjetas del tablero real --}}
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                        <div class="{{ $card }}">
                            <div class="{{ $kpiRotulo }}">Cobrado este mes</div>
                            <div class="mt-1 text-2xl font-semibold text-green-600">$412.000</div>
                        </div>
                        <div class="{{ $card }}">
                            <div class="{{ $kpiRotulo }}">Facturado este mes</div>
                            <div class="mt-1 text-2xl font-semibold text-gray-900">$530.000</div>
                            <p class="mt-1 text-xs text-gray-400">Cobrado 78% de lo facturado</p>
                        </div>
                        <div class="{{ $card }}">
                            <div class="{{ $kpiRotulo }}">Me deben los pacientes</div>
                            <div class="mt-1 text-2xl font-semibold text-red-600">$96.000</div>
                            <p class="mt-1 text-xs text-gray-400">3 pacientes</p>
                            <p class="mt-1 text-xs text-blue-600">$22.000 a favor (anticipos)</p>
                        </div>
                        <div class="{{ $card }}">
                            <div class="{{ $kpiRotulo }}">Pendiente de instituciones</div>
                            <div class="mt-1 text-2xl font-semibold text-amber-600">$150.000</div>
                            <p class="mt-1 text-xs text-gray-400">Obras sociales y prepagas</p>
                        </div>
                    </div>

                    <ul class="ml-1 space-y-2">
                        <li class="flex gap-2"><span class="text-green-600">●</span> <span><span class="font-medium text-gray-900">Cobrado / facturado del mes</span> — lo que efectivamente entró y lo que emitiste. El porcentaje te dice cuánto de lo trabajado ya cobraste.</span></li>
                        <li class="flex gap-2"><span class="text-red-600">●</span> <span><span class="font-medium text-gray-900">Me deben los pacientes</span> — la suma de todos los saldos deudores. Si alguien pagó de más, ese saldo a favor aparece aparte, en azul.</span></li>
                        <li class="flex gap-2"><span class="text-amber-600">●</span> <span><span class="font-medium text-gray-900">Pendiente de instituciones</span> — lo que te deben las obras sociales y prepagas, separado de lo que te deben los pacientes. Son plazos distintos.</span></li>
                    </ul>

                    <p>
                        Más abajo, <span class="font-medium text-gray-900">Quién me debe</span> lista los deudores
                        ordenados de mayor a menor, con link directo a cada ficha para ir a cobrar.
                    </p>
                    <div class="{{ $tablaWrap }}">
                        <table class="min-w-full divide-y divide-gray-200 text-sm">
                            <thead class="{{ $th }}"><tr><th class="px-4 py-3">Paciente</th><th class="px-4 py-3 text-right">Debe</th></tr></thead>
                            <tbody class="divide-y divide-gray-100">
                                <tr><td class="px-4 py-3 font-medium text-gray-900">Ledesma, Elena</td><td class="px-4 py-3 text-right font-semibold text-red-600">$50.000</td></tr>
                                <tr><td class="px-4 py-3 font-medium text-gray-900">Ruiz, Diego</td><td class="px-4 py-3 text-right font-semibold text-red-600">$32.000</td></tr>
                                <tr><td class="px-4 py-3 font-medium text-gray-900">Sosa, Julián</td><td class="px-4 py-3 text-right font-semibold text-red-600">$14.000</td></tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </section>

            {{-- ============================================================= PACIENTES --}}
            <section id="pacientes" class="scroll-mt-8">
                <h2 class="{{ $subtitulo }}">Pacientes y la ficha</h2>
                <div class="mt-3 space-y-4 text-sm leading-relaxed text-gray-600">
                    <p>
                        En <span class="font-medium text-gray-900">Pacientes</span> tenés el listado completo, con
                        buscador y el saldo de cada uno a la vista. Desde ahí das de alta a alguien nuevo
                        (<span class="font-medium text-gray-900">Nuevo paciente</span>) o entrás a su ficha.
                    </p>
                    <p>
                        En el alta cargás lo esencial: sus datos personales, su <span class="font-medium text-gray-900">arancel</span>
                        (el valor de su sesión), la <span class="font-medium text-gray-900">forma de pago</span> y, si
                        corresponde, su <span class="font-medium text-gray-900">cobertura</span> y su copago. Quién
                        termina poniendo la plata de cada sesión —el paciente o su institución— lo decidís después,
                        sobre cada cobro. Nada de esto está grabado en piedra: se edita cuando cambia.
                    </p>

                    <p class="font-medium text-gray-900">La ficha</p>
                    <p>
                        Es la pantalla donde vive todo lo de una persona. Arriba, cuatro tarjetas de resumen. La más
                        importante es el <span class="font-medium text-gray-900">saldo</span>:
                    </p>

                    {{-- Maqueta: tarjeta de saldo con split (paciente prepaga) --}}
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                        <div class="{{ $card }}">
                            <div class="{{ $kpiRotulo }}">Saldo</div>
                            <div class="mt-1 text-2xl font-semibold text-red-600">Debe $34.000</div>
                            <div class="mt-2 space-y-0.5 border-t border-gray-100 pt-2 text-xs text-gray-500">
                                <div class="flex justify-between gap-2"><span>Del paciente</span><span class="font-medium text-gray-700">$6.000</span></div>
                                <div class="flex justify-between gap-2"><span>Pendiente OSDE</span><span class="font-medium text-gray-700">$28.000</span></div>
                            </div>
                        </div>
                        <div class="{{ $card }}">
                            <div class="{{ $kpiRotulo }}">Última sesión</div>
                            <div class="mt-1 text-lg font-semibold text-gray-900">21/07/2026</div>
                        </div>
                        <div class="{{ $card }}">
                            <div class="{{ $kpiRotulo }}">Frecuencia observada</div>
                            <div class="mt-1 text-lg font-semibold text-gray-900">cada 7,2 días</div>
                        </div>
                        <div class="{{ $card }}">
                            <div class="{{ $kpiRotulo }}">Variación 6 meses</div>
                            <div class="mt-1 text-lg font-semibold text-amber-600">+$4.000 <span class="text-sm font-normal text-gray-400">(13,3%)</span></div>
                        </div>
                    </div>
                    <ul class="ml-1 space-y-2">
                        <li class="flex gap-2"><span class="text-gray-400">·</span> <span><span class="font-medium text-gray-900">Saldo</span> — “Debe” en rojo, “A favor” en verde, “Al día” en gris. Si hay una institución de por medio, se abre en <span class="font-medium text-gray-900">lo que debe el paciente</span> y <span class="font-medium text-gray-900">lo que está pendiente de la obra social/prepaga</span>. Un particular no ve ese desglose porque no lo necesita.</span></li>
                        <li class="flex gap-2"><span class="text-gray-400">·</span> <span><span class="font-medium text-gray-900">Última sesión, frecuencia y variación</span> — datos de seguimiento: cuándo lo viste por última vez, cada cuánto suele venir, y cuánto le subiste el valor en los últimos seis meses.</span></li>
                    </ul>
                    <p>
                        Debajo de las tarjetas están las secciones de <span class="font-medium text-gray-900">Sesiones</span>,
                        <span class="font-medium text-gray-900">Pagos sin asociar</span>, los lotes de obra social y las
                        facturas del paciente. Las vemos a continuación.
                    </p>
                </div>
            </section>

            {{-- ============================================================= SESIONES --}}
            <section id="sesiones" class="scroll-mt-8">
                <h2 class="{{ $subtitulo }}">Sesiones y cobros</h2>
                <div class="mt-3 space-y-4 text-sm leading-relaxed text-gray-600">
                    <p>
                        La tabla de <span class="font-medium text-gray-900">Sesiones</span> es el centro de la ficha.
                        Cada fila es una sesión con su estado, su valor, cuánto se pagó y cuánto queda pendiente.
                    </p>

                    {{-- Maqueta: tabla de sesiones --}}
                    <div class="{{ $tablaWrap }}">
                        <table class="min-w-full divide-y divide-gray-200 text-sm">
                            <thead class="{{ $th }}">
                                <tr>
                                    <th class="px-4 py-3">Fecha</th><th class="px-4 py-3">Estado</th>
                                    <th class="px-4 py-3">Valor</th><th class="px-4 py-3">Pendiente</th>
                                    <th class="px-4 py-3">Pagado</th><th class="px-4 py-3 text-right">Acciones</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                <tr>
                                    <td class="px-4 py-3 text-gray-900">21/07/2026 10:00</td>
                                    <td class="px-4 py-3"><span class="inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium ring-1 ring-inset bg-emerald-50 text-emerald-700 ring-emerald-600/20">Realizada</span></td>
                                    <td class="px-4 py-3 text-gray-900">$34.000</td>
                                    <td class="px-4 py-3"><span class="font-medium text-red-600">$34.000</span></td>
                                    <td class="px-4 py-3 text-gray-900">$0</td>
                                    <td class="px-4 py-3 text-right"><span class="text-base font-bold text-emerald-600">$</span> <span class="ml-2 text-xs font-medium text-gray-500">Ver más</span></td>
                                </tr>
                                <tr>
                                    <td class="px-4 py-3 text-gray-900">14/07/2026 10:00</td>
                                    <td class="px-4 py-3"><span class="inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium ring-1 ring-inset bg-emerald-50 text-emerald-700 ring-emerald-600/20">Realizada</span></td>
                                    <td class="px-4 py-3 text-gray-900">$34.000</td>
                                    <td class="px-4 py-3"><span class="text-gray-500">$0</span></td>
                                    <td class="px-4 py-3 text-gray-900">$34.000</td>
                                    <td class="px-4 py-3 text-right"><span class="text-xs font-medium text-gray-500">Ver más</span></td>
                                </tr>
                                <tr>
                                    <td class="px-4 py-3 text-gray-400">28/07/2026 10:00</td>
                                    <td class="px-4 py-3"><span class="inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium ring-1 ring-inset bg-blue-50 text-blue-700 ring-blue-600/20">Programada</span></td>
                                    <td class="px-4 py-3 text-gray-400">$34.000</td>
                                    <td class="px-4 py-3 text-gray-400">—</td>
                                    <td class="px-4 py-3 text-gray-400">—</td>
                                    <td class="px-4 py-3 text-right"><span class="text-xs font-medium text-gray-500">Ver más</span></td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <p class="font-medium text-gray-900">Cómo se lee</p>
                    <ul class="ml-1 space-y-2">
                        <li class="flex gap-2"><span class="text-gray-400">·</span> <span>Una fila <span class="font-medium text-gray-900">gris</span> (como la programada) todavía <span class="font-medium">no es plata</span>: muestra el valor previsto, pero no debe nada. Recién cuando pasa a <span class="font-medium text-gray-900">Realizada</span> genera saldo.</span></li>
                        <li class="flex gap-2"><span class="text-gray-400">·</span> <span>Los <span class="font-medium text-gray-900">estados</span> son: <span class="font-medium">Programada</span> (agendada, no pasó), <span class="font-medium">Realizada</span> (se hizo, cobra), <span class="font-medium">Cancelada</span> (avisó con tiempo, no se cobra) y <span class="font-medium">Ausente</span> (faltó sin avisar). Solo las realizadas generan deuda.</span></li>
                        <li class="flex gap-2"><span class="text-gray-400">·</span> <span>El <span class="font-medium text-gray-900">valor se congela</span> cuando la sesión pasa a realizada. Si más adelante le subís el arancel al paciente, las sesiones viejas <span class="font-medium">no cambian</span>: el pasado no se reescribe.</span></li>
                    </ul>

                    <p class="font-medium text-gray-900">Registrar y cobrar</p>
                    <ul class="ml-1 space-y-2">
                        <li class="flex gap-2"><span class="text-gray-400">·</span> <span><span class="font-medium text-gray-900">Nueva sesión</span> abre el alta. Te prellena el valor con el arancel vigente del paciente; podés cambiarlo para esa sesión puntual.</span></li>
                        <li class="flex gap-2"><span class="text-gray-400">·</span> <span>El <span class="font-medium text-emerald-700">$ verde</span> al final de la fila cobra esa sesión: registra un pago por el pendiente. Si el paciente te paga varias sesiones juntas, cargás un pago por cada una, o un anticipo suelto que asociás después.</span></li>
                        <li class="flex gap-2"><span class="text-gray-400">·</span> <span>El <span class="font-medium text-gray-900">lápiz</span> en Estado o Valor corrige esa celda sin salir de la tabla. <span class="font-medium text-gray-900">Ver más</span> abre el detalle completo de la sesión.</span></li>
                    </ul>

                    <p class="font-medium text-gray-900">Los pagos de una sesión</p>
                    <p>
                        En la columna <span class="font-medium text-gray-900">Pagado</span>, si hay pagos, un
                        chevron los despliega debajo de la fila: fecha, medio, quién pagó y monto, cada uno con
                        lápiz para corregirlo y tacho para borrarlo. Un cero de más es un error de tipeo, no una
                        regla: el sistema te deja arreglarlo. Si cobraste <span class="font-medium">más</span> que el
                        valor, te avisa en rojo (queda a favor del paciente) pero no te lo impide.
                    </p>
                    <div class="rounded-lg border border-gray-200 bg-gray-50 p-4">
                        <table class="min-w-full text-xs">
                            <tbody class="divide-y divide-gray-200">
                                <tr><td class="py-1.5 pr-3 text-gray-600">14/07/2026</td><td class="py-1.5 pr-3 text-gray-600">Transferencia</td><td class="py-1.5 pr-3 text-gray-600">Paciente</td><td class="py-1.5 pr-3 font-medium text-gray-900">$34.000</td><td class="py-1.5 text-right text-gray-400">✎ 🗑</td></tr>
                            </tbody>
                        </table>
                    </div>
                    <p>
                        La sección <span class="font-medium text-gray-900">Pagos sin asociar</span> lista los anticipos
                        que todavía no colgaste de ninguna sesión. Un anticipo suma al saldo igual, tenga o no sesión:
                        la cuenta corriente considera todos los pagos.
                    </p>
                </div>
            </section>

            {{-- ============================================================= MODALIDADES --}}
            <section id="modalidades" class="scroll-mt-8">
                <h2 class="{{ $subtitulo }}">Las cuatro modalidades</h2>
                <div class="mt-3 space-y-4 text-sm leading-relaxed text-gray-600">
                    <p>
                        Lo que hace especial a este dominio es que <span class="font-medium text-gray-900">no todos
                        pagan igual</span>. Hay cuatro maneras, y se distinguen por <span class="font-medium">quién
                        paga</span> y <span class="font-medium">con qué plazo</span>. El sistema las conoce a todas.
                    </p>
                    <div class="{{ $tablaWrap }}">
                        <table class="min-w-full divide-y divide-gray-200 text-sm">
                            <thead class="{{ $th }}">
                                <tr><th class="px-4 py-3">Modalidad</th><th class="px-4 py-3">Quién paga</th><th class="px-4 py-3">Plazo</th><th class="px-4 py-3">Particularidad</th></tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100 align-top">
                                <tr>
                                    <td class="px-4 py-3 font-medium text-gray-900">Particular</td>
                                    <td class="px-4 py-3 text-gray-600">El paciente / su familia</td>
                                    <td class="px-4 py-3 text-gray-600">Variable</td>
                                    <td class="px-4 py-3 text-gray-600">Cada uno con su valor. Al momento, a la semana o todo el mes junto.</td>
                                </tr>
                                <tr>
                                    <td class="px-4 py-3 font-medium text-gray-900">IPROSS</td>
                                    <td class="px-4 py-3 text-gray-600">La familia</td>
                                    <td class="px-4 py-3 text-gray-600">Mes vencido</td>
                                    <td class="px-4 py-3 text-gray-600">Como particular pero con vencimiento fijo: lo de junio se paga a fin de julio.</td>
                                </tr>
                                <tr>
                                    <td class="px-4 py-3 font-medium text-gray-900">Obra social</td>
                                    <td class="px-4 py-3 text-gray-600">La institución</td>
                                    <td class="px-4 py-3 text-gray-600">~60 días</td>
                                    <td class="px-4 py-3 text-gray-600">Hay que facturar y presentar documentación en fecha. Tiene su propio circuito.</td>
                                </tr>
                                <tr>
                                    <td class="px-4 py-3 font-medium text-gray-900">Prepaga</td>
                                    <td class="px-4 py-3 text-gray-600">Copago el paciente + resto la prepaga</td>
                                    <td class="px-4 py-3 text-gray-600">Copago ya / prepaga a plazo</td>
                                    <td class="px-4 py-3 text-gray-600">Una misma sesión se cobra en dos partes.</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <p>
                        Cada sesión realizada es una deuda por su valor. Sobre esa deuda armás los cobros: cuánto
                        pone el paciente y cuánto una institución. Un paciente de prepaga con un valor de $34.000
                        puede quedar como $6.000 a cobrarle a él y $28.000 pendientes de la prepaga — dos cobros
                        sobre la misma sesión, y eso es lo que ves en el
                        <a href="#pacientes" class="text-gray-900 underline">split del saldo</a>.
                    </p>
                </div>
            </section>

            {{-- ============================================================= OBRA SOCIAL --}}
            <section id="obra-social" class="scroll-mt-8">
                <h2 class="{{ $subtitulo }}">Circuito de obra social</h2>
                <div class="mt-3 space-y-4 text-sm leading-relaxed text-gray-600">
                    <p>
                        Las obras sociales no te pagan sesión por sesión: agrupás las sesiones de un paciente en un
                        <span class="font-medium text-gray-900">período</span> (un mes), armás un <span class="font-medium text-gray-900">lote</span>
                        (una <em>presentación</em>), lo facturás, lo presentás y, semanas después, lo cobrás. Este
                        circuito le sigue el rastro a esa plata que tarda.
                    </p>

                    <p class="font-medium text-gray-900">1 · Armar el lote (desde la ficha)</p>
                    <p>
                        En la ficha del paciente, la sección de obra social te deja tildar las sesiones del mes que
                        van juntas y armar la presentación. Nace en estado <span class="font-medium">pendiente de
                        facturación</span>; su monto se calcula solo, sumando la parte que le toca a la institución.
                    </p>

                    <p class="font-medium text-gray-900">2 · Operar desde el reporte</p>
                    <p>
                        La pantalla <span class="font-medium text-gray-900">Obra social</span> es la vista
                        cross-paciente: todo lo que te deben las instituciones, agrupado, y en qué parte del circuito
                        está cada lote. Arriba, tres alertas; abajo, el detalle por institución con los botones de
                        acción.
                    </p>

                    {{-- Maqueta: las tres alertas --}}
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                        <div class="{{ $card }}">
                            <div class="{{ $kpiRotulo }}">Por presentar fuera de fecha</div>
                            <div class="mt-1 text-2xl font-semibold text-red-600">1</div>
                            <p class="mt-1 text-xs text-gray-400">$28.000 · pasó el día límite</p>
                        </div>
                        <div class="{{ $card }}">
                            <div class="{{ $kpiRotulo }}">Por cobrar</div>
                            <div class="mt-1 text-2xl font-semibold text-blue-600">$122.000</div>
                            <p class="mt-1 text-xs text-gray-400">3 presentadas, en plazo</p>
                        </div>
                        <div class="{{ $card }}">
                            <div class="{{ $kpiRotulo }}">Vencidas sin cobrar</div>
                            <div class="mt-1 text-2xl font-semibold text-gray-500">—</div>
                            <p class="mt-1 text-xs text-gray-400">Nada vencido</p>
                        </div>
                    </div>
                    <ul class="ml-1 space-y-2">
                        <li class="flex gap-2"><span class="text-red-600">●</span> <span><span class="font-medium text-gray-900">Por presentar fuera de fecha</span> — ya se te pasó el día límite de presentación de esa institución. Urgente: si no la presentás, se atrasa todo el cobro.</span></li>
                        <li class="flex gap-2"><span class="text-blue-600">●</span> <span><span class="font-medium text-gray-900">Por cobrar</span> — presentadas y esperando, dentro del plazo. Plata en camino.</span></li>
                        <li class="flex gap-2"><span class="text-red-600">●</span> <span><span class="font-medium text-gray-900">Vencidas sin cobrar</span> — pasó la fecha estimada de cobro y no entró. Hay que reclamar.</span></li>
                    </ul>

                    {{-- Maqueta: detalle por institución --}}
                    <p class="font-medium text-gray-900">Detalle por institución</p>
                    <div class="mb-1 flex items-center justify-between">
                        <span class="text-sm font-semibold text-gray-900">OSDE</span>
                        <span class="text-sm text-gray-500">$78.000 pendiente</span>
                    </div>
                    <div class="{{ $tablaWrap }}">
                        <table class="min-w-full divide-y divide-gray-200 text-sm">
                            <thead class="{{ $th }}">
                                <tr>
                                    <th class="px-4 py-3">Paciente</th><th class="px-4 py-3">Período</th>
                                    <th class="px-4 py-3">Factura</th><th class="px-4 py-3 text-right">Monto</th>
                                    <th class="px-4 py-3">Situación</th><th class="px-4 py-3">Acciones</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                <tr>
                                    <td class="px-4 py-3 text-gray-900">Gómez, Marta</td>
                                    <td class="px-4 py-3 text-gray-600">Jun 2026</td>
                                    <td class="px-4 py-3 text-gray-600">A-0012</td>
                                    <td class="px-4 py-3 text-right text-gray-900">$50.000</td>
                                    <td class="px-4 py-3"><span class="inline-flex rounded-full px-2 py-0.5 text-xs font-medium bg-blue-100 text-blue-700">Por cobrar</span></td>
                                    <td class="px-4 py-3 text-xs font-medium text-emerald-700">Cobrar · <span class="text-red-600">Rechazar</span></td>
                                </tr>
                                <tr>
                                    <td class="px-4 py-3 text-gray-900">Ledesma, Elena</td>
                                    <td class="px-4 py-3 text-gray-600">Jul 2026</td>
                                    <td class="px-4 py-3 text-gray-600">—</td>
                                    <td class="px-4 py-3 text-right text-gray-900">$28.000</td>
                                    <td class="px-4 py-3"><span class="inline-flex rounded-full px-2 py-0.5 text-xs font-medium bg-gray-100 text-gray-700">Por presentar</span> <span class="inline-flex rounded-full bg-red-100 px-2 py-0.5 text-xs font-medium text-red-700">Fuera de fecha</span></td>
                                    <td class="px-4 py-3 text-xs font-medium text-gray-700">Facturar · <span class="text-red-600">Rechazar</span></td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <p>
                        Los botones cambian según dónde esté el lote: primero <span class="font-medium text-gray-900">Facturar</span>
                        (número + fecha), después <span class="font-medium text-gray-900">Presentar</span> (fecha),
                        después <span class="font-medium text-emerald-700">Cobrar</span> (registra el pago de la
                        institución; podés cobrar menos y el resto queda pendiente). <span class="font-medium text-red-600">Rechazar</span>
                        marca que la obra social no lo pagó. Un lote cobrado por completo desaparece del reporte.
                    </p>
                </div>
            </section>

            {{-- ============================================================= FACTURAS --}}
            <section id="facturas" class="scroll-mt-8">
                <h2 class="{{ $subtitulo }}">Facturas</h2>
                <div class="mt-3 space-y-4 text-sm leading-relaxed text-gray-600">
                    <p>
                        <span class="font-medium text-gray-900">Facturas</span> es el registro de los comprobantes que
                        emitís, tanto a particulares como a obras sociales. Es un registro de <span class="font-medium">seguimiento</span>:
                        anotar que emitiste una factura <span class="font-medium">no mueve el saldo ni cobra nada</span> —
                        el cobro es aparte. Sirve para tener el número a mano y saber a quién ya le facturaste.
                    </p>
                    <p>
                        Arriba de todo, la bandeja <span class="font-medium text-gray-900">Por facturar</span>: pacientes
                        que piden factura y tienen sesiones facturables sin comprobante. Es el recordatorio para que
                        puedan pedir su reintegro.
                    </p>
                    <div class="mb-1 rounded-xl border border-amber-200 bg-amber-50 p-4">
                        <div class="mb-3 text-sm font-semibold text-amber-800">Por facturar</div>
                        <div class="flex items-center justify-between gap-3 rounded-lg bg-white px-3 py-2 text-sm shadow-sm ring-1 ring-amber-100">
                            <span class="font-medium text-gray-900">Ruiz, Diego</span>
                            <span class="text-gray-500">2 sesiones · $68.000</span>
                        </div>
                    </div>
                    <p>
                        Emitir una factura se hace desde la <span class="font-medium text-gray-900">ficha del paciente</span>:
                        a un particular tildás las sesiones sueltas; a una obra social, el botón
                        <span class="font-medium text-gray-900">Facturar</span> de cada presentación factura el lote entero.
                    </p>
                    <p>
                        El <span class="font-medium text-gray-900">monto viene precargado</span> —la suma de lo que agrupás—
                        pero es <span class="font-medium">libre</span>: lo podés pisar con lo que diga el comprobante. Es
                        habitual que la factura diga menos que la sesión (la obra social reconoce hasta un tope y el resto
                        lo paga el paciente aparte); si se despega de la suma, te avisa, no te frena. Tocando una factura del
                        paciente la <span class="font-medium text-gray-900">ver / editar</span>: corregís sus datos, cambiás
                        qué sesiones cubre o la eliminás.
                    </p>
                </div>
            </section>

            {{-- ============================================================= FINANCIADORES --}}
            <section id="financiadores" class="scroll-mt-8">
                <h2 class="{{ $subtitulo }}">Financiadores</h2>
                <div class="mt-3 space-y-4 text-sm leading-relaxed text-gray-600">
                    <p>
                        Acá configurás las <span class="font-medium text-gray-900">instituciones</span> que pagan o
                        copagan: obras sociales, prepagas e IPROSS. Cada una se carga una vez y después se elige en la
                        ficha de los pacientes que cubre.
                    </p>
                    <p>
                        Lo importante de cargar bien acá son los <span class="font-medium text-gray-900">plazos</span>:
                        cómo paga cada institución (a <span class="font-medium">días fijos</span> desde que presentás,
                        o a <span class="font-medium">mes vencido</span>) y hasta qué día del mes hay que presentar la
                        documentación. Con eso el sistema calcula, para cada lote, la <span class="font-medium text-gray-900">fecha
                        estimada de cobro</span> y te avisa cuando se te está por pasar el día límite. Si los plazos
                        están mal cargados, las alertas del circuito de obra social mienten.
                    </p>
                </div>
            </section>

            {{-- ============================================================= AGENDA --}}
            <section id="agenda" class="scroll-mt-8">
                <h2 class="{{ $subtitulo }}">Agenda</h2>
                <div class="mt-3 space-y-4 text-sm leading-relaxed text-gray-600">
                    <p>
                        La <span class="font-medium text-gray-900">Agenda</span> es una vista semanal de tus turnos.
                        Es soporte del circuito de plata, no su centro: sirve para ver la semana y agendar, pero la
                        cobranza vive en las fichas.
                    </p>
                    <ul class="ml-1 space-y-2">
                        <li class="flex gap-2"><span class="text-gray-400">·</span> <span>Cada turno es una sesión en estado <span class="font-medium text-gray-900">Programada</span>. Como todavía no pasó, no genera deuda. Cuando la atendés, la marcás <span class="font-medium">Realizada</span> y ahí recién cobra.</span></li>
                        <li class="flex gap-2"><span class="text-gray-400">·</span> <span>Podés agendar un turno <span class="font-medium text-gray-900">suelto</span> o una <span class="font-medium text-gray-900">serie</span> (semanal, quincenal o mensual) de una sola vez. Un paciente que viene dos veces por semana se arma con dos series.</span></li>
                        <li class="flex gap-2"><span class="text-gray-400">·</span> <span>El sistema no te deja pisar dos turnos en el mismo horario: valida el solapamiento al agendar.</span></li>
                    </ul>
                    <p class="text-xs text-gray-400">Feriados, vacaciones y recuperaciones enganchadas al cobro llegan más adelante.</p>
                </div>
            </section>

            {{-- ============================================================= SALDO --}}
            <section id="saldo" class="scroll-mt-8">
                <h2 class="{{ $subtitulo }}">Cómo se calcula el saldo</h2>
                <div class="mt-3 space-y-4 text-sm leading-relaxed text-gray-600">
                    <p>
                        Vale la pena entender esto una vez, porque es la regla de oro de todo el sistema:
                        <span class="font-medium text-gray-900">vos nunca escribís un saldo a mano</span>. Se calcula
                        siempre, a partir de dos cosas: las <span class="font-medium">sesiones realizadas</span> (lo que
                        te deben) y los <span class="font-medium">pagos</span> (lo que entró).
                    </p>
                    <div class="{{ $card }}">
                        <div class="text-center text-sm text-gray-700">
                            <span class="font-semibold text-gray-900">Saldo</span>
                            =
                            <span class="text-red-600">Σ sesiones que cobran</span>
                            −
                            <span class="text-green-600">Σ pagos</span>
                        </div>
                    </div>
                    <ul class="ml-1 space-y-2">
                        <li class="flex gap-2"><span class="text-gray-400">·</span> <span>Por eso una sesión <span class="font-medium">programada</span> o <span class="font-medium">cancelada</span> no suma nada, y borrar un pago mal cargado corrige el saldo al instante: la verdad son las sesiones y los pagos, no un número guardado.</span></li>
                        <li class="flex gap-2"><span class="text-gray-400">·</span> <span>El <span class="font-medium text-gray-900">valor congelado</span> asegura que una sesión de mayo se cuente con el arancel de mayo, aunque hoy cobres más caro.</span></li>
                        <li class="flex gap-2"><span class="text-gray-400">·</span> <span>Cuando hay institución, el saldo se parte: <span class="font-medium">lo del paciente</span> + <span class="font-medium">lo pendiente de la obra social</span>. Los dos juntos dan el total, siempre.</span></li>
                    </ul>
                    <p>
                        La exactitud de la plata es lo más importante del sistema. Si algún número no te cierra,
                        no es que “el saldo esté mal guardado”: revisá las sesiones y los pagos de esa persona, porque
                        de ahí sale todo.
                    </p>
                    <div class="rounded-lg border border-gray-200 bg-gray-50 px-4 py-3 text-xs text-gray-500">
                        ¿Dudas sobre una pantalla puntual? Todo lo de acá es un reflejo escrito a mano del sistema real;
                        si algo no coincide con lo que ves arriba, mandá el detalle y lo ajustamos.
                    </div>
                </div>
            </section>

        </div>
    </div>
</x-layouts.panel>
