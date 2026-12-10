<template>
    <div class="min-h-screen bg-gray-100 dark:bg-gray-900 p-3 sm:p-6">
        <!-- Notification Toast -->
        <NotificationToast ref="toast" />
        
        <div v-if="loading" class="text-center py-12">
            <div class="inline-block animate-spin rounded-full h-12 w-12 border-4 border-blue-500 border-t-transparent"></div>
            <p class="text-gray-500 dark:text-gray-400 mt-4">Cargando ticket...</p>
        </div>

        <div v-else class="max-w-7xl mx-auto">
            <!-- Header (bitácora § 133): qué ticket es y cómo está, de un vistazo.
                 En el celular los botones bajan en vez de salirse de la pantalla. -->
            <div class="mb-5 flex flex-col gap-3 lg:flex-row lg:items-start lg:justify-between">
                <div class="min-w-0">
                    <p class="text-sm text-gray-500 dark:text-gray-400">
                        <router-link to="/support" class="hover:underline">Soporte</router-link>
                        · Ticket #{{ ticket.id }}
                    </p>
                    <h1 class="mt-0.5 break-words text-xl font-bold text-gray-800 dark:text-gray-100 sm:text-3xl">
                        {{ ticket.subject }}
                    </h1>
                    <div class="mt-2 flex flex-wrap items-center gap-2">
                        <span :class="groupBadgeClass(workflow.statusGroup || statusGroup(ticket.status))" data-testid="ticket-status-badge">
                            {{ workflow.statusLabel || statusLabel(ticket.status) }}
                        </span>
                        <span :class="priorityBadgeClass(ticket.priority)">Prioridad {{ (priorityLabel(ticket.priority) || ticket.priority || '').toLowerCase() }}</span>
                        <span v-if="esMasivo" :class="massIncidentBadgeClass" data-testid="mass-incident-badge">Incidente masivo</span>
                        <span v-if="ticket.no_charge"
                            :title="ticket.no_charge_reason || 'Esta visita no se le cobra al cliente'"
                            class="rounded-full bg-amber-100 px-2.5 py-0.5 text-xs font-semibold text-amber-700 dark:bg-amber-900/30 dark:text-amber-400">
                            Sin cobro al cliente
                        </span>
                        <span class="text-xs text-gray-500 dark:text-gray-400">
                            Abierto {{ formatDate(ticket.created_at) }}
                            <template v-if="!workflow.isTerminal"> · <span :class="ageClass(edadDelTicket.nivel)">{{ edadDelTicket.texto }}</span></template>
                        </span>
                    </div>
                </div>
                <div class="flex flex-wrap gap-2">
                    <!-- PR C · Un expediente archivado está fuera de la operación:
                         el backend rechaza editarlo, anotarlo y transicionarlo, así
                         que la pantalla tampoco lo ofrece. -->
                    <button
                        v-if="canEdit && !ticket.is_archived"
                        @click="router.push(`/support/${ticketId}/edit`)"
                        class="rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm text-gray-700 transition hover:bg-gray-50 dark:border-gray-600 dark:bg-gray-800 dark:text-gray-200 dark:hover:bg-gray-700"
                    >
                        <v-icon name="fa-edit" class="mr-1 inline h-4 w-4"></v-icon>
                        Editar
                    </button>
                    <button
                        v-if="canArchive && !ticket.is_archived"
                        @click="abrirArchivado"
                        class="rounded-lg border border-amber-300 bg-white px-3 py-2 text-sm text-amber-700 transition hover:bg-amber-50 dark:border-amber-700 dark:bg-gray-800 dark:text-amber-300 dark:hover:bg-amber-900/20"
                    >
                        <v-icon name="bi-archive" class="mr-1 inline h-4 w-4"></v-icon>
                        Archivar
                    </button>
                    <button
                        v-if="canRestore && ticket.is_archived"
                        @click="abrirRestauracion"
                        class="rounded-lg bg-blue-600 px-3 py-2 text-sm text-white transition hover:bg-blue-700"
                    >
                        <v-icon name="ri-arrow-go-back-line" class="mr-1 inline h-4 w-4"></v-icon>
                        Restaurar
                    </button>
                    <button
                        @click="router.push('/support')"
                        class="rounded-lg bg-gray-600 px-3 py-2 text-sm text-white transition hover:bg-gray-700"
                    >
                        <v-icon name="ri-arrow-go-back-line" class="mr-1 inline h-4 w-4"></v-icon>
                        Volver
                    </button>
                </div>
            </div>

            <!-- PR C · El expediente archivado se ve entero, pero con el aviso
                 delante: quien lo abre tiene que saber que no está en operación
                 antes de leer nada, no descubrirlo al intentar anotar. -->
            <div
                v-if="ticket.is_archived"
                class="mb-6 rounded-xl border border-amber-300 bg-amber-50 p-4 dark:border-amber-700 dark:bg-amber-900/30"
            >
                <div class="flex items-start gap-3">
                    <v-icon name="bi-archive" class="mt-0.5 h-5 w-5 flex-shrink-0 text-amber-600 dark:text-amber-400" />
                    <div class="text-sm">
                        <p class="font-bold text-amber-900 dark:text-amber-200">
                            Expediente archivado el {{ formatDate(ticket.archived_at) }}
                        </p>
                        <p v-if="ticket.archived_reason" class="mt-1 text-amber-800 dark:text-amber-300">
                            <span class="font-semibold">Motivo:</span> {{ ticket.archived_reason }}
                        </p>
                        <p v-if="ticket.archiver" class="mt-1 text-amber-800 dark:text-amber-300">
                            <span class="font-semibold">Archivado por:</span>
                            {{ ticket.archiver.user_name }} {{ ticket.archiver.user_lastname }}
                        </p>
                        <p class="mt-2 text-xs text-amber-700 dark:text-amber-400">
                            El expediente se conserva íntegro —notas, adjuntos, cargos e historial— pero está
                            fuera de la operación: no admite ediciones ni notas hasta que se restaure.
                        </p>
                    </div>
                </div>
            </div>

            <!-- ── Siguiente paso (bitácora § 133) ─────────────────────────
                 Sustituye a la tarjeta «Ciclo de vida» con sus ocho botones
                 iguales. Ahora hay UN botón principal —el paso normal, o cerrar
                 cuando ya toca—, «Resolver y cerrar» para hacerlo todo en una
                 ventana, y el resto (esperas, duplicado, cierre especial…) en
                 «Más acciones». Qué cabe lo sigue diciendo el SERVIDOR
                 (`GET .../transitions`): la pantalla no tiene copia de la matriz. -->
            <div
                v-if="!ticket.is_archived && workflow.cargado"
                class="mb-6 rounded-xl bg-white p-4 shadow-md dark:bg-gray-800 sm:p-5"
                data-testid="next-step-card"
            >
                <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div class="min-w-0">
                        <p class="text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">
                            {{ workflow.isTerminal ? 'Ticket terminado' : 'Siguiente paso' }}
                        </p>
                        <p class="mt-0.5 text-sm text-gray-700 dark:text-gray-200">{{ textoSiguientePaso }}</p>
                    </div>

                    <div class="flex flex-wrap items-center gap-2">
                        <button
                            v-if="botonPrincipal"
                            @click="botonPrincipal.ejecutar()"
                            data-testid="primary-action"
                            class="flex items-center gap-2 rounded-lg px-4 py-2.5 text-sm font-semibold text-white shadow transition"
                            :class="botonPrincipal.clase"
                        >
                            <v-icon :name="botonPrincipal.icono" class="h-4 w-4" />
                            {{ botonPrincipal.label }}
                        </button>

                        <button
                            v-if="mostrarResolverAparte"
                            @click="abrirAccion('resolve')"
                            data-testid="resolve-and-close"
                            class="flex items-center gap-2 rounded-lg border border-emerald-300 bg-emerald-50 px-4 py-2.5 text-sm font-semibold text-emerald-800 transition hover:bg-emerald-100 dark:border-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-200"
                        >
                            <v-icon name="md-taskalt" class="h-4 w-4" />
                            Resolver y cerrar
                        </button>

                        <div v-if="masAcciones.length" class="relative">
                            <button
                                @click="menuAcciones = !menuAcciones"
                                data-testid="more-actions"
                                class="flex items-center gap-1 rounded-lg border border-gray-300 px-3 py-2.5 text-sm text-gray-700 transition hover:bg-gray-50 dark:border-gray-600 dark:text-gray-200 dark:hover:bg-gray-700"
                            >
                                Más acciones
                                <v-icon name="md-keyboardarrowdown" class="h-4 w-4" />
                            </button>
                            <!-- Velo transparente: tocar fuera cierra el menú. -->
                            <div v-if="menuAcciones" class="fixed inset-0 z-20" @click="menuAcciones = false"></div>
                            <div
                                v-if="menuAcciones"
                                class="absolute right-0 z-30 mt-1 w-72 max-w-[calc(100vw-2rem)] overflow-hidden rounded-lg border border-gray-200 bg-white py-1 shadow-xl dark:border-gray-700 dark:bg-gray-800"
                            >
                                <template v-for="(grupo, i) in masAccionesAgrupadas" :key="grupo.titulo">
                                    <p class="px-3 pb-1 pt-2 text-[11px] font-semibold uppercase tracking-wide text-gray-400" :class="i ? 'border-t border-gray-100 dark:border-gray-700' : ''">
                                        {{ grupo.titulo }}
                                    </p>
                                    <button
                                        v-for="a in grupo.acciones"
                                        :key="a.key"
                                        @click="menuAcciones = false; a.ejecutar()"
                                        class="block w-full px-3 py-2 text-left text-sm text-gray-700 transition hover:bg-gray-100 dark:text-gray-200 dark:hover:bg-gray-700"
                                    >
                                        <span :class="groupDotClass(a.grupo)" v-if="a.grupo" class="mr-2"></span>{{ a.label }}
                                    </button>
                                </template>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Para cerrar: cada cosa con ✓ o ○. Tocar lo que falta abre la
                     ventana de cierre, donde se completa todo junto. -->
                <div v-if="!workflow.isTerminal && workflow.checklist.length" class="mt-4 border-t border-gray-100 pt-3 dark:border-gray-700" data-testid="close-checklist">
                    <p class="mb-2 text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">
                        Para cerrar
                        <span v-if="workflow.mode === 'simple'" class="ml-1 font-normal normal-case text-gray-400">· flujo simple</span>
                    </p>
                    <div class="flex flex-wrap gap-2">
                        <button
                            v-for="item in workflow.checklist"
                            :key="item.key"
                            @click="resolverRequisito(item)"
                            :data-testid="`check-${item.key}`"
                            class="flex items-center gap-1.5 rounded-full border px-3 py-1 text-xs font-medium transition"
                            :class="item.ok
                                ? 'border-emerald-200 bg-emerald-50 text-emerald-800 dark:border-emerald-800 dark:bg-emerald-900/20 dark:text-emerald-300'
                                : 'border-amber-300 bg-amber-50 text-amber-900 hover:bg-amber-100 dark:border-amber-700 dark:bg-amber-900/20 dark:text-amber-200'"
                        >
                            <v-icon :name="item.ok ? 'bi-check-circle-fill' : 'md-radiobuttonunchecked'" class="h-3.5 w-3.5" />
                            {{ item.label }}
                        </button>
                    </div>
                </div>

                <!-- Por qué no hay botón, cuando no lo hay. Lo dice el servidor. -->
                <p
                    v-if="workflow.closeBlockedBy === 'permission' && !puedeResolver"
                    class="mt-3 rounded-lg bg-slate-50 p-3 text-xs text-slate-700 dark:bg-gray-900/40 dark:text-slate-300"
                >
                    Cerrar exige el permiso <strong>«Tickets · cerrar»</strong>, que tu rol no tiene. Pídeselo a quien administre los roles.
                </p>
                <p
                    v-else-if="workflow.closeBlockedBy === 'status' && !workflow.canWalkClosePath && !workflow.isTerminal"
                    class="mt-3 rounded-lg bg-slate-50 p-3 text-xs text-slate-700 dark:bg-gray-900/40 dark:text-slate-300"
                >
                    Para cerrar todavía hay que llevarlo a «Servicio restablecido», y mover el estado exige el permiso
                    <strong>«Tickets · cambiar estado»</strong>.
                </p>
                <p
                    v-if="workflow.isTerminal && !workflow.actions.reopen"
                    class="mt-3 text-xs text-slate-600 dark:text-slate-400"
                >
                    <template v-if="workflow.reopenBlockedBy === 'permission'">
                        Reabrirlo exige el permiso <strong>«Tickets · reabrir»</strong>. Pídeselo a quien administre los roles.
                    </template>
                    <template v-else>No tiene acciones disponibles para ti.</template>
                </p>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
                <!-- Columna Principal -->
                <div class="lg:col-span-2 space-y-6 min-w-0">
                    <!-- Pestañas (bitácora § 133): antes eran trece tarjetas
                         apiladas. Se usan con v-show y no v-if: intervenciones,
                         mediciones y equipos tienen que seguir montados para que
                         el cierre sepa lo que ya se registró. -->
                    <div class="-mx-3 overflow-x-auto px-3 sm:mx-0 sm:px-0" data-testid="detail-tabs">
                        <div class="flex min-w-max gap-1 rounded-xl bg-white p-1 shadow-sm dark:bg-gray-800">
                            <button
                                v-for="p in pestanasDetalle"
                                :key="p.key"
                                @click="pestanaDetalle = p.key"
                                :data-testid="`detail-tab-${p.key}`"
                                class="flex items-center gap-1.5 rounded-lg px-3 py-2 text-sm font-medium transition"
                                :class="pestanaDetalle === p.key
                                    ? 'bg-blue-600 text-white shadow'
                                    : 'text-gray-600 hover:bg-gray-100 dark:text-gray-300 dark:hover:bg-gray-700'"
                            >
                                {{ p.label }}
                                <span
                                    v-if="p.count"
                                    class="rounded-full px-1.5 text-xs font-semibold"
                                    :class="pestanaDetalle === p.key ? 'bg-white/25 text-white' : 'bg-gray-100 text-gray-600 dark:bg-gray-700 dark:text-gray-300'"
                                >{{ p.count }}</span>
                            </button>
                        </div>
                    </div>

                    <!-- Resumen: lo que pasó y lo que se sabe -->
                    <div v-show="pestanaDetalle === 'resumen'" class="space-y-6">
                    <!-- Descripción -->
                    <div class="bg-white dark:bg-gray-800 rounded-xl shadow-md p-6">
                        <h2 class="text-xl font-bold text-gray-800 dark:text-white mb-4">Descripción</h2>
                        <p class="text-gray-600 dark:text-gray-300">{{ ticket.description || 'Sin descripción' }}</p>
                    </div>

                    <!-- Diagnóstico técnico (PR #2) -->
                    <div class="bg-white dark:bg-gray-800 rounded-xl shadow-md p-6">
                        <h2 class="text-xl font-bold text-gray-800 dark:text-white mb-4">Diagnóstico técnico</h2>

                        <!-- Vacío: se dice que falta, no se esconde la sección.
                             Un ticket sin diagnosticar es información, no un hueco. -->
                        <p
                            v-if="!tieneDiagnostico"
                            class="text-gray-500 dark:text-gray-400 text-sm"
                        >
                            Sin diagnóstico registrado todavía.
                            <router-link
                                v-if="canEdit"
                                :to="`/support/${ticket.id}/edit`"
                                class="text-blue-600 dark:text-blue-400 hover:underline"
                            >
                                Registrarlo
                            </router-link>
                        </p>

                        <dl v-else class="grid grid-cols-1 sm:grid-cols-2 gap-x-6 gap-y-4">
                            <div v-for="campo in camposDeDiagnostico" :key="campo.clave">
                                <dt class="text-xs uppercase tracking-wide text-gray-500 dark:text-gray-400">
                                    {{ campo.etiqueta }}
                                </dt>
                                <dd class="mt-1 text-gray-800 dark:text-gray-100">
                                    <template v-if="campo.valor">
                                        <!-- Sin el código interno (`AC02`): no le dice nada a
                                             quien lee. Queda en el `title` para quien lo necesite. -->
                                        <span :title="campo.valor.code">{{ campo.valor.label }}</span>
                                    </template>
                                    <span v-else class="text-gray-400 dark:text-gray-500 italic">Sin definir</span>
                                </dd>
                            </div>
                        </dl>
                    </div>
                    </div>

                    <!-- Trabajo: intervenciones, mediciones y equipos de la visita -->
                    <div v-show="pestanaDetalle === 'trabajo'" class="space-y-6">
                    <!-- Intervenciones tecnicas (PR F1 - seccion 14) -->
                    <TicketInterventions
                        ref="interventionsRef"
                        :ticket-id="ticketId"
                        :puede-intervenir="canIntervene"
                        :ticket-archivado="!!ticket.is_archived"
                        :tecnicos="staffList"
                        @cambio="loadTicket"
                        @cargadas="interventionsForSelect = $event"
                    />

                    <!-- Pruebas tecnicas (PR F2 - secciones 12 y 13) -->
                    <!-- Obligatoria sólo en el flujo formal; opcional en el simple. -->
                    <TicketMeasurements
                        ref="measurementsRef"
                        :ticket-id="ticketId"
                        :puede-medir="canIntervene"
                        :bloqueado="!!ticket.is_archived || workflow.isTerminal"
                        :intervenciones="interventionsForSelect"
                        :prueba-final-obligatoria="workflow.cargado ? workflow.requiresFinalTest : null"
                        @cambio="alCambiarMedicion"
                    />

                   <!-- Equipos y materiales de la visita.
                        Descuentan del inventario de quien los aporta y quedan
                        en el kardex: cargar un equipo aquí es sacarlo de la
                        bodega de verdad, no anotarlo. -->
                    <div v-if="puedeEquipos" class="bg-white dark:bg-gray-800 rounded-xl shadow-md p-6">
                        <div class="flex justify-between items-center mb-1">
                            <h2 class="text-xl font-bold text-gray-800 dark:text-white">Equipos de la visita</h2>
                            <span v-if="equipmentItems.length" class="text-xs text-blue-600 dark:text-blue-400">
                                {{ equipmentItems.length }} línea(s) · {{ formatCurrency(equipmentTotal) }}
                            </span>
                        </div>
                        <p class="text-xs text-gray-500 dark:text-gray-400 mb-4">
                            Lo que se le entrega al cliente y lo que se le retira. Cada línea mueve el inventario
                            de verdad y queda en el historial del equipo.
                        </p>

                        <ul v-if="equipmentItems.length" class="space-y-2 mb-4">
                            <li v-for="item in equipmentItems" :key="item.id"
                                class="flex items-center justify-between gap-3 px-3 py-2 rounded-lg border"
                                :class="item.is_reversed
                                    ? 'bg-gray-50 dark:bg-gray-800/40 border-dashed border-gray-300 dark:border-gray-600 opacity-70'
                                    : (item.is_return
                                        ? 'bg-amber-50 dark:bg-amber-900/10 border-amber-200 dark:border-amber-900/40'
                                        : 'bg-gray-50 dark:bg-gray-700/30 border-gray-200 dark:border-gray-700')">
                                <div class="min-w-0">
                                    <p class="text-sm font-medium truncate"
                                       :class="item.is_reversed ? 'text-gray-500 dark:text-gray-400 line-through' : 'text-gray-800 dark:text-white'">
                                        <span :class="item.is_return ? 'text-amber-600 dark:text-amber-400' : 'text-emerald-600 dark:text-emerald-400'">
                                            {{ item.is_return ? '←' : '→' }}
                                        </span>
                                        {{ item.is_device ? deviceModelText(item) : item.label }}
                                    </p>
                                    <p class="text-[11px] text-gray-500 dark:text-gray-400">
                                        {{ item.is_return ? (item.is_scrapped ? 'Retirado y dado de baja' : 'Retirado del cliente') : (item.is_device ? 'Equipo entregado' : 'Material usado') }}
                                        <template v-if="item.is_device"> · {{ deviceIdsText(item) }}</template>
                                        <template v-if="!item.is_device"> · {{ fmtQty(item.quantity) }}{{ item.unit ? ' ' + item.unit : '' }}</template>
                                        <template v-if="item.unit_price != null"> · {{ formatCurrency(item.unit_price * item.quantity) }}</template>
                                    </p>
                                    <!-- La linea revertida NO se oculta: el expediente tiene que contar
                                         que el aparato se movio, y quien lo deshizo, cuando y por que. -->
                                    <p v-if="item.is_reversed" class="mt-1 text-[11px] text-red-500 dark:text-red-400">
                                        Deshecho{{ item.reversed_by_name ? ' por ' + item.reversed_by_name : '' }}{{ item.reversed_at ? ' · ' + formatDate(item.reversed_at) : '' }}
                                        <template v-if="item.reversal_reason"> · «{{ item.reversal_reason }}»</template>
                                    </p>
                                </div>
                                <div class="shrink-0 flex items-center gap-1">
                                    <!-- Cobrar NO descuenta: lleva la línea al formulario de cargo. -->
                                    <button v-if="puedeCobrarLineas && lineaCobrable(item) && !lineasEnElCargo.has(item.id)"
                                        @click="cobrarLinea(item)" type="button"
                                        title="Pasar esta línea a un cargo (no vuelve a descontar inventario)"
                                        class="px-2 py-1 text-xs rounded-md text-indigo-600 dark:text-indigo-400 hover:bg-indigo-50 dark:hover:bg-indigo-900/30 transition">
                                        Cobrar
                                    </button>
                                    <span v-else-if="lineasEnElCargo.has(item.id)" class="text-[11px] text-indigo-600 dark:text-indigo-400">en el cargo</span>
                                    <button v-if="puedeEquipos && !item.is_reversed && !equipmentLocked" @click="removeEquipment(item)" :disabled="equipmentBusy" type="button"
                                        :title="item.is_return ? 'Deshacer el retiro (con motivo)' : 'Deshacer la captura (con motivo). No es devolución de material gastado.'"
                                        class="p-1.5 rounded-md text-red-400 hover:text-red-600 hover:bg-red-100 dark:hover:bg-red-900/30 transition disabled:opacity-50">
                                        <v-icon name="md-delete" class="w-4 h-4" />
                                    </button>
                                </div>
                            </li>
                        </ul>
                        <p v-else class="text-sm text-gray-500 dark:text-gray-400 italic mb-4">
                            Todavía no se ha movido ningún equipo en este ticket.
                        </p>

                        <!-- Ticket cerrado o archivado: la hoja se lee, no se mueve. -->
                        <p v-if="puedeEquipos && equipmentLocked"
                            class="mb-3 text-xs text-slate-700 dark:text-slate-300 bg-slate-50 dark:bg-gray-700/40 border border-slate-200 dark:border-gray-600 rounded-lg px-3 py-2">
                            🔒 {{ equipmentLock.message || 'El ticket está cerrado: para mover equipos hay que reabrirlo con motivo.' }}
                        </p>

                        <div v-if="puedeEquipos && !equipmentLocked" class="space-y-3 border-t border-gray-100 dark:border-gray-700 pt-4">
                            <!-- Entregar un equipo con serial. Se ve SIEMPRE: vacío,
                                 explica por qué y cuál es el siguiente paso. -->
                            <SerialDevicePicker v-model:model="serialModelFilter"
                                :devices="availableDevices" :loaded="equipmentLoaded" :busy="equipmentBusy"
                                action-label="Entregar" context="esta visita" @pick="addDevice" />

                            <!-- Retirar un equipo que el cliente ya tiene -->
                            <div v-if="installedDevices.length" class="grid grid-cols-1 sm:grid-cols-[1fr_auto_auto] gap-2">
                                <SearchableSelect v-model="returnPick" :items="installedDevices" :item-label="deviceFullLabel"
                                    item-icon="" placeholder="− Retirar equipo del cliente…"
                                    search-placeholder="Serial, MAC o modelo…" :disabled="equipmentBusy"
                                    clearable clear-label="Ninguno" :clear-value="null" size="sm" />
                                <SearchableSelect v-model="returnTarget" :items="returnTargetOptions" item-key="key"
                                    item-label="label" item-icon="" placeholder="¿A dónde vuelve?"
                                    search-placeholder="Buscar bodega o persona…" :disabled="equipmentBusy" size="sm" />
                                <button @click="retireDevice" type="button" :disabled="!returnPick || equipmentBusy"
                                    class="px-4 py-2 text-sm text-white rounded-lg transition disabled:opacity-50"
                                    :class="vaADarDeBaja ? 'bg-red-600 hover:bg-red-700' : 'bg-amber-600 hover:bg-amber-700'">
                                    {{ vaADarDeBaja ? 'Retirar y dar de baja' : 'Retirar' }}
                                </button>
                                <p v-if="vaADarDeBaja" class="sm:col-span-3 text-xs text-red-600 dark:text-red-400">
                                    El equipo saldrá del inventario como dado de baja y no volverá a aparecer como
                                    disponible. Úsalo sólo si volvió inservible.
                                </p>
                            </div>

                            <!-- Materiales. La sección se ve SIEMPRE: si no hay
                                 nada que ofrecer, se explica por qué. -->
                            <p class="text-xs font-medium text-gray-600 dark:text-gray-300">Materiales por cantidad (cable, conectores…)</p>
                            <p v-if="equipmentLoaded && !availableMaterials.length"
                                class="text-xs text-amber-800 dark:text-amber-300 bg-amber-50 dark:bg-amber-900/20 border border-amber-200 dark:border-amber-800 rounded-lg px-3 py-2">
                                No hay materiales que puedas usar en esta visita.
                                {{ materialsStatus.message || '' }}
                            </p>
                            <div v-if="availableMaterials.length" class="grid grid-cols-1 sm:grid-cols-[1fr_6rem_auto] gap-2">
                                <SearchableSelect v-model="materialPickKey" :items="materialOptions" item-key="key"
                                    :item-label="materialLabel" item-icon="" placeholder="+ Agregar material…"
                                    search-placeholder="Buscar material: cable, RJ45, amarres…"
                                    :disabled="equipmentBusy" data-testid="material-search"
                                    clearable clear-label="Ninguno" :clear-value="null" size="sm" />
                                <div class="flex items-center gap-1">
                                    <input v-model.number="materialQty" type="number" :min="quantityStep(materialPick)" :step="quantityStep(materialPick)"
                                        :max="materialPick ? materialPick.quantity : null" onwheel="this.blur()"
                                        :disabled="equipmentBusy" data-testid="material-qty"
                                        class="charge-num w-full px-3 py-2 text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-800 dark:text-white focus:outline-none focus:ring-2 focus:ring-green-500 disabled:opacity-50" />
                                    <span class="text-xs text-gray-600 dark:text-gray-300">{{ materialPick?.unit || '' }}</span>
                                </div>
                                <button @click="addMaterial" type="button" :disabled="!materialPick || equipmentBusy || !!materialQtyError"
                                    class="px-4 py-2 text-sm bg-blue-600 text-white rounded-lg hover:bg-blue-700 transition disabled:opacity-50">
                                    Agregar
                                </button>
                            </div>
                            <p v-if="materialPick && materialQtyError" class="text-[11px] text-rose-600 dark:text-rose-400" data-testid="material-qty-error">
                                {{ materialQtyError }}
                            </p>
                            <p v-else-if="materialPick" class="text-[11px] text-gray-500 dark:text-gray-400">
                                Disponible en {{ materialPick.source_label }}: {{ fmtQty(materialPick.quantity) }}{{ materialPick.unit ? ` ${materialPick.unit}` : '' }}
                                · {{ materialDecimals(materialPick) === 0 ? 'cantidades enteras' : `hasta ${materialDecimals(materialPick)} decimal(es)` }}.
                            </p>
                        </div>

                        <p v-if="puedeEquipos" class="mt-3 text-[11px] text-gray-400 dark:text-gray-500">
                            El equipo entregado queda a nombre del cliente y el retirado vuelve al inventario.
                            Cobrarlo es aparte y no vuelve a descontar: usa «Cobrar» en la línea o «Cobrar equipo del
                            ticket» en Cargos. Deshacer una línea corrige una captura (con motivo); no es la devolución
                            parcial de material gastado.
                        </p>
                    </div>
                    </div>

                    <!-- Cobros -->
                    <div v-show="pestanaDetalle === 'cobros'" class="space-y-6">
                   <!-- Cargos del Ticket (Staff Only) -->
                    <div v-if="canCharge" ref="chargesCard" class="bg-white dark:bg-gray-800 rounded-xl shadow-md p-6">
                        <div class="flex justify-between items-center mb-4">
                            <h2 class="text-xl font-bold text-gray-800 dark:text-white">Cargos del Ticket</h2>
                            <button
                                v-if="!ticket.no_charge"
                                @click="showChargeForm = !showChargeForm"
                                class="text-sm bg-green-600 hover:bg-green-700 text-white px-3 py-1 rounded-lg flex items-center gap-1 transition"
                            >
                                <v-icon name="md-add" class="w-4 h-4" />
                                Nuevo Cargo
                            </button>
                        </div>

                        <!-- Ticket sin cobro: no se esconde el bloque, se explica.
                             Esconderlo dejaría a quien busca el botón pensando que
                             le falta un permiso. -->
                        <div v-if="ticket.no_charge"
                            class="mb-4 rounded-lg border border-amber-200 dark:border-amber-800 bg-amber-50 dark:bg-amber-900/20 px-4 py-3 text-sm text-amber-800 dark:text-amber-300">
                            Este ticket está marcado <strong>sin cobro al cliente</strong>, así que no admite cargos.
                            <span v-if="ticket.no_charge_reason">Motivo: {{ ticket.no_charge_reason }}.</span>
                            Si finalmente hay que cobrarlo, quita la marca en <em>Editar ticket</em>.
                        </div>

                        <!-- Formulario nuevo cargo -->
                        <div v-if="showChargeForm && !ticket.no_charge" class="mb-6 bg-gray-50 dark:bg-gray-700/50 p-4 rounded-lg border border-gray-200 dark:border-gray-600 space-y-4">
                            <div class="flex items-center gap-2 p-3 bg-blue-50 dark:bg-blue-900/20 rounded-lg text-sm">
                                <v-icon name="bi-person" class="w-4 h-4 text-blue-600 dark:text-blue-400" />
                                <span class="text-gray-600 dark:text-gray-300">Se cobrará a:</span>
                                <strong class="text-gray-800 dark:text-white">{{ nombreDelCliente }}</strong>
                            </div>
                            <div class="space-y-3">
                                <datalist id="ticket-charge-unit-options">
                                    <option v-for="u in unitOptions" :key="u" :value="u" />
                                </datalist>
                                <div v-for="(item, idx) in chargeForm.items" :key="idx" class="grid grid-cols-2 sm:grid-cols-3 gap-3 p-3 bg-white dark:bg-gray-700 rounded-lg border border-gray-200 dark:border-gray-600">
                                    <div class="col-span-2 sm:col-span-3">
                                        <label class="block text-xs font-medium text-gray-600 dark:text-gray-400 mb-1">Descripción</label>
                                        <input
                                            v-model="item.description"
                                            type="text"
                                            placeholder="Ej: Cambio de antena, Cable UTP, Visita técnica…"
                                            class="w-full px-3 py-2 text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-800 dark:text-white focus:outline-none focus:ring-2 focus:ring-green-500"
                                        />
                                    </div>
                                    <div>
                                        <label class="block text-xs font-medium text-gray-600 dark:text-gray-400 mb-1">Cantidad</label>
                                        <input
                                            v-model.number="item.quantity"
                                            type="number"
                                            min="0.01"
                                            step="0.01"
                                            onwheel="this.blur()"
                                            class="charge-num w-full px-3 py-2 text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-800 dark:text-white focus:outline-none focus:ring-2 focus:ring-green-500"
                                        />
                                    </div>
                                    <div>
                                        <label class="block text-xs font-medium text-gray-600 dark:text-gray-400 mb-1">Unidad</label>
                                        <input
                                            v-model.trim="item.unit"
                                            list="ticket-charge-unit-options"
                                            type="text"
                                            placeholder="Unidad"
                                            class="w-full px-3 py-2 text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-800 dark:text-white focus:outline-none focus:ring-2 focus:ring-green-500"
                                        />
                                    </div>
                                    <div class="col-span-2 sm:col-span-1">
                                        <label class="block text-xs font-medium text-gray-600 dark:text-gray-400 mb-1">Precio unitario</label>
                                        <input
                                            v-model.number="item.unit_price"
                                            type="number"
                                            min="0"
                                            step="1"
                                            onwheel="this.blur()"
                                            class="charge-num w-full px-3 py-2 text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-800 dark:text-white focus:outline-none focus:ring-2 focus:ring-green-500"
                                        />
                                    </div>
                                    <div class="flex items-center justify-between col-span-2 sm:col-span-3">
                                        <span class="text-sm text-gray-600 dark:text-gray-300">
                                            {{ formatQuantity(item) }} × {{ formatCurrency(item.unit_price) }} —
                                            Subtotal: <strong>{{ formatCurrency(item.quantity * item.unit_price) }}</strong>
                                        </span>
                                        <button v-if="chargeForm.items.length > 1" @click="removeChargeItem(idx)" class="text-red-500 hover:text-red-700">
                                            <v-icon name="md-delete" class="w-4 h-4" />
                                        </button>
                                    </div>
                                </div>
                            </div>

                            <div class="flex flex-wrap items-center gap-3">
                                <button @click="addChargeItem" class="text-sm text-blue-600 hover:text-blue-800 dark:text-blue-400 flex items-center gap-1">
                                    <v-icon name="md-add" class="w-4 h-4" />
                                    Agregar ítem
                                </button>

                                <!-- El equipo ya salió del inventario; esto sólo
                                     trae su descripción y su precio al cargo para
                                     no volver a teclearlos. Lo que se cobra sigue
                                     decidiéndolo quien factura: la línea entra
                                     editable como cualquier otra. Los retiros no
                                     aparecen — no se cobra lo que se recogió. -->
                                <select v-if="cobrablesDisponibles.length" v-model.number="chargePick" @change="addChargeFromEquipment"
                                    class="text-sm bg-gray-50 dark:bg-gray-700 border border-gray-200 dark:border-gray-600 rounded-lg px-2 py-1.5 text-gray-700 dark:text-gray-200">
                                    <option :value="null">+ Cobrar equipo del ticket</option>
                                    <option v-for="it in cobrablesDisponibles" :key="it.id" :value="it.id">
                                        {{ it.is_device ? '' : `${it.quantity}${it.unit ? ' ' + it.unit : ''} · ` }}{{ it.label }}{{ it.unit_price != null ? ` — ${formatCurrency(it.unit_price * it.quantity)}` : '' }}
                                    </option>
                                </select>
                                <span v-if="cobrables.length" class="text-[11px] text-gray-500 dark:text-gray-400">
                                    Trae una línea ya usada: no vuelve a descontar inventario. Los servicios van como ítem manual.
                                </span>
                            </div>

                            <div>
                                <label class="block text-xs font-medium text-gray-600 dark:text-gray-400 mb-1">Fecha de vencimiento (opcional)</label>
                                <input
                                    v-model="chargeForm.due_date"
                                    type="date"
                                    class="w-full px-3 py-2 text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-800 dark:text-white focus:outline-none focus:ring-2 focus:ring-green-500"
                                />
                            </div>
                            <div>
                                <label class="block text-xs font-medium text-gray-600 dark:text-gray-400 mb-1">Notas (opcional)</label>
                                <textarea
                                    v-model="chargeForm.notes"
                                    rows="2"
                                    class="w-full px-3 py-2 text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-800 dark:text-white focus:outline-none focus:ring-2 focus:ring-green-500"
                                ></textarea>
                            </div>

                            <!-- Acuerdo de pago: igual que la cartera de la instalación. -->
                            <div>
                                <label class="flex items-center gap-2 cursor-pointer">
                                    <input v-model="chargeForm.en_cuotas" type="checkbox" data-testid="charge-in-installments"
                                        class="w-4 h-4 rounded border-gray-300 dark:border-gray-600 text-blue-600 focus:ring-blue-500" />
                                    <span class="text-sm font-medium text-gray-700 dark:text-gray-300">Cobrar en cuotas</span>
                                </label>
                                <ChargeInstallmentsFields v-if="chargeForm.en_cuotas" v-model="chargeForm.cuotas"
                                    :total="chargeTotal" class="mt-2" />
                            </div>

                            <div class="flex justify-between items-center border-t border-gray-200 dark:border-gray-600 pt-3">
                                <span class="text-sm font-semibold text-gray-700 dark:text-gray-300">
                                    Total: <span class="text-lg text-green-600 dark:text-green-400">{{ formatCurrency(chargeTotal) }}</span>
                                </span>
                                <div class="flex gap-2">
                                    <button @click="cancelCharge" class="px-3 py-1 text-sm text-gray-600 dark:text-gray-400 hover:bg-gray-200 dark:hover:bg-gray-600 rounded">Cancelar</button>
                                    <button
                                        @click="submitCharge"
                                        :disabled="submittingCharge || !isChargeFormValid"
                                        class="px-4 py-1 text-sm bg-green-600 text-white rounded hover:bg-green-700 transition disabled:opacity-50"
                                    >
                                        {{ submittingCharge ? 'Generando...' : 'Generar Cargo' }}
                                    </button>
                                </div>
                            </div>
                        </div>

                        <!-- Lista de cargos existentes -->
                        <div v-if="loadingCharges" class="text-center py-4 text-sm text-gray-500 dark:text-gray-400">Cargando cargos...</div>
                        <div v-else-if="ticketCharges.length > 0" class="space-y-3">
                            <div v-for="charge in ticketCharges" :key="charge.id"
                                class="p-4 bg-gray-50 dark:bg-gray-700/30 rounded-lg border border-gray-100 dark:border-gray-700">
                                <div class="flex justify-between items-center">
                                    <div>
                                        <p class="text-sm font-semibold text-gray-800 dark:text-white">Factura #{{ charge.number }}</p>
                                        <p class="text-xs text-gray-500 dark:text-gray-400">{{ formatDate(charge.created_at) }}</p>
                                        <p v-if="charge.notes" class="text-xs text-gray-500 dark:text-gray-400 mt-1">{{ charge.notes }}</p>
                                    </div>
                                    <div class="text-right">
                                        <p class="text-sm font-bold text-green-600 dark:text-green-400">{{ formatCurrency(charge.total) }}</p>
                                        <!-- Financiado: la factura queda «pagada» porque lo debido
                                             salió a las cuotas, pero decir «Pagado» confunde. -->
                                        <span v-if="charge.installments && charge.status === 'paid'"
                                            class="text-xs px-2 py-0.5 rounded-full font-medium bg-blue-100 text-blue-700 dark:bg-blue-900/30 dark:text-blue-300">En cuotas</span>
                                        <span v-else :class="chargeStatusClass(charge.status)" class="text-xs px-2 py-0.5 rounded-full font-medium">{{ chargeStatusLabel(charge.status) }}</span>
                                        <a :href="`/billing/invoices/${charge.id}`" class="block text-xs text-blue-600 dark:text-blue-400 hover:underline mt-1">Ver factura</a>
                                    </div>
                                </div>

                                <!-- Acuerdo de pago del cargo -->
                                <div v-if="charge.installments" class="mt-3 text-xs" data-testid="charge-plan">
                                    <p class="text-gray-700 dark:text-gray-300">
                                        En <strong>{{ charge.installments.count }} cuotas</strong>
                                        {{ charge.installments.mode === 'separate' ? 'en facturas aparte' : 'dentro de la mensualidad' }}
                                        · financiado {{ formatCurrency(charge.installments.financed) }}
                                    </p>
                                    <ul class="mt-1 space-y-0.5">
                                        <li v-for="c in charge.installments.items" :key="c.number" class="flex justify-between gap-2 text-gray-600 dark:text-gray-400">
                                            <span>Cuota {{ c.number }} de {{ c.of }}<template v-if="c.due_date"> · vence {{ formatDay(c.due_date) }}</template></span>
                                            <span>
                                                {{ formatCurrency(c.amount) }} ·
                                                <template v-if="c.paid">pagada</template>
                                                <template v-else-if="c.state === 'pending'">espera la próxima mensualidad</template>
                                                <template v-else>en factura #{{ c.invoice_number }}</template>
                                            </span>
                                        </li>
                                    </ul>
                                </div>
                                <div v-if="puedeCambiarCuotas(charge)" class="mt-2">
                                    <button v-if="editandoCuotas !== charge.id" type="button" @click="abrirCuotas(charge)"
                                        data-testid="edit-installments"
                                        class="text-xs text-blue-600 dark:text-blue-400 hover:underline">
                                        {{ charge.installments ? 'Cambiar cuotas' : 'Pasar a cuotas' }}
                                    </button>
                                    <div v-else class="space-y-2">
                                        <ChargeInstallmentsFields v-model="cuotasEdit" :total="totalAFinanciar(charge)"
                                            :locked-mode="modoBloqueado(charge)" />
                                        <div class="flex flex-wrap gap-2">
                                            <button type="button" @click="guardarCuotas(charge)" :disabled="guardandoCuotas"
                                                class="px-3 py-1.5 text-xs font-semibold text-white bg-blue-600 hover:bg-blue-700 rounded-lg disabled:opacity-50">
                                                {{ guardandoCuotas ? 'Guardando…' : 'Guardar cuotas' }}
                                            </button>
                                            <button v-if="charge.installments" type="button" @click="guardarCuotas(charge, true)" :disabled="guardandoCuotas"
                                                class="px-3 py-1.5 text-xs text-red-600 dark:text-red-400 hover:underline">
                                                Quitar cuotas
                                            </button>
                                            <button type="button" @click="editandoCuotas = null" class="px-3 py-1.5 text-xs text-gray-500">Cancelar</button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div v-else class="text-center py-4 text-sm text-gray-500 dark:text-gray-400 italic">
                            No hay cargos registrados en este ticket.
                        </div>
                    </div>
                    </div>

                    <!-- Notas y archivos -->
                    <div v-show="pestanaDetalle === 'notas'" class="space-y-6">
                    <!-- Bitácora de Trabajo (Notas del Staff) -->
                    <div class="bg-white dark:bg-gray-800 rounded-xl shadow-md p-6">
                        <div class="flex justify-between items-center mb-4">
                            <h2 class="text-xl font-bold text-gray-800 dark:text-white">Bitácora de Trabajo</h2>
                            <button 
                                v-if="canNote"
                                @click="showNoteForm = true"
                                class="text-sm bg-blue-600 hover:bg-blue-700 text-white px-3 py-1 rounded-lg transition flex items-center gap-1"
                            >
                                <v-icon name="md-add" class="w-4 h-4" />
                                Nueva Nota
                            </button>
                        </div>

                        <!-- Formulario para Nueva Nota -->
                        <div v-if="showNoteForm" class="mb-6 bg-gray-50 dark:bg-gray-700/50 p-4 rounded-lg border border-gray-200 dark:border-gray-600">
                            <h3 class="text-sm font-semibold text-gray-700 dark:text-gray-200 mb-2">
                                {{ editingNoteId ? 'Editar Nota' : 'Agregar Nueva Nota' }}
                            </h3>
                            <textarea 
                                v-model="noteContent"
                                rows="3"
                                class="w-full px-3 py-2 text-sm rounded-lg border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-800 dark:text-white focus:outline-none focus:ring-2 focus:ring-blue-500 mb-3"
                                placeholder="Escribe aquí los detalles del trabajo realizado..."
                            ></textarea>
                            <div class="flex justify-end gap-2 text-sm">
                                <button 
                                    @click="cancelNote"
                                    class="px-3 py-1 text-gray-600 dark:text-gray-400 hover:bg-gray-200 dark:hover:bg-gray-600 rounded"
                                >
                                    Cancelar
                                </button>
                                <button 
                                    @click="saveNote"
                                    :disabled="!noteContent.trim() || savingNote"
                                    class="px-4 py-1 bg-blue-600 text-white rounded hover:bg-blue-700 transition disabled:opacity-50"
                                >
                                    {{ savingNote ? 'Guardando...' : 'Guardar' }}
                                </button>
                            </div>
                        </div>

                        <!-- Lista de Notas -->
                        <div v-if="ticket.messages?.length > 0" class="space-y-4">
                            <div v-for="message in ticket.messages" :key="message.id" 
                                 class="p-4 bg-gray-50 dark:bg-gray-700/30 rounded-lg border border-gray-100 dark:border-gray-700 relative group">
                                <div class="flex justify-between items-start mb-2">
                                    <div class="flex items-center gap-2">
                                        <div class="w-8 h-8 rounded-full bg-blue-100 dark:bg-blue-900/40 flex items-center justify-center text-blue-600 dark:text-blue-400 font-bold text-xs">
                                            {{ (message.author_label || '?').charAt(0) }}
                                        </div>
                                        <div>
                                            <!-- `author_label` lo resuelve el backend: usuario vivo,
                                                 si no el nombre congelado al escribir, si no
                                                 «Usuario eliminado». Nunca se accede a
                                                 `user.user_name` directamente, porque `user_id`
                                                 puede ser NULL desde que dar de baja a un cliente
                                                 dejó de borrar sus notas (H-6). -->
                                            <p class="text-sm font-semibold text-gray-800 dark:text-white">{{ message.author_label }}</p>
                                            <p class="text-[10px] text-gray-500 dark:text-gray-400">{{ formatDate(message.created_at) }}</p>
                                        </div>
                                    </div>
                                    <div v-if="canNote" class="flex gap-1 opacity-0 group-hover:opacity-100 transition-opacity">
                                        <button @click="editNote(message)" class="p-1 text-gray-400 hover:text-blue-500 transition-colors">
                                            <v-icon name="fa-edit" class="w-4 h-4" />
                                        </button>
                                        <button @click="deleteNote(message.id)" class="p-1 text-gray-400 hover:text-red-500 transition-colors">
                                            <v-icon name="md-delete" class="w-4 h-4" />
                                        </button>
                                    </div>
                                </div>
                                <p class="text-sm text-gray-600 dark:text-gray-300 whitespace-pre-wrap">{{ message.message }}</p>
                            </div>
                        </div>
                        <div v-else class="text-center py-4 text-gray-500 dark:text-gray-400 text-sm italic">
                            No hay notas registradas en este ticket.
                        </div>
                    </div>

                    <!-- Archivos Adjuntos -->
                    <div v-if="ticket.attachments?.length > 0" class="bg-white dark:bg-gray-800 rounded-xl shadow-md p-6">
                        <h2 class="text-xl font-bold text-gray-800 dark:text-white mb-4">Archivos Adjuntos</h2>
                        <div class="space-y-2">
                            <div v-for="attachment in ticket.attachments" :key="attachment.id"
                                 class="flex items-center justify-between p-3 bg-gray-50 dark:bg-gray-700 rounded-lg">
                                <div class="flex items-center gap-3">
                                    <v-icon name="bi-file-earmark" class="w-5 h-5 text-gray-500" />
                                    <div>
                                        <span class="text-sm text-gray-800 dark:text-white">{{ attachment.file_name }}</span>
                                        <p class="text-[10px] text-gray-500 dark:text-gray-400">
                                            Subido por {{ attachment.author_label }}
                                        </p>
                                    </div>
                                </div>
                                <div class="flex items-center gap-3">
                                    <button 
                                        v-if="isImage(attachment.file_name)"
                                        @click="openImage(attachment)"
                                        class="text-blue-600 hover:text-blue-700 text-sm flex items-center gap-1"
                                    >
                                        <v-icon name="fa-eye" class="w-4 h-4" />
                                        Ver
                                    </button>
                                    <!-- `download_url` fuerza Content-Disposition:
                                         attachment en el servidor. El atributo
                                         `download` de HTML no basta: sólo se
                                         respeta en el mismo origen y el navegador
                                         acabaría abriendo la imagen en la pestaña. -->
                                    <a :href="attachment.download_url" target="_blank"
                                       class="text-gray-600 hover:text-gray-800 dark:text-gray-300 dark:hover:text-white text-sm flex items-center gap-1">
                                        <v-icon name="md-download" class="w-4 h-4" />
                                        Descargar
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>

                   <!-- Gestión del Ticket: subir evidencia. Exige `ticket_attach`,
                        no `ticket_edit`: adjuntar es una capacidad propia. -->
                    <div v-if="canAttach" class="bg-white dark:bg-gray-800 rounded-xl shadow-md p-6">
                         <h2 class="text-xl font-bold text-gray-800 dark:text-white mb-4">Gestión del Ticket</h2>
                         
                         <div class="space-y-4">
                            <!-- Subir Imágenes de Trabajo -->
                            <div>
                                <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-2">Evidencia de Trabajo (Imágenes)</label>
                                <div class="border-2 border-dashed border-gray-300 dark:border-gray-600 rounded-lg p-4 text-center">
                                    <input
                                        ref="fileInput"
                                        type="file"
                                        multiple
                                        accept="image/*"
                                        @change="handleFileChange"
                                        class="hidden"
                                    />
                                    <button
                                        type="button"
                                        @click="fileInput.click()"
                                        class="px-4 py-2 bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-300 rounded-lg hover:bg-gray-200 dark:hover:bg-gray-600 transition"
                                    >
                                        <v-icon name="bi-images" class="w-5 h-5 inline mr-2" />
                                        Seleccionar Imágenes
                                    </button>
                                </div>

                                <!-- Previsualización -->
                                <div v-if="selectedFiles.length > 0" class="mt-4 grid grid-cols-2 sm:grid-cols-4 gap-4">
                                    <div v-for="(file, index) in selectedFiles" :key="index" class="relative group">
                                        <img :src="file.preview" class="w-full h-24 object-cover rounded-lg border border-gray-200 dark:border-gray-700" />
                                        <button 
                                            @click="removeFile(index)"
                                            class="absolute top-1 right-1 bg-red-500 text-white rounded-full p-1 opacity-0 group-hover:opacity-100 transition"
                                        >
                                            <v-icon name="io-close" class="w-3 h-3" />
                                        </button>
                                    </div>
                                </div>
                            </div>

                            <button
                                @click="updateTicket"
                                :disabled="updating"
                                class="w-full px-6 py-3 bg-blue-600 hover:bg-blue-700 text-white rounded-lg transition disabled:opacity-50"
                            >
                                <span v-if="!updating">Actualizar Ticket</span>
                                <span v-else>Guardando...</span>
                            </button>
                         </div>
                    </div>
                    </div>

                    <!-- Historial -->
                    <div v-show="pestanaDetalle === 'historial'" class="space-y-6">
                    <!-- Historial inalterable (PR #3 · F1-17) -->
                    <div v-if="canViewHistory" class="bg-white dark:bg-gray-800 rounded-xl shadow-md p-6">
                        <div class="flex justify-between items-center mb-1">
                            <h2 class="text-xl font-bold text-gray-800 dark:text-white">Historial</h2>
                            <span class="text-xs text-gray-400 dark:text-gray-500">Registro no editable</span>
                        </div>
                        <p class="text-xs text-gray-500 dark:text-gray-400 mb-4">
                            Horas en Colombia (America/Bogota).
                        </p>

                        <div v-if="historialCargando && !historial.length" class="flex items-center gap-3 py-4 text-gray-500 dark:text-gray-400">
                            <div class="animate-spin rounded-full h-5 w-5 border-2 border-blue-500 border-t-transparent"></div>
                            <span class="text-sm">Cargando historial…</span>
                        </div>

                        <p v-else-if="historialError" class="text-sm text-amber-700 dark:text-amber-300">
                            No se pudo cargar el historial.
                            <button type="button" @click="cargarHistorial(1)" class="underline font-medium">Reintentar</button>
                        </p>

                        <p v-else-if="!historial.length" class="text-sm text-gray-500 dark:text-gray-400">
                            Todavía no hay movimientos registrados en este ticket.
                        </p>

                        <ol v-else class="relative border-l border-gray-200 dark:border-gray-700 ml-2 space-y-5">
                            <li v-for="evento in historial" :key="evento.id" class="ml-5">
                                <span class="absolute -left-[5px] w-2.5 h-2.5 rounded-full bg-blue-500"></span>

                                <p class="text-sm text-gray-800 dark:text-gray-100">
                                    {{ etiquetaDeEvento(evento) }}
                                </p>

                                <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">
                                    {{ actorDe(evento) }} · {{ formatDateBogota(evento.created_at) }}
                                </p>
                            </li>
                        </ol>

                        <button
                            v-if="historialHayMas"
                            type="button"
                            @click="cargarHistorial(historialPagina + 1)"
                            :disabled="historialCargando"
                            class="mt-5 text-sm text-blue-600 dark:text-blue-400 hover:underline disabled:opacity-50"
                        >
                            {{ historialCargando ? 'Cargando…' : 'Ver movimientos anteriores' }}
                        </button>
                    </div>
                    </div>

                    <!-- Modal de Visualización de Imagen (Estilo Manual) -->
                    <Teleport to="body">
                        <div 
                          v-if="lightboxImage" 
                          class="fixed inset-0 z-app-modal flex items-center justify-center p-4 bg-black/70 backdrop-blur-md"
                          @click="lightboxImage = null"
                        >
                          <div 
                            class="bg-white dark:bg-gray-800 rounded-xl shadow-2xl max-w-5xl w-full mx-4 overflow-hidden transform transition-all border border-gray-100 dark:border-gray-700 mx-auto"
                            @click.stop
                          >
                            <div class="p-6 border-b border-gray-100 dark:border-gray-700 flex justify-between items-start bg-indigo-50/50 dark:bg-gray-700/30">
                              <div>
                                <h3 class="text-xl font-bold text-gray-900 dark:text-white">Vista Previa</h3>
                                 <span class="text-xs text-indigo-500 dark:text-indigo-300 uppercase font-semibold tracking-wider mt-1 block">Imagen Adjunta</span>
                              </div>
                              <button 
                                @click="lightboxImage = null"
                                class="text-gray-400 hover:text-gray-600 dark:hover:text-gray-200 transition-colors p-1 rounded hover:bg-gray-100 dark:hover:bg-gray-600"
                              >
                                <v-icon name="io-close" class="w-6 h-6" />
                              </button>
                            </div>
                            
                            <div class="p-0 bg-gray-50 dark:bg-gray-900/50 flex justify-center items-center min-h-[8rem]">
                                <!-- Si el archivo ya no está en el almacenamiento, el
                                     endpoint responde 404 y el <img> mostraría el icono
                                     roto sin decir por qué. Se sustituye por un aviso. -->
                                <div v-if="lightboxError" class="p-8 text-center">
                                    <p class="text-gray-700 dark:text-gray-200 font-medium">
                                        No se pudo cargar la vista previa.
                                    </p>
                                    <p class="text-sm text-gray-500 dark:text-gray-400 mt-1">
                                        El archivo ya no está disponible en el almacenamiento.
                                    </p>
                                </div>
                                <img
                                    v-else
                                    :src="lightboxImage"
                                    @error="lightboxError = true"
                                    class="max-w-full max-h-[80vh] rounded-none shadow-sm"
                                    alt="Vista previa"
                                />
                            </div>

                            <div class="p-6 border-t border-gray-100 dark:border-gray-700 bg-white dark:bg-gray-800 flex justify-end gap-3">
                               <a
                                v-if="!lightboxError"
                                :href="lightboxDownload"
                                target="_blank"
                                class="px-5 py-2 border border-gray-300 dark:border-gray-600 text-gray-700 dark:text-gray-300 rounded-lg hover:bg-gray-50 dark:hover:bg-gray-700 font-medium text-sm transition-colors flex items-center gap-2"
                              >
                                <v-icon name="md-download" class="w-4 h-4" />
                                Descargar
                              </a>
                              <button 
                                @click="lightboxImage = null"
                                class="px-5 py-2 bg-indigo-600 text-white rounded-lg hover:bg-indigo-700 font-medium text-sm transition-colors"
                              >
                                Cerrar
                              </button>
                            </div>
                          </div>
                        </div>
                    </Teleport>
                </div>

                <!-- Columna Lateral -->
                <div class="space-y-6">
                    <!-- Ficha técnica del cliente (bitácora § 133): dónde es,
                         cómo contactarlo, plan, red, estado del servicio y otros
                         tickets abiertos. Antes: nombre, correo y teléfono. -->
                    <TicketCustomerCard
                        v-if="ticket.user_id"
                        :user-id="ticket.user_id"
                        :excluir="ticket.id"
                    />
                    <!-- KAN-129 R2b · Un masivo no tiene cliente: lo que importa
                         es qué cayó, a cuántos y por cuánto tiempo. -->
                    <TicketImpactCard
                        v-else-if="esMasivo && relaciones?.impact"
                        :ticket-id="ticket.id"
                        :impacto="relaciones.impact"
                        :sectorial="relaciones.sectorial"
                        :puede-editar="canEdit && !ticket.is_archived"
                        @guardado="alGuardarAfectacion"
                    />
                    <!-- Cliente dado de baja: el expediente sobrevive sin ficha. -->
                    <div v-else-if="!esMasivo" class="rounded-xl bg-white p-5 shadow-md dark:bg-gray-800">
                        <h3 class="mb-2 text-base font-bold text-gray-800 dark:text-white">Cliente</h3>
                        <p class="text-sm text-gray-600 dark:text-gray-300">{{ nombreDelCliente }}</p>
                    </div>

                    <!-- Atención: técnico y prioridad se cambian AQUÍ, sin ir a
                         «Editar». Cada cambio pasa por el mismo PUT y sus permisos. -->
                    <div class="rounded-xl bg-white p-5 shadow-md dark:bg-gray-800" data-testid="attention-card">
                        <h3 class="mb-3 text-base font-bold text-gray-800 dark:text-white">Atención</h3>

                        <p class="mb-1 text-xs font-medium text-gray-500 dark:text-gray-400">Técnico asignado</p>
                        <SearchableSelect
                            v-if="puedeReasignar"
                            :model-value="ticket.staff_id ?? ''"
                            @update:model-value="cambiarTecnico"
                            :items="tecnicosAsignables"
                            item-key="id"
                            :item-label="(s) => `${s.user_name} ${s.user_lastname}`"
                            item-sublabel="role_name"
                            item-icon="md-supportagent-round"
                            placeholder="Sin asignar"
                            search-placeholder="Buscar técnico..."
                            clearable
                            clear-label="Sin asignar"
                            :disabled="guardandoAtencion"
                            size="sm"
                        />
                        <p v-else class="text-sm text-gray-800 dark:text-gray-100">
                            {{ ticket.staff ? `${ticket.staff.user_name} ${ticket.staff.user_lastname || ''}` : 'Sin asignar' }}
                        </p>

                        <p class="mb-1 mt-4 text-xs font-medium text-gray-500 dark:text-gray-400">Prioridad</p>
                        <div v-if="puedeCambiarPrioridad" class="grid grid-cols-4 gap-1">
                            <button
                                v-for="p in ['low', 'medium', 'high', 'urgent']"
                                :key="p"
                                @click="cambiarPrioridad(p)"
                                :disabled="guardandoAtencion"
                                class="rounded-md border px-1 py-1.5 text-xs font-medium transition disabled:opacity-50"
                                :class="ticket.priority === p
                                    ? priorityBadgeClass(p) + ' !rounded-md justify-center border-transparent ring-2 ring-offset-1 ring-blue-400 dark:ring-offset-gray-800'
                                    : 'border-gray-200 text-gray-600 hover:bg-gray-50 dark:border-gray-600 dark:text-gray-300 dark:hover:bg-gray-700'"
                            >
                                {{ priorityLabel(p) || p }}
                            </button>
                        </div>
                        <span v-else :class="priorityBadgeClass(ticket.priority)">{{ priorityLabel(ticket.priority) }}</span>

                        <dl class="mt-4 space-y-1 text-xs text-gray-500 dark:text-gray-400">
                            <div class="flex justify-between gap-2">
                                <dt>Categoría</dt>
                                <dd class="text-gray-700 dark:text-gray-300">{{ getCategoryLabel(ticket.category) }}</dd>
                            </div>
                            <div v-if="ticket.closed_at" class="flex justify-between gap-2">
                                <dt>Cerrado</dt>
                                <dd class="text-gray-700 dark:text-gray-300">{{ formatDate(ticket.closed_at) }}</dd>
                            </div>
                        </dl>
                    </div>

                    <!-- KAN-129 R2b · Incidente padre, asociados, duplicados y reincidencia. -->
                    <TicketRelationsCard v-if="relaciones" :links="relaciones" />
                </div>
            </div>
        </div>
    </div>
        <!-- ── PR C · Archivar expediente ──────────────────────────────────
             Doble confirmación: motivo escrito Y el número del ticket tecleado.
             Las dos se validan TAMBIÉN en el servidor; esto es la puerta, no la
             cerradura. Un `confirm()` se acepta por reflejo — escribir el número
             obliga a mirar cuál es. -->
        <Teleport to="body">
            <div
                v-if="modalArchivar"
                class="fixed inset-0 z-app-modal flex items-center justify-center bg-black/70 p-4 backdrop-blur-sm"
                @click="cerrarArchivado"
            >
                <div
                    class="w-full max-w-lg overflow-hidden rounded-xl border border-gray-100 bg-white shadow-2xl dark:border-gray-700 dark:bg-gray-800"
                    @click.stop
                >
                    <div class="border-b border-gray-100 bg-amber-50/60 p-6 dark:border-gray-700 dark:bg-gray-700/30">
                        <h3 class="text-xl font-bold text-gray-900 dark:text-white">
                            Archivar el ticket #{{ ticket.id }}
                        </h3>
                        <p class="mt-1 text-sm text-gray-600 dark:text-gray-300">
                            El expediente se conserva íntegro y puede restaurarse en cualquier momento.
                            No se borra ninguna nota, adjunto ni cargo.
                        </p>
                    </div>

                    <div class="space-y-4 p-6">
                        <!-- Trabajo vivo: dos barreras más, porque archivar un
                             ticket en curso casi siempre es un error. -->
                        <div
                            v-if="ticketActivo"
                            class="rounded-lg border border-red-300 bg-red-50 p-3 dark:border-red-700 dark:bg-red-900/30"
                        >
                            <p class="text-sm font-semibold text-red-800 dark:text-red-300">
                                Este ticket está {{ statusLabel(ticket.status) }}: tiene trabajo en curso.
                            </p>
                            <p class="mt-1 text-xs text-red-700 dark:text-red-400">
                                Un ticket activo sólo se archiva si es un duplicado o un error de registro.
                                Si el trabajo simplemente terminó, <strong>ciérralo</strong> en vez de archivarlo:
                                así sigue contando en las estadísticas.
                            </p>

                            <label class="mt-3 block text-xs font-semibold text-red-800 dark:text-red-300">
                                Razón
                            </label>
                            <select
                                v-model="formArchivo.reason_code"
                                class="mt-1 w-full rounded-lg border border-red-300 bg-white px-3 py-2 text-sm dark:border-red-700 dark:bg-gray-900 dark:text-gray-100"
                            >
                                <option value="">Selecciona…</option>
                                <option value="duplicate">Es un duplicado de otro ticket</option>
                                <option value="registration_error">Se abrió por error de registro</option>
                            </select>

                            <label class="mt-3 flex items-start gap-2 text-xs text-red-800 dark:text-red-300">
                                <input
                                    v-model="formArchivo.acknowledge_active"
                                    type="checkbox"
                                    class="mt-0.5 rounded border-red-400"
                                />
                                <span>Entiendo que estoy archivando un ticket con trabajo en curso.</span>
                            </label>
                        </div>

                        <div>
                            <label class="block text-sm font-semibold text-gray-700 dark:text-gray-200">
                                Motivo del archivado <span class="text-red-500">*</span>
                            </label>
                            <textarea
                                v-model="formArchivo.reason"
                                rows="3"
                                maxlength="500"
                                placeholder="Explica por qué se retira este expediente de la operación…"
                                class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm dark:border-gray-600 dark:bg-gray-900 dark:text-gray-100"
                            ></textarea>
                            <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                                {{ formArchivo.reason.length }}/500 · mínimo 10 caracteres.
                                Queda registrado en el historial con tu nombre.
                            </p>
                        </div>

                        <div>
                            <label class="block text-sm font-semibold text-gray-700 dark:text-gray-200">
                                Escribe <span class="font-mono text-amber-600 dark:text-amber-400">{{ ticket.id }}</span>
                                para confirmar <span class="text-red-500">*</span>
                            </label>
                            <input
                                v-model="formArchivo.confirm_ticket_id"
                                type="text"
                                inputmode="numeric"
                                autocomplete="off"
                                :placeholder="`Número del ticket (${ticket.id})`"
                                class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 font-mono text-sm dark:border-gray-600 dark:bg-gray-900 dark:text-gray-100"
                            />
                        </div>
                    </div>

                    <div class="flex justify-end gap-2 border-t border-gray-100 bg-gray-50 p-4 dark:border-gray-700 dark:bg-gray-900/40">
                        <button
                            @click="cerrarArchivado"
                            class="rounded-lg px-4 py-2 text-sm text-gray-600 transition hover:bg-gray-200 dark:text-gray-300 dark:hover:bg-gray-700"
                        >
                            Cancelar
                        </button>
                        <button
                            :disabled="!archivadoListo || enviandoArchivo"
                            @click="archivarTicket"
                            class="rounded-lg bg-amber-600 px-4 py-2 text-sm font-semibold text-white transition hover:bg-amber-700 disabled:cursor-not-allowed disabled:opacity-40"
                        >
                            {{ enviandoArchivo ? 'Archivando…' : 'Archivar expediente' }}
                        </button>
                    </div>
                </div>
            </div>
        </Teleport>

        <!-- ── PR C · Restaurar expediente ─────────────────────────────────
             Con motivo propio, igual que archivar. Alguien va a encontrarse de
             vuelta un ticket que creía retirado y debe constar por qué. -->
        <Teleport to="body">
            <div
                v-if="modalRestaurar"
                class="fixed inset-0 z-app-modal flex items-center justify-center bg-black/70 p-4 backdrop-blur-sm"
                @click="cerrarRestauracion"
            >
                <div
                    class="w-full max-w-lg overflow-hidden rounded-xl border border-gray-100 bg-white shadow-2xl dark:border-gray-700 dark:bg-gray-800"
                    @click.stop
                >
                    <div class="border-b border-gray-100 bg-blue-50/60 p-6 dark:border-gray-700 dark:bg-gray-700/30">
                        <h3 class="text-xl font-bold text-gray-900 dark:text-white">
                            Restaurar el ticket #{{ ticket.id }}
                        </h3>
                        <p class="mt-1 text-sm text-gray-600 dark:text-gray-300">
                            Vuelve a la operación con el estado que tenía al archivarse.
                        </p>
                    </div>

                    <div class="p-6">
                        <label class="block text-sm font-semibold text-gray-700 dark:text-gray-200">
                            Motivo de la restauración <span class="text-red-500">*</span>
                        </label>
                        <textarea
                            v-model="formRestauracion.reason"
                            rows="3"
                            maxlength="500"
                            placeholder="Explica por qué vuelve a la operación…"
                            class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm dark:border-gray-600 dark:bg-gray-900 dark:text-gray-100"
                        ></textarea>
                        <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                            {{ formRestauracion.reason.length }}/500 · mínimo 10 caracteres.
                        </p>
                    </div>

                    <div class="flex justify-end gap-2 border-t border-gray-100 bg-gray-50 p-4 dark:border-gray-700 dark:bg-gray-900/40">
                        <button
                            @click="cerrarRestauracion"
                            class="rounded-lg px-4 py-2 text-sm text-gray-600 transition hover:bg-gray-200 dark:text-gray-300 dark:hover:bg-gray-700"
                        >
                            Cancelar
                        </button>
                        <button
                            :disabled="formRestauracion.reason.trim().length < 10 || enviandoRestauracion"
                            @click="restaurarTicket"
                            class="rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white transition hover:bg-blue-700 disabled:cursor-not-allowed disabled:opacity-40"
                        >
                            {{ enviandoRestauracion ? 'Restaurando…' : 'Restaurar expediente' }}
                        </button>
                    </div>
                </div>
            </div>
        </Teleport>

        <!-- ── Modal único de las acciones del ciclo de vida ───────────────
             Uno solo y no cinco: las cinco piden lo mismo —una confirmación y,
             según el caso, un motivo— y cinco copias del mismo formulario se
             desincronizan a la primera corrección. Lo que cambia entre ellas
             está en `ACCIONES`. -->
        <Teleport to="body">
            <div
                v-if="accion"
                class="fixed inset-0 z-app-modal flex items-center justify-center bg-black/70 p-4 backdrop-blur-sm"
                @click="cerrarAccion"
            >
                <div
                    class="flex max-h-[92vh] w-full flex-col overflow-hidden rounded-xl border border-gray-100 bg-white shadow-2xl dark:border-gray-700 dark:bg-gray-800"
                    :class="revisaAlCerrar ? 'max-w-3xl' : 'max-w-lg'"
                    @click.stop
                >
                    <div class="border-b border-gray-100 p-6 dark:border-gray-700" :class="accion.cabecera">
                        <h3 class="text-xl font-bold text-gray-900 dark:text-white">{{ accion.titulo }}</h3>
                        <p class="mt-1 text-sm text-gray-600 dark:text-gray-300">{{ accion.descripcion }}</p>
                    </div>

                    <div class="flex-1 space-y-4 overflow-y-auto p-6">
                        <!-- KAN-129 R2b · Duplicado y asociado exigen decir DE CUÁL. -->
                        <TicketLinkPicker
                            v-if="accion.clave === 'transition' && accionDestino?.requires_link"
                            v-model="vinculoElegido"
                            :vinculo="accionDestino.requires_link"
                            :ticket-id="ticketId"
                            :user-id="ticket.user_id"
                        />

                        <!-- Lo que esta acción le hace a OTROS tickets, o al vínculo
                             de éste, antes de pulsar. -->
                        <p v-if="avisoDeVinculos" class="rounded-lg border border-purple-200 bg-purple-50 p-3 text-xs text-purple-900 dark:border-purple-800 dark:bg-purple-900/20 dark:text-purple-200" data-testid="links-notice">
                            {{ avisoDeVinculos }}
                        </p>

                        <!-- Revisión antes de cerrar: el asunto con el que se radicó
                             y el diagnóstico se pueden corregir AQUÍ, sin salir a
                             «Editar». Lo que se reportó por teléfono («Sin
                             internet») muchas veces no es lo que se encontró en la
                             visita, y el filtro por asunto sólo sirve si el asunto
                             final es el real. Se guarda antes de cerrar, con los
                             permisos de siempre (ticket_edit, ticket_diagnose,
                             ticket_confirm_cause). -->
                        <div v-if="revisaAlCerrar" class="space-y-4 rounded-lg border border-slate-200 p-4 dark:border-gray-700">
                            <p class="text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">
                                Revisa antes de cerrar
                            </p>

                            <TicketSubjectField
                                v-model="revision.asunto"
                                :deshabilitado="!canEdit"
                                :error="erroresRevision.subject || erroresRevision.subject_id"
                            />
                            <p v-if="!canEdit" class="-mt-2 text-xs text-gray-500 dark:text-gray-400">
                                Cambiar el asunto exige el permiso «Tickets · editar».
                            </p>

                            <TicketDiagnosisFields
                                v-model="revision.diagnostico"
                                :errores="erroresRevision"
                                :bloqueados="camposDeDiagnosticoBloqueados"
                                :solo-campos="workflow.mode === 'simple' ? ['solution', 'result'] : null"
                                :etiquetas="workflow.mode === 'simple' ? { solution: '¿Qué se hizo?', result: '¿Cómo quedó? (opcional)' } : {}"
                                :obligatorios="workflow.mode === 'simple' ? ['solution'] : ['confirmed_cause', 'solution', 'result']"
                                :titulo="workflow.mode === 'simple' ? 'Lo que se hizo' : null"
                                :ayuda="workflow.mode === 'simple'
                                    ? 'Para cerrar basta con decir qué se hizo.'
                                    : 'Lo que se encontró y se hizo en la visita. La causa confirmada, la acción y el resultado son requisitos de cierre.'"
                            />
                        </div>

                        <!-- «Resolver y cerrar» (§ 133): lo que va a pasar, antes de
                             pulsar. Nada de esto se salta reglas: cada paso es una
                             transición normal y el cierre lo vuelve a validar el
                             servidor. -->
                        <div v-if="accion.clave === 'resolve' && workflow.closePath.length"
                            class="rounded-lg border border-blue-200 bg-blue-50 p-3 text-xs text-blue-900 dark:border-blue-800 dark:bg-blue-900/20 dark:text-blue-200">
                            Se moverá paso a paso:
                            {{ workflow.statusLabel }}
                            <template v-for="paso in workflow.closePath" :key="paso.code"> → <strong>{{ paso.label }}</strong></template>
                            → <strong>{{ accionFinalDeResolver === 'propose' ? 'Cierre propuesto' : 'Cerrado' }}</strong>.
                        </div>

                        <div v-if="accion.clave === 'resolve' && faltaMedicionFinal"
                            class="space-y-3 rounded-lg border border-amber-300 bg-amber-50 p-3 dark:border-amber-800 dark:bg-amber-900/25"
                            data-testid="resolve-final-test">
                            <p class="text-xs font-semibold text-amber-900 dark:text-amber-200">Medición final</p>
                            <div class="flex flex-wrap gap-4 text-sm">
                                <label v-if="canIntervene" class="flex items-center gap-2 text-gray-800 dark:text-gray-100">
                                    <input v-model="medicionFinal.modo" type="radio" value="medir" class="text-blue-600" />
                                    La tomé
                                </label>
                                <label class="flex items-center gap-2 text-gray-800 dark:text-gray-100">
                                    <input v-model="medicionFinal.modo" type="radio" value="exentar" class="text-blue-600" />
                                    No se pudo medir
                                </label>
                            </div>

                            <div v-if="medicionFinal.modo === 'medir' && canIntervene" class="grid grid-cols-1 gap-2 sm:grid-cols-4">
                                <div class="sm:col-span-2">
                                    <label class="block text-xs font-semibold text-gray-700 dark:text-gray-200">Qué se midió <span class="text-red-500">*</span></label>
                                    <input v-model="medicionFinal.test_type" list="resolve-test-types" type="text" maxlength="80"
                                        placeholder="Potencia óptica, velocidad, ping…"
                                        class="mt-1 w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm text-gray-800 dark:border-gray-600 dark:bg-gray-700 dark:text-white" />
                                    <datalist id="resolve-test-types">
                                        <option v-for="s in sugerenciasDeMedicion" :key="s" :value="s" />
                                    </datalist>
                                </div>
                                <div>
                                    <label class="block text-xs font-semibold text-gray-700 dark:text-gray-200">Valor <span class="text-red-500">*</span></label>
                                    <input v-model="medicionFinal.value" type="text" maxlength="255" placeholder="-18.5"
                                        class="mt-1 w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm text-gray-800 dark:border-gray-600 dark:bg-gray-700 dark:text-white" />
                                </div>
                                <div>
                                    <label class="block text-xs font-semibold text-gray-700 dark:text-gray-200">Unidad</label>
                                    <input v-model="medicionFinal.unit" type="text" maxlength="30" placeholder="dBm, Mbps…"
                                        class="mt-1 w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm text-gray-800 dark:border-gray-600 dark:bg-gray-700 dark:text-white" />
                                </div>
                                <div class="sm:col-span-4">
                                    <label class="block text-xs font-semibold text-gray-700 dark:text-gray-200">Fuente <span class="text-red-500">*</span></label>
                                    <input v-model="medicionFinal.source" type="text" maxlength="60"
                                        class="mt-1 w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm text-gray-800 dark:border-gray-600 dark:bg-gray-700 dark:text-white" />
                                </div>
                            </div>

                            <div v-else class="space-y-2">
                                <select v-model="exencionPruebaFinal.reason"
                                    class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm text-gray-800 dark:border-gray-600 dark:bg-gray-700 dark:text-white">
                                    <option :value="null">— Razón —</option>
                                    <option v-for="r in finalTestWaiverReasons" :key="r.code" :value="r.code">{{ r.label }}</option>
                                </select>
                                <textarea v-model="exencionPruebaFinal.note" rows="2" placeholder="Por qué no fue posible (mínimo 10 caracteres)"
                                    class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm text-gray-800 dark:border-gray-600 dark:bg-gray-700 dark:text-white"></textarea>
                            </div>
                        </div>

                        <p v-if="accion.clave === 'resolve' && accionFinalDeResolver === 'propose'"
                            class="rounded-lg bg-indigo-50 p-3 text-xs text-indigo-900 dark:bg-indigo-900/20 dark:text-indigo-200">
                            Tu rol no puede cerrar<template v-if="puedeCerrarRol"> sin la causa confirmada</template>: el ticket quedará
                            <strong>en observación</strong> y lo cierra un supervisor. Escribe la observación técnica abajo.
                        </p>

                        <!-- El cierre especial deja constancia de QUÉ faltó: se
                             enseña aquí para que quien autoriza sepa qué firma. -->
                        <div
                            v-if="accion.clave === 'exception' && workflow.closureRequirements.missing.length"
                            class="rounded-lg border border-amber-300 bg-amber-50 p-3 dark:border-amber-800 dark:bg-amber-900/25"
                        >
                            <p class="text-xs font-semibold text-amber-900 dark:text-amber-200">
                                Vas a autorizar el cierre sin:
                            </p>
                            <ul class="mt-1 list-inside list-disc text-xs text-amber-800 dark:text-amber-300">
                                <li v-for="falta in workflow.closureRequirements.missing" :key="falta">{{ falta }}</li>
                            </ul>
                        </div>

                        <!-- PR F2 - regla 5 del parrafo 15: prueba final O
                             justificacion. Solo aparece cuando de verdad falta,
                             y solo en propuesta y cierre ordinario: el cierre
                             excepcional ya documenta el requisito incumplido por
                             otra via. -->
                        <div
                            v-if="pideJustificacionDePruebaFinal"
                            class="space-y-3 rounded-lg border border-amber-300 bg-amber-50 p-3 dark:border-amber-800 dark:bg-amber-900/25"
                        >
                            <p class="text-xs text-amber-900 dark:text-amber-200">
                                Este ticket no tiene medición final. Indica por qué no fue posible tomarla.
                            </p>

                            <div>
                                <label class="block text-xs font-semibold text-gray-700 dark:text-gray-200">
                                    Razón <span class="text-red-500">*</span>
                                </label>
                                <select
                                    v-model="exencionPruebaFinal.reason"
                                    class="mt-1 w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm text-gray-800 focus:outline-none focus:ring-2 focus:ring-blue-500 dark:border-gray-600 dark:bg-gray-700 dark:text-white"
                                >
                                    <option :value="null">— Seleccionar —</option>
                                    <option v-for="r in finalTestWaiverReasons" :key="r.code" :value="r.code">
                                        {{ r.label }}
                                    </option>
                                </select>
                            </div>

                            <div>
                                <label class="block text-xs font-semibold text-gray-700 dark:text-gray-200">
                                    Justificación <span class="text-red-500">*</span>
                                </label>
                                <textarea
                                    v-model="exencionPruebaFinal.note"
                                    rows="2"
                                    placeholder="Entre 10 y 500 caracteres"
                                    class="mt-1 w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm text-gray-800 focus:outline-none focus:ring-2 focus:ring-blue-500 dark:border-gray-600 dark:bg-gray-700 dark:text-white"
                                ></textarea>
                            </div>
                        </div>

                        <div>
                            <label class="block text-sm font-semibold text-gray-700 dark:text-gray-200">
                                {{ accion.etiquetaMotivo }}
                                <span v-if="accion.motivoObligatorio" class="text-red-500">*</span>
                            </label>
                            <textarea
                                v-model="motivoAccion"
                                rows="3"
                                maxlength="500"
                                :placeholder="accion.placeholder"
                                class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm dark:border-gray-600 dark:bg-gray-900 dark:text-gray-100"
                            ></textarea>
                            <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                                {{ motivoAccion.length }}/500
                                <template v-if="accion.motivoObligatorio"> · mínimo 10 caracteres</template>
                                · queda en el historial con tu nombre.
                            </p>
                        </div>

                        <p v-if="faltaParaResolver" class="text-xs font-medium text-amber-700 dark:text-amber-300" data-testid="resolve-missing">
                            {{ faltaParaResolver }}
                        </p>
                    </div>

                    <div class="flex justify-end gap-2 border-t border-gray-100 bg-gray-50 p-4 dark:border-gray-700 dark:bg-gray-900/40">
                        <button
                            @click="cerrarAccion"
                            class="rounded-lg px-4 py-2 text-sm text-gray-600 transition hover:bg-gray-200 dark:text-gray-300 dark:hover:bg-gray-700"
                        >
                            Cancelar
                        </button>
                        <button
                            :disabled="!accionLista || ejecutandoAccion"
                            @click="ejecutarAccion"
                            class="rounded-lg px-4 py-2 text-sm font-semibold text-white transition disabled:cursor-not-allowed disabled:opacity-40"
                            :class="accion.boton"
                        >
                            {{ ejecutandoAccion ? 'Procesando…' : textoDelBoton }}
                        </button>
                    </div>
                </div>
            </div>
        </Teleport>
</template>

<script setup>
import { ref, onMounted, computed, nextTick, watch } from 'vue'
import { useRouter, useRoute } from 'vue-router'
import api from '../services/api'
import { useAuthStore } from '../stores/auth'
import NotificationToast from '../components/NotificationToast.vue'
import TicketInterventions from '../components/TicketInterventions.vue'
import TicketMeasurements from '../components/TicketMeasurements.vue'
import TicketSubjectField from '../components/TicketSubjectField.vue'
import TicketDiagnosisFields from '../components/TicketDiagnosisFields.vue'
import { useTicketCatalogs } from '@/composables/useTicketCatalogs'
import ticketEquipmentApi from '@/services/api/ticket-equipment'
import SerialDevicePicker from '../components/SerialDevicePicker.vue'
import SearchableSelect from '../components/SearchableSelect.vue'
import ChargeInstallmentsFields from '../components/ChargeInstallmentsFields.vue'
import TicketCustomerCard from '../components/support/TicketCustomerCard.vue'
import TicketImpactCard from '../components/support/TicketImpactCard.vue'
import TicketLinkPicker from '../components/support/TicketLinkPicker.vue'
import TicketRelationsCard from '../components/support/TicketRelationsCard.vue'
import { groupBadgeClass, groupDotClass, massIncidentBadgeClass, priorityBadgeClass, ageInfo, ageClass } from '@/utils/ticketStyles'
import { deviceFullLabel, deviceIdsText, deviceModelText } from '@/utils/deviceLabels'
import { fmtQty, keepKeyAfterError, materialDecimals, newRequestKey, quantityError, quantityStep } from '@/utils/materialQuantity'

// R2: las ETIQUETAS vienen del catálogo; los COLORES se quedan abajo porque
// se deciden por código —que es estable— y son presentación.
const {
    statuses,
    cargar: cargarCatalogos,
    statusLabel, statusGroup, priorityLabel, categoryLabel,
    // PR F2 - lista CERRADA de razones para cerrar sin medicion final (§ 13).
    finalTestWaiverReasons,
    // § 133 - sugerencias para la medición final dentro de «Resolver y cerrar».
    measurementSuggestions,
} = useTicketCatalogs()

const router = useRouter()
const route = useRoute()
const ticketId = route.params.id

const authStore = useAuthStore()
// PR B · `canEdit` gobierna el botón «Editar» y las acciones de la bitácora,
// que son capacidades distintas: editar el ticket y anotar en él.
const canEdit = computed(() => authStore.hasPermission('ticket_edit'))
const canNote = computed(() => authStore.hasPermission('ticket_note'))
const canViewHistory = computed(() => authStore.hasPermission('ticket_view_history'))
const canAttach = computed(() => authStore.hasPermission('ticket_attach'))
// PR F1 - registrar intervenciones tecnicas (seccion 14).
const canIntervene = computed(() => authStore.hasPermission('ticket_intervene'))
// Cobros de la visita: permiso propio desde 2026-11-26 (antes colgaban de
// `ticket_edit` en pantalla y del código de rol en la API, P-45).
const canCharge = computed(() => authStore.hasPermission('ticket_charge'))

// Personal del tenant para los desplegables de tecnico y acompanante. El
// backend valida ademas que el id pertenezca al tenant: esta lista es comodidad
// de la interfaz, nunca la autorizacion.
const staffList = ref([])
const interventionsRef = ref(null)
const measurementsRef = ref(null)

// Visitas del ticket, para que una medicion pueda colgar de una. Se llenan desde
// el componente de intervenciones al cargar; si aun no hay, el desplegable sale
// vacio y la medicion se guarda sin intervencion, que es un caso valido.
const interventionsForSelect = ref([])

/**
 * Una medicion nueva puede cambiar si el ticket ya se puede cerrar: la regla 5
 * del parrafo 15 exige prueba final o justificacion. Por eso se recalcula el
 * workflow, no solo se repinta la lista.
 */
// PR F2 - lo que se manda al cerrar cuando no hubo medicion final.
const exencionPruebaFinal = ref({ reason: null, note: '' })

const alCambiarMedicion = async () => {
    await cargarWorkflow()
}

const loadStaff = async () => {
    try {
        // `/support/staff-options` y no `/staff`: este exige `view_staff`, que
        // un técnico no tiene, y la lista le llegaba vacía sin aviso. Como el
        // técnico es obligatorio, tampoco podía registrar la intervención
        // (reporte del 2026-11-20). Aquí NO se filtra por `can_intervene`: en
        // la visita puede figurar cualquiera del personal.
        const { data } = await api.support.getStaffOptions()
        staffList.value = data.data || []
    } catch (e) {
        // Sin lista, los desplegables quedan vacios pero el resto de la pantalla
        // sigue funcionando. No se rompe el detalle del ticket por esto.
        staffList.value = []
    }
}
// PR C · Archivar y restaurar. CNO los aprobó para «Administradores y
// Propietarios»; en ISPWatch «Propietario» no existe como rol, así que la
// migración los concede a `code = 'admin'` y el superadministrador pasa por su
// propio bypass. Ver DISENO_PERMISOS_Y_ARCHIVADO.md §0 (supuesto S-1).
const canArchive = computed(() => authStore.hasPermission('ticket_archive'))
const canRestore = computed(() => authStore.hasPermission('ticket_restore'))

// Si un rol conserva el `view_support` antiguo pero le faltan los granulares
// —backfill no ejecutado, o un rol creado a mano después— la pantalla NO eleva
// el privilegio: oculta la acción y deja constancia en consola para que el
// operador pueda reportarlo. Ver DISENO_PERMISOS_Y_ARCHIVADO.md §6bis.
if (authStore.hasPermission('view_support') && !authStore.hasPermission('ticket_view')) {
    console.warn(
        '[permisos] Este rol tiene `view_support` pero no `ticket_view`. ' +
        'Las acciones de ticket se ocultan por seguridad. ' +
        'Falta ejecutar la migración de transición de permisos (PR B).'
    )
}

const ticket = ref({})

// ── Diagnóstico técnico (PR #2) ──
//
// El backend ya envía código Y etiqueta en `diagnosis`, así que esta pantalla no
// necesita el catálogo: para MOSTRAR basta lo que trae el ticket. Sólo la
// pantalla de edición carga los catálogos, porque es la única que ofrece a elegir.
const camposDeDiagnostico = computed(() => {
    const d = ticket.value.diagnosis ?? {}

    return [
        { clave: 'symptom', etiqueta: 'Síntoma reportado', valor: d.symptom },
        { clave: 'suspected_cause', etiqueta: 'Causa sospechada', valor: d.suspected_cause },
        { clave: 'confirmed_cause', etiqueta: 'Causa confirmada', valor: d.confirmed_cause },
        { clave: 'solution', etiqueta: 'Acción realizada', valor: d.solution },
        { clave: 'result', etiqueta: 'Resultado del cierre', valor: d.result },
    ]
})

/**
 * Nombre del cliente del ticket, resistente a que se haya dado de baja.
 *
 * `support_ticket.user_id` es `SET NULL` desde 2024: el ticket sobrevive a la
 * baja del cliente, pero hasta ahora la ficha quedaba en blanco sin explicar
 * por qué. No hay nombre congelado para el cliente —el snapshot del H-6 cubre
 * autores de notas y adjuntos—, así que se dice lo que se sabe.
 */
const nombreDelCliente = computed(() => {
    const u = ticket.value.user
    if (!u) return 'Cliente eliminado'

    const nombre = `${u.user_name || ''} ${u.user_lastname || ''}`.trim()
    return nombre || u.email || 'Cliente sin nombre'
})

const tieneDiagnostico = computed(
    () => camposDeDiagnostico.value.some((campo) => campo.valor),
)

const loading = ref(true)
const selectedFiles = ref([])
const updating = ref(false)
const fileInput = ref(null)
const toast = ref(null)

// ── Cargos del Ticket ──
const ticketCharges = ref([])
const loadingCharges = ref(false)
const showChargeForm = ref(false)
const submittingCharge = ref(false)

const unitOptions = ['Unidad', 'Metros', 'Horas', 'Kit', 'Servicio', 'Kg']
const defaultChargeItem = () => ({ description: '', quantity: 1, unit: 'Unidad', unit_price: 0 })

// "12 Metros", "1 Servicio", "3" (sin unidad).
const formatQuantity = (item) => {
    const qty = item.quantity || 0
    const unit = (item.unit || '').trim()
    return unit ? `${qty} ${unit}` : `${qty}`
}

const cuotasPorDefecto = () => ({ count: 3, mode: 'monthly', first_due_date: '' })

const chargeForm = ref({
    items: [defaultChargeItem()],
    due_date: '',
    notes: '',
    en_cuotas: false,
    cuotas: cuotasPorDefecto(),
})

// ── Cuotas de un cargo ya generado ─────────────────────────────────────
// Mismas reglas que la cartera de la instalación (las aplica el servidor):
// lo ya cobrado queda fijo y no se cambia el modo de un plan con cuotas cobradas.
const editandoCuotas = ref(null)
const cuotasEdit = ref(cuotasPorDefecto())
const guardandoCuotas = ref(false)

const puedeCambiarCuotas = (c) => !ticket.value?.no_charge && !['void', 'cancelled'].includes(c.status)
    && (c.installments || Number(c.balance_due) > 0)
const modoBloqueado = (c) => (c.installments?.items?.some(i => i.locked) ? c.installments.mode : null)
// Lo que el plan reparte: lo que el cargo debe más lo que ya está en cuotas.
const totalAFinanciar = (c) => Math.round((Number(c.balance_due) + Number(c.installments?.financed || 0)) * 100) / 100

const abrirCuotas = (c) => {
    const plan = c.installments
    const primera = plan?.items?.find(i => i.due_date)?.due_date || ''
    cuotasEdit.value = plan
        ? { count: plan.count, mode: plan.mode, first_due_date: primera }
        : cuotasPorDefecto()
    editandoCuotas.value = c.id
}

const guardarCuotas = async (c, quitar = false) => {
    guardandoCuotas.value = true
    try {
        const { data } = await api.support.updateChargeInstallments(ticketId, c.id, quitar
            ? { installments_count: 0 }
            : {
                installments_count: cuotasEdit.value.count,
                installments_mode: cuotasEdit.value.mode,
                installments_first_due_date: cuotasEdit.value.mode === 'separate' ? (cuotasEdit.value.first_due_date || null) : null,
            })
        toast.value?.success('Listo', data.message)
        editandoCuotas.value = null
        await loadCharges()
    } catch (e) {
        const errores = e.response?.data?.errors
        toast.value?.error('No se guardó', (errores && Object.values(errores)[0]?.[0]) || e.response?.data?.message || 'No se pudo cambiar el acuerdo de pago.')
    } finally {
        guardandoCuotas.value = false
    }
}

const addChargeItem = () => chargeForm.value.items.push(defaultChargeItem())
const removeChargeItem = (i) => chargeForm.value.items.splice(i, 1)

const chargeTotal = computed(() =>
    chargeForm.value.items.reduce((sum, i) => sum + (i.quantity || 0) * (i.unit_price || 0), 0)
)

const isChargeFormValid = computed(() =>
    chargeForm.value.items.every(i => i.description.trim() && i.quantity > 0 && i.unit_price >= 0)
)

const cancelCharge = () => {
    showChargeForm.value = false
    chargeForm.value = { items: [defaultChargeItem()], due_date: '', notes: '', en_cuotas: false, cuotas: cuotasPorDefecto() }
}

const loadCharges = async () => {
    if (!canCharge.value) return
    try {
        loadingCharges.value = true
        const res = await api.support.getCharges(ticketId)
        ticketCharges.value = res.data
    } catch (e) {
        console.error('Error cargando cargos:', e)
    } finally {
        loadingCharges.value = false
    }
}

const submitCharge = async () => {
    if (!isChargeFormValid.value) return
    try {
        submittingCharge.value = true
        const payload = {
            items: chargeForm.value.items.map(i => ({
                description: i.description,
                quantity: i.quantity,
                unit: (i.unit || '').trim() || undefined,
                unit_price: i.unit_price,
            })),
            due_date: chargeForm.value.due_date || undefined,
            notes: chargeForm.value.notes || undefined,
            ...(chargeForm.value.en_cuotas ? {
                installments_count: chargeForm.value.cuotas.count,
                installments_mode: chargeForm.value.cuotas.mode,
                installments_first_due_date: chargeForm.value.cuotas.mode === 'separate'
                    ? (chargeForm.value.cuotas.first_due_date || undefined) : undefined,
            } : {}),
        }
        const res = await api.support.generateCharge(ticketId, payload)
        toast.value?.success('Cargo generado', res.data.message || 'El cargo fue creado correctamente.')
        cancelCharge()
        loadCharges()
    } catch (e) {
        const msg = e.response?.data?.message || 'No se pudo generar el cargo.'
        toast.value?.error('Error', msg)
    } finally {
        submittingCharge.value = false
    }
}

// ── Equipos y materiales de la visita ────────────────────────────────────
//
// Lo que se puede mover lo decide el SERVIDOR en /equipment/available: lo que
// tiene encima quien opera, lo del técnico asignado al ticket, y las bodegas
// sólo si administra inventario. Aquí no se filtra nada — pintar una lista más
// larga que la que el backend acepta sólo sirve para que el usuario elija algo
// que le va a ser rechazado.
const equipmentItems = ref([])
const availableDevices = ref([])
const availableMaterials = ref([])
const installedDevices = ref([])
const equipmentSources = ref([])
// Destinos de un retiro = los custodios + la baja. Va aparte de `sources`
// porque la chatarra no es un sitio del que se pueda TOMAR nada.
const returnTargets = ref([])
const equipmentLoaded = ref(false)
const equipmentBusy = ref(false)

// Filtro de modelo del selector de unidades con serial.
const serialModelFilter = ref(null)
const returnPick = ref(null)
const returnTarget = ref(null)
const materialPick = ref(null)
const materialQty = ref(1)

// Ver la hoja va con ver el ticket; moverla exige `ticket_edit` y lo vuelve a
// comprobar el servidor. Se muestra en solo lectura a quien no puede editar
// porque saber qué equipo se le dejó al cliente es parte de leer el expediente.
// PR F3 - permiso propio, y el MISMO para ver y para mover. El backend exige
// `ticket_equipment` a secas en las cuatro rutas: si la pantalla se abriera con
// `view_support` mostraria una seccion que la API va a rechazar.
const puedeEquipos = computed(() => authStore.hasPermission('ticket_equipment'))

// Las lineas revertidas se VEN pero no suman: siguen en la hoja porque el
// expediente tiene que contar que aquel aparato se movio, y no cuentan porque
// el movimiento ya se deshizo.
const equipmentTotal = computed(() =>
    equipmentItems.value.reduce(
        (sum, it) => sum + ((it.is_return || it.is_reversed) ? 0 : (Number(it.unit_price) || 0) * (Number(it.quantity) || 0)),
        0,
    )
)

// Sólo las entregas se pueden cobrar. Un retiro es algo que el cliente
// devolvió; ofrecerlo en el cargo sería invitar a facturárselo.
// Una entrega deshecha ya no se cobra: el equipo volvio al inventario.
const lineaCobrable = (it) => !it.is_return && !it.is_reversed
const cobrables = computed(() => equipmentItems.value.filter(lineaCobrable))

// Lineas que ya estan en el formulario de cargo ABIERTO: no se ofrecen dos
// veces en el mismo cargo. Entre cargos distintos no hay enlace todavia
// (P-70): la marca vive solo mientras el formulario esta abierto.
const lineasEnElCargo = computed(() => new Set(
    chargeForm.value.items.filter(i => i.source_line_id).map(i => i.source_line_id)
))
const cobrablesDisponibles = computed(() => cobrables.value.filter(it => !lineasEnElCargo.value.has(it.id)))

// Cobrar no depende del estado del ticket: un ticket cerrado se sigue
// cobrando. Lo gobiernan los permisos de siempre de Cargos.
const puedeCobrarLineas = computed(() => canCharge.value && !ticket.value?.no_charge)

// Ticket cerrado o archivado: la hoja se lee pero no se mueve. Lo dice el
// servidor en /equipment/available; `workflow.isTerminal` cubre el rato en
// que esa respuesta todavía no llegó.
const equipmentLock = ref({ is_locked: false, reason: null, message: null })
const materialsStatus = ref({ code: 'ok', message: null })
const equipmentLocked = computed(() =>
    equipmentLock.value.is_locked || !!ticket.value?.archived_at || !!workflow.value?.isTerminal
)

// La baja pinta el botón en rojo y avisa: no es un destino más, es sacar el
// equipo del inventario para siempre.
const vaADarDeBaja = computed(() => (returnTarget.value || '').startsWith('scrap:'))

const materialLabel = (m) => {
    const nombre = `${m.brand ?? ''} ${m.model ?? ''}`.trim() || 'Material'
    return `${nombre} — ${fmtQty(m.quantity)}${m.unit ? ' ' + m.unit : ''} en ${m.source_label}`
}

// El desplegable con buscador trabaja con claves, no con objetos: el mismo
// material puede venir de dos custodios (mis equipos y la bodega), así que la
// clave lleva los tres datos. `materialPick` sigue siendo la fila elegida.
const materialOptionKey = (m) => `${m.stock_id}:${m.source_type}:${m.source_id ?? ''}`
const materialOptions = computed(() => availableMaterials.value.map(m => ({ ...m, key: materialOptionKey(m) })))
const materialPickKey = computed({
    get: () => (materialPick.value ? materialOptionKey(materialPick.value) : null),
    set: (key) => {
        materialPick.value = key ? (availableMaterials.value.find(m => materialOptionKey(m) === key) ?? null) : null
    },
})

// Destinos del retiro con la misma clave «tipo:id» que ya usaba retireDevice.
const returnTargetOptions = computed(() => returnTargets.value.map(s => ({ ...s, key: `${s.type}:${s.id ?? ''}` })))

// Clave del intento de registro: el reintento sin respuesta (doble clic, red
// caída) reenvía la misma y el servidor no descuenta dos veces. Cambiar el
// material o la cantidad ya es otro registro.
const materialKey = ref(null)
const deviceKeys = new Map()
const materialQtyError = computed(() => materialPick.value ? quantityError(materialPick.value, materialQty.value) : '')
watch([materialPick, materialQty], () => { materialKey.value = null })

const loadEquipment = async () => {
    if (!puedeEquipos.value) return
    try {
        const { data } = await ticketEquipmentApi.list(ticketId)
        equipmentItems.value = Array.isArray(data) ? data : []
    } catch (e) {
        // No bloquea el expediente: sin permiso, la hoja se ve sin equipos.
        console.error('Error cargando equipos del ticket:', e)
    }
}

const loadAvailableEquipment = async () => {
    // El mismo permiso que el servidor exige en /equipment/available. Antes
    // se pedía `ticket_edit`, y el técnico de campo —que mueve equipos con
    // `ticket_equipment` pero sin `ticket_edit`— veía la sección sin nada que
    // agregar y sin saber por qué.
    if (!puedeEquipos.value) return
    try {
        const { data } = await ticketEquipmentApi.available(ticketId)
        availableDevices.value   = data?.devices   ?? []
        availableMaterials.value = data?.materials ?? []
        materialsStatus.value    = data?.materials_status ?? { code: 'ok', message: null }
        equipmentLock.value      = data?.locked ?? { is_locked: false, reason: null, message: null }
        installedDevices.value   = data?.installed ?? []
        equipmentSources.value   = data?.sources   ?? []
        returnTargets.value      = data?.return_targets ?? data?.sources ?? []

        // Destino por defecto del retiro: quien está operando. Es lo que pasa
        // de verdad — el técnico se lleva el equipo en la mano— y evita que
        // alguien lo mande a una bodega a la que el aparato nunca llegó.
        if (!returnTarget.value && returnTargets.value.length) {
            const yo = returnTargets.value[0]
            returnTarget.value = `${yo.type}:${yo.id ?? ''}`
        }

        equipmentLoaded.value = true
    } catch (e) {
        console.error('Error cargando inventario disponible:', e)
    }
}

/** Respuesta común a toda alta: refresca la hoja y lo que queda disponible. */
const aplicarRespuestaEquipo = async (data, titulo) => {
    equipmentItems.value = data.equipment ?? equipmentItems.value
    await loadAvailableEquipment()
    // Los avisos del ledger son gastos que no se pudieron registrar. Callarlos
    // dejaría el balance descuadrado sin que nadie se entere.
    const avisos = data.avisos ?? []
    if (avisos.length) toast.value?.info('Revisa el inventario', avisos.join(' '))
    else toast.value?.success(titulo, data.message)
}

const errorDeEquipo = (e, porDefecto) => {
    const errores = e.response?.data?.errors
    const detalle = errores ? Object.values(errores)[0]?.[0] : e.response?.data?.message
    toast.value?.error('Error', detalle || porDefecto)
}

/** Entrega la unidad elegida en el selector (su botón «Entregar»). */
const addDevice = async (device) => {
    const id = device?.id
    if (!id) return

    if (!deviceKeys.has(id)) deviceKeys.set(id, newRequestKey())

    equipmentBusy.value = true
    try {
        const { data } = await ticketEquipmentApi.add(ticketId, { device_id: id, client_request_id: deviceKeys.get(id) })
        deviceKeys.delete(id)
        await aplicarRespuestaEquipo(data, 'Equipo entregado')
        cargarHistorial(1)
    } catch (e) {
        if (!keepKeyAfterError(e)) deviceKeys.delete(id)
        errorDeEquipo(e, 'No se pudo cargar el equipo.')
    } finally {
        equipmentBusy.value = false
    }
}

const retireDevice = async () => {
    if (!returnPick.value || !returnTarget.value) return

    const [tipo, id] = returnTarget.value.split(':')

    equipmentBusy.value = true
    try {
        const { data } = await ticketEquipmentApi.add(ticketId, {
            direction: 'in',
            device_id: returnPick.value,
            source_type: tipo,
            source_id: id === '' ? null : Number(id),
        })
        returnPick.value = null
        await aplicarRespuestaEquipo(data, 'Equipo retirado')
        cargarHistorial(1)
    } catch (e) {
        errorDeEquipo(e, 'No se pudo retirar el equipo.')
    } finally {
        equipmentBusy.value = false
    }
}

const addMaterial = async () => {
    const m = materialPick.value
    if (!m) return
    const error = quantityError(m, materialQty.value)
    if (error) {
        toast.value?.error('Cantidad inválida', error)
        return
    }
    if (!materialKey.value) materialKey.value = newRequestKey()

    equipmentBusy.value = true
    try {
        const { data } = await ticketEquipmentApi.add(ticketId, {
            stock_id: m.stock_id,
            quantity: Number(materialQty.value),
            source_type: m.source_type,
            source_id: m.source_id,
            client_request_id: materialKey.value,
        })
        materialPick.value = null
        materialQty.value = 1
        materialKey.value = null
        await aplicarRespuestaEquipo(data, 'Material cargado')
        cargarHistorial(1)
    } catch (e) {
        if (!keepKeyAfterError(e)) materialKey.value = null
        errorDeEquipo(e, 'No se pudo cargar el material.')
    } finally {
        equipmentBusy.value = false
    }
}

/**
 * Deshace una linea. NO la borra: el backend la marca como revertida y la deja
 * en la hoja. Por eso pide motivo, igual que reabrir una intervencion: una
 * correccion sin motivo se puede constatar, pero no auditar.
 */
const removeEquipment = async (item) => {
    const motivo = (window.prompt(
        item.is_return
            ? 'Motivo para deshacer este retiro (minimo 10 caracteres):'
            : 'Motivo para deshacer esta entrega (minimo 10 caracteres):',
    ) || '').trim()

    if (!motivo) return

    if (motivo.length < 10) {
        toast.value?.error('Falta el motivo', 'El motivo debe tener al menos 10 caracteres.')
        return
    }

    equipmentBusy.value = true
    try {
        const { data } = await ticketEquipmentApi.remove(ticketId, item.id, motivo)
        equipmentItems.value = data.equipment ?? []
        await loadAvailableEquipment()
        toast.value?.success('Listo', data.message)
        cargarHistorial(1)
    } catch (e) {
        errorDeEquipo(e, 'No se pudo deshacer la línea.')
    } finally {
        equipmentBusy.value = false
    }
}

/**
 * Trae al formulario de cargo un equipo ya entregado.
 *
 * NO cobra nada por sí mismo: copia la descripción y el precio congelado de la
 * línea para que nadie los vuelva a teclear —y los teclee mal—. La decisión de
 * facturarlo sigue siendo de quien pulsa «Generar Cargo».
 */
const chargePick = ref(null)
const chargesCard = ref(null)

const agregarLineaAlCargo = (item) => {
    const linea = {
        description: item.label,
        quantity: item.is_device ? 1 : Number(item.quantity) || 1,
        unit: item.is_device ? 'Unidad' : (item.unit || 'Unidad'),
        unit_price: item.unit_price != null ? Number(item.unit_price) : 0,
        // Solo para no ofrecerla dos veces en este formulario. No viaja al
        // servidor: submitCharge arma el payload campo por campo.
        source_line_id: item.id,
    }

    // La primera fila nace vacía; se reemplaza en vez de dejar un ítem en
    // blanco que impediría enviar el formulario.
    const primera = chargeForm.value.items[0]
    if (chargeForm.value.items.length === 1 && !primera.description.trim() && !primera.unit_price) {
        chargeForm.value.items.splice(0, 1, linea)
    } else {
        chargeForm.value.items.push(linea)
    }
}

const addChargeFromEquipment = () => {
    const item = cobrablesDisponibles.value.find(x => x.id === chargePick.value)
    chargePick.value = null
    if (!item) return
    agregarLineaAlCargo(item)
}

/** «Cobrar» en la línea: abre el cargo con la línea ya cargada. No descuenta. */
const cobrarLinea = async (item) => {
    if (!puedeCobrarLineas.value || lineasEnElCargo.value.has(item.id)) return
    showChargeForm.value = true
    agregarLineaAlCargo(item)
    // Los cobros viven en su pestaña (§ 133): se abre antes de bajar a ella.
    pestanaDetalle.value = 'cobros'
    await nextTick()
    chargesCard.value?.scrollIntoView({ behavior: 'smooth', block: 'start' })
}

const formatCurrency = (val) => {
    const n = parseFloat(val) || 0
    return new Intl.NumberFormat('es-CO', { style: 'currency', currency: 'COP', maximumFractionDigits: 0 }).format(n)
}

const chargeStatusClass = (status) => {
    const map = {
        paid: 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-400',
        pending: 'bg-amber-100 text-amber-700 dark:bg-amber-900/30 dark:text-amber-400',
        overdue: 'bg-rose-100 text-rose-700 dark:bg-rose-900/30 dark:text-rose-400',
        issued: 'bg-blue-100 text-blue-700 dark:bg-blue-900/30 dark:text-blue-400',
    }
    return map[status] || 'bg-gray-100 text-gray-600 dark:bg-gray-700 dark:text-gray-300'
}

const chargeStatusLabel = (status) => {
    const map = { paid: 'Pagado', pending: 'Pendiente', overdue: 'Vencido', issued: 'Emitido', cancelled: 'Cancelado' }
    return map[status] || status
}

// Bitácora de Trabajo state
const showNoteForm = ref(false)
const noteContent = ref('')
const savingNote = ref(false)
const editingNoteId = ref(null)

// Se eliminó `currentUserId`, que leía la sesión del almacenamiento del
// navegador a mano. Dos motivos: la sesión vive en `sessionStorage` cuando no se
// marca «recordarme» —así que el valor era casi siempre el `1` por defecto— y,
// sobre todo, la identidad del autor no es cosa del cliente. Si alguna pantalla
// necesita el usuario en curso, el sitio es `useAuthStore()`, que ya consulta
// los dos almacenamientos.

const editNote = (note) => {
    editingNoteId.value = note.id
    noteContent.value = note.message
    showNoteForm.value = true
}

const cancelNote = () => {
    showNoteForm.value = false
    noteContent.value = ''
    editingNoteId.value = null
}

const saveNote = async () => {
    if (!noteContent.value.trim()) return
    
    try {
        savingNote.value = true
        if (editingNoteId.value) {
            await api.support.updateMessage(editingNoteId.value, noteContent.value)
            toast.value?.success('Nota actualizada', 'La nota se ha actualizado correctamente.')
        } else {
            // `is_internal: true` — son notas de bitácora interna.
            //
            // Ya NO se manda el autor. Antes iba `currentUserId`, leído de
            // `localStorage.userData`, que sólo existe si se marcó «recordarme»;
            // en cualquier otra sesión caía al literal 1, un usuario que no
            // existe, y el backend respondía 422. El autor lo pone el servidor a
            // partir de la sesión, que además evita firmar notas en nombre ajeno.
            await api.support.addMessage(ticketId, noteContent.value, true)
            toast.value?.success('Nota guardada', 'La nota ha sido agregada a la bitácora.')
        }

        cancelNote()
        loadTicket() // Refresh ticket to see new messages
    } catch (err) {
        console.error('Error al guardar nota:', err)

        // Se muestra el mensaje que devuelve el backend en vez de un texto
        // genérico: si la nota se rechaza por vacía o por larga, quien la
        // escribe necesita saber cuál de las dos cosas pasó.
        const validacion = err.response?.data?.errors?.message?.[0]
        const detalle = validacion
            || err.response?.data?.message
            || 'No se pudo guardar la nota en la bitácora.'

        toast.value?.error('Error', detalle)
    } finally {
        savingNote.value = false
    }
}

const deleteNote = async (id) => {
    if (!confirm('¿Estás seguro de eliminar esta nota?')) return
    
    try {
        await api.support.deleteMessage(id)
        toast.value?.success('Nota eliminada', 'La nota ha sido eliminada de la bitácora.')
        loadTicket()
    } catch (err) {
        console.error('Error al eliminar nota:', err)
        toast.value?.error('Error', 'No se pudo eliminar la nota.')
    }
}

const loadTicket = async () => {
    try {
        loading.value = true
        const response = await api.support.getOne(ticketId)
        ticket.value = response.data
    } catch (err) {
        console.error('Error al cargar ticket:', err)
        toast.value?.error('Error', 'Error al cargar los detalles del ticket.')
        router.push('/support')
    } finally {
        loading.value = false
    }
}

const lightboxImage = ref(null)
const lightboxDownload = ref(null)
const lightboxError = ref(false)

const isImage = (filename) => {
    if (!filename) return false
    const ext = filename.split('.').pop().toLowerCase()
    return ['jpg', 'jpeg', 'png', 'gif', 'webp'].includes(ext)
}

/**
 * Recibe el adjunto entero, no sólo una URL.
 *
 * Ver y descargar son ahora dos endpoints distintos: el primero responde
 * `inline` para que el <img> lo pinte, el segundo `attachment`. Con una sola
 * URL no se puede tener las dos cosas.
 */
const openImage = (attachment) => {
    lightboxError.value = false
    lightboxImage.value = attachment.url
    lightboxDownload.value = attachment.download_url
}

const handleFileChange = (event) => {
    const files = Array.from(event.target.files)
    
    files.forEach(file => {
        if (!file.type.startsWith('image/')) return

        const reader = new FileReader()
        reader.onload = (e) => {
            selectedFiles.value.push({
                file,
                preview: e.target.result
            })
        }
        reader.readAsDataURL(file)
    })
    
    // reset input
    event.target.value = ''
}

const removeFile = (index) => {
    selectedFiles.value.splice(index, 1)
}

const updateTicket = async () => {
    try {
        updating.value = true
        
        const formData = new FormData()
        
        // `status` YA NO VIAJA AQUI. El estado se mueve por transiciones, que
        // validan de donde viene el ticket; el backend lo ignora en este PUT.
        
        // Method spoofing for files via PUT
        formData.append('_method', 'PUT') 
        
        if (selectedFiles.value.length > 0) {
            selectedFiles.value.forEach(f => {
                formData.append('attachments[]', f.file)
            })
        }
        
        await api.support.update(ticketId, formData) 
        toast.value?.success('Éxito', 'Ticket actualizado correctamente.')
        selectedFiles.value = []
        loadTicket()
    } catch (err) {
        console.error('Error al actualizar ticket:', err)
        
        if (err.response?.status === 422) {
            const validationErrors = err.response.data.errors
            const firstError = Object.values(validationErrors)[0][0]
            toast.value?.error('Error de validación', firstError)
        } else {
            toast.value?.error('Error', 'No se pudo actualizar el ticket.')
        }
    } finally {
        updating.value = false
    }
}

// Helper functions (same as Support.vue)
const getStatusBadgeClass = (status) => {
    const classes = {
        open: 'px-3 py-1 rounded-full text-xs font-semibold bg-blue-100 text-blue-800 dark:bg-blue-900/30 dark:text-blue-300',
        in_progress: 'px-3 py-1 rounded-full text-xs font-semibold bg-yellow-100 text-yellow-800 dark:bg-yellow-900/30 dark:text-yellow-300',
        resolved: 'px-3 py-1 rounded-full text-xs font-semibold bg-green-100 text-green-800 dark:bg-green-900/30 dark:text-green-300',
        closed: 'px-3 py-1 rounded-full text-xs font-semibold bg-gray-100 text-gray-800 dark:bg-gray-700 dark:text-gray-300'
    }
    return classes[status] || classes.open
}

const getStatusLabel = (status) => statusLabel(status)

const getPriorityBadgeClass = (priority) => {
    const classes = {
        low: 'px-3 py-1 rounded-full text-xs font-semibold bg-green-100 text-green-800 dark:bg-green-900/30 dark:text-green-300',
        medium: 'px-3 py-1 rounded-full text-xs font-semibold bg-yellow-100 text-yellow-800 dark:bg-yellow-900/30 dark:text-yellow-300',
        high: 'px-3 py-1 rounded-full text-xs font-semibold bg-orange-100 text-orange-800 dark:bg-orange-900/30 dark:text-orange-300',
        urgent: 'px-3 py-1 rounded-full text-xs font-semibold bg-red-100 text-red-800 dark:bg-red-900/30 dark:text-red-300'
    }
    return classes[priority] || classes.medium
}

const getPriorityLabel = (priority) => priorityLabel(priority)

const getCategoryBadgeClass = (category) => {
    const classes = {
        technical: 'px-3 py-1 rounded-full text-xs font-semibold bg-blue-100 text-blue-800 dark:bg-blue-900/30 dark:text-blue-300',
        billing: 'px-3 py-1 rounded-full text-xs font-semibold bg-green-100 text-green-800 dark:bg-green-900/30 dark:text-green-300',
        services: 'px-3 py-1 rounded-full text-xs font-semibold bg-purple-100 text-purple-800 dark:bg-purple-900/30 dark:text-purple-300',
        general: 'px-3 py-1 rounded-full text-xs font-semibold bg-gray-100 text-gray-800 dark:bg-gray-700 dark:text-gray-300'
    }
    return classes[category] || classes.general
}

const getCategoryLabel = (category) => categoryLabel(category)

const formatDate = (date) => {
    if (!date) return '-'
    // En hora de Bogotá (F1-20), no en la del navegador.
    return new Date(date).toLocaleDateString('es-ES', {
        timeZone: 'America/Bogota',
        year: 'numeric', month: 'short', day: 'numeric', hour: '2-digit', minute: '2-digit'
    })
}

// Fecha sin hora («2026-12-05»): `new Date()` la lee como medianoche UTC y en
// Colombia saldría el día anterior a las 19:00. Se arma en hora local.
const formatDay = (ymd) => {
    if (!ymd) return '-'
    const [y, m, d] = String(ymd).slice(0, 10).split('-').map(Number)
    return new Date(y, m - 1, d).toLocaleDateString('es-ES', { year: 'numeric', month: 'short', day: 'numeric' })
}

// ── Historial inalterable (PR #3 · F1-17) ──
//
// Sólo lectura. No hay acciones de editar ni de borrar aquí, y no debe haberlas:
// el requerimiento pide que la auditoría no sea editable desde la operación
// ordinaria, y el backend lanza si alguien lo intenta por código.

const historial = ref([])
const historialPagina = ref(0)
const historialHayMas = ref(false)
const historialCargando = ref(false)
const historialError = ref(false)

/**
 * Fecha en hora de Colombia, no en la del navegador.
 *
 * El servidor guarda en UTC y `formatDate` deja que cada equipo la interprete a
 * su antojo. Para una bitácora de auditoría eso es un problema: dos personas
 * mirando el mismo evento leerían horas distintas y no habría forma de
 * referirse a «las 3 de la tarde» sin ambigüedad.
 */
const formatDateBogota = (fecha) => {
    if (!fecha) return '-'
    return new Date(fecha).toLocaleString('es-CO', {
        timeZone: 'America/Bogota',
        year: 'numeric', month: 'short', day: 'numeric',
        hour: '2-digit', minute: '2-digit',
    })
}

const NOMBRE_DE_CAMPO = {
    status: 'el estado',
    priority: 'la prioridad',
    category: 'la categoría',
    staff_id: 'el técnico asignado',
    symptom: 'el síntoma',
    suspected_cause: 'la causa sospechada',
    confirmed_cause: 'la causa confirmada',
    solution: 'la acción realizada',
    result: 'el resultado',
    no_charge: 'si la visita se le cobra al cliente',
    subject: 'el asunto',
}

/** Etiqueta guardada en el evento; si no la hay, el código; si tampoco, «sin definir». */
const valorLegible = (evento, lado) => {
    const etiqueta = evento.metadata?.[`${lado}_label`]
    if (etiqueta) return etiqueta

    const valor = lado === 'old' ? evento.old_value : evento.new_value
    return valor || 'sin definir'
}

/**
 * Frase en español para un evento.
 *
 * Se prefiere la etiqueta que quedó CONGELADA en el evento sobre el catálogo
 * actual: las etiquetas son editables por diseño, y el historial tiene que
 * seguir diciendo lo que el operador vio ese día.
 */
const etiquetaDeEvento = (evento) => {
    const meta = evento.metadata || {}

    switch (evento.event_type) {
        case 'ticket_created':
            return 'Se creó el ticket'
        case 'note_added':
            return meta.is_internal ? 'Se agregó una nota interna' : 'Se agregó una nota'
        case 'attachment_added':
            // El nombre que ve el usuario, nunca la ruta del almacenamiento.
            return `Se adjuntó el archivo «${meta.file_name || 'sin nombre'}»`
        case 'charge_created':
            return meta.invoice_number
                ? `Se generó el cargo ${meta.invoice_number}`
                : 'Se generó un cargo'
        case 'equipment_delivered':
            return `Se le entregó al cliente ${meta.label || 'un equipo'}`
        case 'equipment_returned':
            return `Se le retiró al cliente ${meta.label || 'un equipo'}`
        case 'equipment_scrapped':
            return `Se le retiró al cliente ${meta.label || 'un equipo'} y se dio de baja`
        case 'equipment_reversed': {
            const que = meta.direction === 'in' ? 'el retiro' : 'la entrega'
            const por = meta.reason ? ` · «${meta.reason}»` : ''
            return `Se deshizo ${que} de ${meta.label || 'un equipo'}${por}`
        }
        // El motivo que acompaña a un cambio de estado. Sin este caso caía en
        // el genérico y se leía «Cambió el estado: sin definir → sin definir»,
        // que no dice nada: el cambio en sí ya tiene su propio evento.
        case 'transition_note':
            return meta.reason ? `Motivo del cambio de estado: «${meta.reason}»` : 'Nota del cambio de estado'
        case 'no_charge_changed': {
            const sinCobro = evento.new_value === 'sin cobro al cliente'
            const motivo = meta.reason ? ` (${meta.reason})` : ''
            return sinCobro
                ? `Se marcó la visita sin cobro al cliente${motivo}`
                : 'Se quitó la marca de sin cobro: la visita vuelve a ser cobrable'
        }
        // KAN-129 R2b · Vínculos entre tickets y afectación.
        case 'duplicate_linked':
            return `Se marcó como duplicado del #${meta.ticket_id ?? evento.new_value}${meta.subject ? ` «${meta.subject}»` : ''}`
        case 'incident_linked':
            return `Se asoció al incidente masivo #${meta.ticket_id ?? evento.new_value}${meta.subject ? ` «${meta.subject}»` : ''}`
        case 'incident_unlinked':
            return `Se soltó del incidente masivo #${meta.ticket_id ?? evento.old_value}: no era la misma falla`
        case 'restored_by_incident':
            return `Volvió el servicio con el incidente masivo #${meta.incident_id}`
        case 'affected_services_changed':
            return `Cambió los servicios afectados: ${evento.old_value || 'sin registrar'} → ${evento.new_value || 'sin registrar'}`
        default: {
            const campo = NOMBRE_DE_CAMPO[evento.field] || evento.field || 'un campo'
            return `Cambió ${campo}: ${valorLegible(evento, 'old')} → ${valorLegible(evento, 'new')}`
        }
    }
}

/** «Sistema» cuando no hubo persona: el requerimiento pide distinguir usuario de aplicación. */
const actorDe = (evento) => {
    if (!evento.actor_user_id) return 'Sistema'

    const a = evento.actor
    if (!a) return 'Usuario dado de baja'

    const nombre = `${a.user_name || ''} ${a.user_lastname || ''}`.trim()
    return nombre || a.email || 'Usuario'
}

const cargarHistorial = async (pagina = 1) => {
    try {
        historialCargando.value = true
        historialError.value = false

        const { data } = await api.support.getHistory(ticketId, pagina)

        // Página 1 reemplaza; las siguientes acumulan hacia atrás en el tiempo.
        historial.value = pagina === 1 ? data.data : [...historial.value, ...data.data]
        historialPagina.value = data.current_page
        historialHayMas.value = Boolean(data.next_page_url)
    } catch (err) {
        console.error('Error al cargar el historial:', err)
        historialError.value = true
    } finally {
        historialCargando.value = false
    }
}

// ── PR C · Archivar y restaurar el expediente ────────────────────────────
//
// Ninguna de estas comprobaciones sustituye a la del servidor: el backend
// vuelve a validar el motivo, el número tecleado, el estado del ticket y los
// cargos vivos. Lo de aquí sólo evita que el botón se pueda pulsar sin haber
// rellenado lo que hace falta.

const modalArchivar = ref(false)
const modalRestaurar = ref(false)
const enviandoArchivo = ref(false)
const enviandoRestauracion = ref(false)

const formArchivo = ref({
    reason: '',
    reason_code: '',
    acknowledge_active: false,
    confirm_ticket_id: '',
})

const formRestauracion = ref({ reason: '' })

/** Un ticket con trabajo en curso: archivarlo exige las dos barreras extra. */
const ticketActivo = computed(
    () => ticket.value.status === 'open' || ticket.value.status === 'in_progress'
)

const archivadoListo = computed(() => {
    const f = formArchivo.value

    if (f.reason.trim().length < 10) return false
    // Comparación como texto: el campo es un input y el id llega como número.
    if (String(f.confirm_ticket_id).trim() !== String(ticket.value.id)) return false
    if (ticketActivo.value && (!f.reason_code || !f.acknowledge_active)) return false

    return true
})

const abrirArchivado = () => {
    formArchivo.value = { reason: '', reason_code: '', acknowledge_active: false, confirm_ticket_id: '' }
    modalArchivar.value = true
}

const cerrarArchivado = () => {
    modalArchivar.value = false
}

const abrirRestauracion = () => {
    formRestauracion.value = { reason: '' }
    modalRestaurar.value = true
}

const cerrarRestauracion = () => {
    modalRestaurar.value = false
}

/** Primer mensaje útil de un 422, venga como `errors` o como `message`. */
const mensajeDeError = (err, porDefecto) => {
    const errores = err.response?.data?.errors
    if (errores) return Object.values(errores)[0]?.[0] ?? porDefecto

    return err.response?.data?.message ?? porDefecto
}

const archivarTicket = async () => {
    if (!archivadoListo.value || enviandoArchivo.value) return

    try {
        enviandoArchivo.value = true

        const payload = { reason: formArchivo.value.reason.trim(), confirm_ticket_id: formArchivo.value.confirm_ticket_id }

        // Sólo se mandan cuando aplican: enviarlos siempre haría que el
        // servidor validara `reason_code` en un ticket ya cerrado, donde no
        // tiene sentido pedirlo.
        if (ticketActivo.value) {
            payload.reason_code = formArchivo.value.reason_code
            payload.acknowledge_active = formArchivo.value.acknowledge_active
        }

        const { data } = await api.support.archive(ticketId, payload)

        modalArchivar.value = false
        toast.value?.success('Ticket archivado', data.message || 'El expediente se conserva y puede restaurarse.')

        // Se recarga en vez de navegar: quien archivó puede seguir viendo el
        // expediente, y el historial acaba de ganar un evento.
        await loadTicket()
        await cargarHistorial(1)
    } catch (err) {
        console.error('Error al archivar el ticket:', err)
        toast.value?.error('No se pudo archivar', mensajeDeError(err, 'No se pudo archivar el ticket.'))
    } finally {
        enviandoArchivo.value = false
    }
}

const restaurarTicket = async () => {
    if (formRestauracion.value.reason.trim().length < 10 || enviandoRestauracion.value) return

    try {
        enviandoRestauracion.value = true

        const { data } = await api.support.restore(ticketId, {
            reason: formRestauracion.value.reason.trim(),
        })

        modalRestaurar.value = false
        toast.value?.success('Ticket restaurado', data.message || 'El expediente vuelve a la operación.')

        await loadTicket()
        await cargarHistorial(1)
    } catch (err) {
        console.error('Error al restaurar el ticket:', err)
        toast.value?.error('No se pudo restaurar', mensajeDeError(err, 'No se pudo restaurar el ticket.'))
    } finally {
        enviandoRestauracion.value = false
    }
}

// ── Ciclo de vida del ticket (Solicitud Maestra §7, §15, §18) ────────────
//
// Lo que se puede hacer LO DICE EL SERVIDOR (`GET .../transitions`). Aquí no
// hay copia de la matriz de transiciones ni de los requisitos de cierre: una
// segunda copia se desincroniza el día que alguien toca la primera, y entonces
// el panel ofrece botones que la API rechaza con 422.

const workflow = ref({
    transitions: [],
    actions: { propose_closure: false, close: false, close_exception: false, reopen: false },
    closureRequirements: { missing: [], complete: true },
    // `isTerminal` y `reopenBlockedBy` los decide el servidor: la pantalla no
    // conoce ni la matriz ni los permisos efectivos, y adivinarlos fue
    // justamente lo que dejó al operador sin saber por qué no podía reabrir.
    isTerminal: false,
    statusLabel: '',
    reopenBlockedBy: null,
    reopenPermission: 'ticket_reopen',
    // Por qué no se puede cerrar y qué estados faltan (los dice el servidor).
    closeBlockedBy: null,
    closePermission: 'ticket_close',
    closePath: [],
    canWalkClosePath: false,
    // Bitácora § 133 · lo que la tarjeta «Siguiente paso» necesita.
    cargado: false,
    statusGroup: null,
    mode: 'formal',
    nextStep: null,
    checklist: [],
    requiresFinalTest: true,
})

const algunaAccion = computed(() => Object.values(workflow.value.actions).some(Boolean))

// ── Relaciones con otros tickets (KAN-129 R2b) ───────────────────────────

const relaciones = ref(null)
const esMasivo = computed(() => ticket.value.modality === 'masivo')

const cargarRelaciones = async () => {
    try {
        const { data } = await api.support.getLinks(ticketId)
        relaciones.value = data
    } catch (err) {
        // Es información de apoyo: sin ella el ticket se sigue atendiendo.
        console.error('Error al cargar las relaciones del ticket:', err)
    }
}

const alGuardarAfectacion = async () => {
    toast.value?.success('Guardado', 'La cifra de servicios afectados quedó registrada.')
    await Promise.all([cargarRelaciones(), cargarHistorial(1)])
}

const cargarWorkflow = async () => {
    // Lo que cambia el estado puede cambiar también los vínculos. Sin esperar:
    // los botones no tienen por qué aguardar a la tarjeta de al lado.
    cargarRelaciones()

    try {
        const { data } = await api.support.getTransitions(ticketId)

        workflow.value = {
            transitions: data.transitions ?? [],
            actions: data.actions ?? {},
            closureRequirements: {
                missing: data.closure_requirements?.missing ?? [],
                complete: data.closure_requirements?.complete ?? true,
            },
            isTerminal: data.is_terminal ?? false,
            statusLabel: data.status_label ?? '',
            reopenBlockedBy: data.reopen_blocked_by ?? null,
            reopenPermission: data.reopen_permission ?? 'ticket_reopen',
            closeBlockedBy: data.close_blocked_by ?? null,
            closePermission: data.close_permission ?? 'ticket_close',
            closePath: data.close_path ?? [],
            canWalkClosePath: data.can_walk_close_path ?? false,
            cargado: true,
            statusGroup: data.status_group ?? null,
            mode: data.workflow_mode ?? 'formal',
            nextStep: data.next_step ?? null,
            checklist: data.checklist ?? [],
            requiresFinalTest: data.requires_final_test ?? true,
        }
    } catch (err) {
        console.error('Error al cargar las acciones del ticket:', err)
        // Sin datos, no se ofrece nada. Es la experiencia segura: pintar
        // botones a ciegas terminaría en 422 delante del operador.
        workflow.value = {
            transitions: [], actions: {},
            closureRequirements: { missing: [], complete: true },
            isTerminal: false, statusLabel: '', reopenBlockedBy: null, reopenPermission: 'ticket_reopen',
            closeBlockedBy: null, closePermission: 'ticket_close', closePath: [], canWalkClosePath: false,
            cargado: false, statusGroup: null, mode: 'formal', nextStep: null, checklist: [], requiresFinalTest: true,
        }
    }
}

// ── Siguiente paso (bitácora § 133) ──────────────────────────────────────
//
// Un botón principal en vez de ocho iguales. Todo sale de lo que dijo el
// servidor (`next_step`, `actions`, `close_path`); aquí sólo se decide CÓMO se
// presenta. Los permisos del cliente (`hasPermission`) se usan para elegir el
// texto —«Cerrar» o «Proponer cierre»—, nunca para habilitar algo que el
// servidor no ofreció: el servidor vuelve a comprobarlo todo.

const tienePermiso = (p) => authStore.hasPermission(p)
const puedeCerrarRol = computed(() => tienePermiso('ticket_close'))
const puedeMoverRol = computed(() => tienePermiso('ticket_transition'))

/**
 * ¿Se puede resolver desde aquí en una sola ventana? Hace falta poder llegar
 * a un estado cerrable (ya estar, o poder recorrer el camino) y poder cerrar o,
 * al menos, proponer.
 */
const puedeResolver = computed(() => {
    const w = workflow.value
    if (!w.cargado || w.isTerminal || ticket.value.is_archived) return false
    if (!w.closePath.length) return !!(w.actions.close || w.actions.propose_closure)
    return w.canWalkClosePath && (puedeCerrarRol.value || puedeMoverRol.value)
})

/**
 * Lo que hará «Resolver y cerrar» al final: cerrar, si el rol puede y no falta
 * algo que sólo un supervisor puede poner (la causa confirmada, en el formal);
 * si no, proponer el cierre para que lo cierre el supervisor.
 */
const accionFinalDeResolver = computed(() => {
    if (!puedeCerrarRol.value) return 'propose'
    const formal = workflow.value.mode !== 'simple'
    const sinCausa = !revision.value.diagnostico?.confirmed_cause && !ticket.value.diagnosis?.confirmed_cause?.code
    if (formal && sinCausa && !canConfirmCause.value) return 'propose'
    return 'close'
})

const etiquetaDePaso = (paso) => {
    if (!paso) return ''
    if (workflow.value.mode === 'simple' && paso.code === 'en_intervencion') return 'Iniciar trabajo'
    return `Pasar a «${paso.label}»`
}

const botonPrincipal = computed(() => {
    const w = workflow.value
    if (!w.cargado || ticket.value.is_archived) return null

    if (w.isTerminal) {
        return w.actions.reopen
            ? { label: 'Reabrir', icono: 'ri-arrow-go-back-line', clase: 'bg-blue-600 hover:bg-blue-700', ejecutar: () => abrirAccion('reopen') }
            : null
    }

    const paso = w.nextStep
    if (paso?.kind === 'transition') {
        const destino = w.transitions.find((t) => t.code === paso.code) ?? paso
        return { label: etiquetaDePaso(paso), icono: 'md-playcircle', clase: 'bg-blue-600 hover:bg-blue-700', ejecutar: () => abrirAccion('transition', destino), esPaso: true }
    }

    if (puedeResolver.value) {
        const proponer = accionFinalDeResolver.value === 'propose'
        return {
            label: proponer ? 'Proponer cierre' : 'Cerrar ticket',
            icono: 'md-taskalt',
            clase: 'bg-emerald-600 hover:bg-emerald-700',
            ejecutar: () => abrirAccion('resolve'),
            esResolver: true,
        }
    }

    return null
})

// «Resolver y cerrar» aparte sólo cuando el principal es un paso intermedio.
const mostrarResolverAparte = computed(() => puedeResolver.value && !!botonPrincipal.value?.esPaso)

const masAcciones = computed(() => {
    const w = workflow.value
    if (!w.cargado || ticket.value.is_archived) return []

    const principal = w.nextStep?.kind === 'transition' ? w.nextStep.code : null
    const lista = []

    for (const t of w.transitions) {
        if (t.code === principal) continue
        lista.push({
            key: `t-${t.code}`,
            label: ACCION_DE_VINCULO[t.requires_link]?.titulo ?? t.label,
            grupo: t.group,
            seccion: t.requires_link ? 'Relacionar' : (t.group === 'en_espera' ? 'Poner en espera' : 'Mover a'),
            ejecutar: () => abrirAccion('transition', t),
        })
    }

    if (w.canWalkClosePath && w.closePath.length > 1) {
        const ultimo = w.closePath[w.closePath.length - 1]
        lista.push({ key: 'walk', label: `Avanzar hasta «${ultimo.label}» sin cerrar`, seccion: 'Cierre', ejecutar: () => abrirAccion('walk') })
    }
    if (w.actions.propose_closure && puedeCerrarRol.value) {
        lista.push({ key: 'propose', label: 'Proponer cierre (lo cierra un supervisor)', seccion: 'Cierre', ejecutar: () => abrirAccion('propose') })
    }
    if (w.actions.close_exception) {
        lista.push({ key: 'exception', label: 'Cierre especial (sin todos los requisitos)', seccion: 'Cierre', ejecutar: () => abrirAccion('exception') })
    }
    if (w.actions.reopen && !w.isTerminal) {
        lista.push({ key: 'reopen', label: 'Reabrir', seccion: 'Otros', ejecutar: () => abrirAccion('reopen') })
    }

    return lista
})

const masAccionesAgrupadas = computed(() => {
    const orden = ['Mover a', 'Poner en espera', 'Relacionar', 'Cierre', 'Otros']
    return orden
        .map((titulo) => ({ titulo, acciones: masAcciones.value.filter((a) => a.seccion === titulo) }))
        .filter((g) => g.acciones.length)
})

const menuAcciones = ref(false)

const textoSiguientePaso = computed(() => {
    const w = workflow.value
    if (w.isTerminal) {
        return ticket.value.closed_at ? `Cerrado el ${formatDate(ticket.value.closed_at)}.` : 'Este ticket ya no se trabaja.'
    }
    if (sigueAUnIncidente.value) {
        return `Sigue al incidente masivo #${relaciones.value.parent.id}: cuando vuelva el servicio, este ticket vuelve con él y quedará por cerrar.`
    }
    const faltan = w.checklist.filter((c) => !c.ok)
    if (w.nextStep?.kind === 'transition') {
        return w.mode === 'simple'
            ? 'Cuando alguien empiece a trabajarlo, márcalo «En proceso». Si ya está resuelto, ciérralo directamente.'
            : `Va por «${w.statusLabel}». El paso normal es «${w.nextStep.label}»; con «Resolver y cerrar» se hace todo de una vez.`
    }
    if (!faltan.length) return 'Todo listo: ya se puede cerrar.'
    return `Para cerrar falta: ${faltan.map((c) => c.label.toLowerCase()).join(', ')}.`
})

/** Tocar un requisito pendiente abre la ventana de cierre, donde se completa. */
const resolverRequisito = (item) => {
    if (item.ok) return
    if (puedeResolver.value) {
        abrirAccion('resolve')
        return
    }
    toast.value?.error('Sin permiso', 'Tu rol no puede cerrar ni proponer el cierre de este ticket.')
}

// ── Pestañas del detalle ────────────────────────────────────────────────

const pestanaDetalle = ref('resumen')

const pestanasDetalle = computed(() => [
    { key: 'resumen', label: 'Resumen' },
    { key: 'trabajo', label: 'Trabajo', count: (interventionsForSelect.value?.length || 0) + (equipmentItems.value?.filter((i) => !i.is_reversed).length || 0) },
    // Un masivo no tiene a quién cobrarle.
    ...(canCharge.value && !esMasivo.value ? [{ key: 'cobros', label: 'Cobros', count: ticketCharges.value?.length || 0 }] : []),
    { key: 'notas', label: 'Notas y archivos', count: (ticket.value.messages?.length || 0) + (ticket.value.attachments?.length || 0) },
    ...(canViewHistory.value ? [{ key: 'historial', label: 'Historial' }] : []),
])

const edadDelTicket = computed(() => ageInfo(ticket.value.created_at))

// ── Atención: técnico y prioridad desde la columna lateral ──────────────

const canAssign = computed(() => tienePermiso('ticket_assign'))
const puedeReasignar = computed(() => canAssign.value && !ticket.value.is_archived && !workflow.value.isTerminal)
const puedeCambiarPrioridad = computed(() => tienePermiso('ticket_set_priority') && !ticket.value.is_archived && !workflow.value.isTerminal)
const tecnicosAsignables = computed(() => staffList.value.filter((s) => s.can_intervene || s.id === ticket.value.staff_id))
const guardandoAtencion = ref(false)

/** Recarga sin la pantalla de carga: un cambio pequeño no debe parpadear todo. */
const refrescarTicket = async () => {
    const { data } = await api.support.getOne(ticketId)
    ticket.value = data
}

const guardarAtencion = async (cambios, exito) => {
    if (guardandoAtencion.value) return
    guardandoAtencion.value = true
    try {
        await api.support.update(ticketId, cambios)
        await refrescarTicket()
        await cargarWorkflow()
        await cargarHistorial(1)
        toast.value?.success('Guardado', exito)
    } catch (err) {
        const detalle = err.response?.data?.errors
            ? Object.values(err.response.data.errors)[0]?.[0]
            : err.response?.data?.message
        toast.value?.error('No se guardó', detalle || 'No se pudo guardar el cambio.')
    } finally {
        guardandoAtencion.value = false
    }
}

const cambiarTecnico = (id) => {
    const nuevo = id === '' || id === null ? null : Number(id)
    if (nuevo === (ticket.value.staff_id ?? null)) return
    const quien = staffList.value.find((s) => s.id === nuevo)
    guardarAtencion({ staff_id: nuevo }, nuevo ? `Asignado a ${quien ? `${quien.user_name} ${quien.user_lastname}` : 'el técnico'}.` : 'El ticket quedó sin técnico.')
}

const cambiarPrioridad = (codigo) => {
    if (codigo === ticket.value.priority) return
    guardarAtencion({ priority: codigo }, `Prioridad: ${priorityLabel(codigo) || codigo}.`)
}

// ── Medición final dentro de «Resolver y cerrar» (sólo flujo formal) ─────

const medicionFinal = ref({ modo: canIntervene.value ? 'medir' : 'exentar', test_type: '', value: '', unit: '', source: 'Técnico en sitio' })

const faltaMedicionFinal = computed(() =>
    workflow.value.requiresFinalTest
    && workflow.value.checklist.some((c) => c.key === 'prueba_final' && !c.ok),
)

const sugerenciasDeMedicion = computed(() => {
    const s = measurementSuggestions.value || {}
    return [...new Set(Object.values(s).flat().map((x) => (typeof x === 'string' ? x : x?.label)).filter(Boolean))]
})

/**
 * Lo único que cambia entre las cinco acciones.
 *
 * `motivoObligatorio` refleja lo que exige el backend, no una preferencia de la
 * pantalla: la propuesta, el cierre especial y la reapertura lo piden; la
 * transición ordinaria y el cierre normal lo aceptan opcional.
 */
const ACCIONES = {
    transition: {
        clave: 'transition',
        titulo: 'Cambiar el estado',
        descripcion: 'El ticket avanza en el flujo. Queda registrado quién lo movió y desde dónde.',
        etiquetaMotivo: 'Motivo (opcional)',
        placeholder: 'Por ejemplo: falta una ONU del modelo que pide la instalación…',
        motivoObligatorio: false,
        textoBoton: 'Mover',
        cabecera: 'bg-blue-50/60 dark:bg-gray-700/30',
        boton: 'bg-blue-600 hover:bg-blue-700',
    },
    propose: {
        clave: 'propose',
        titulo: 'Proponer el cierre',
        descripcion: 'NO cierra el ticket: lo deja en observación, a la espera de que el supervisor lo revise.',
        etiquetaMotivo: 'Observación técnica',
        placeholder: 'Qué se hizo y cómo quedó el servicio…',
        motivoObligatorio: true,
        textoBoton: 'Proponer cierre',
        cabecera: 'bg-indigo-50/60 dark:bg-gray-700/30',
        boton: 'bg-indigo-600 hover:bg-indigo-700',
    },
    close: {
        clave: 'close',
        titulo: 'Cerrar el ticket',
        descripcion: 'Cerrar significa que la causa, la acción y el resultado quedaron documentados. No borra nada del expediente.',
        etiquetaMotivo: 'Observación de cierre (opcional)',
        placeholder: 'Por ejemplo: el cliente confirma el servicio…',
        motivoObligatorio: false,
        textoBoton: 'Cerrar ticket',
        cabecera: 'bg-emerald-50/60 dark:bg-gray-700/30',
        boton: 'bg-emerald-600 hover:bg-emerald-700',
    },
    exception: {
        clave: 'exception',
        titulo: 'Cierre especial',
        descripcion: 'Autoriza cerrar sin cumplir todos los requisitos. Queda constancia de cuál faltó y de quién lo autorizó.',
        etiquetaMotivo: 'Justificación de la excepción',
        placeholder: 'Por qué se autoriza cerrar sin ese requisito…',
        motivoObligatorio: true,
        textoBoton: 'Autorizar y cerrar',
        cabecera: 'bg-amber-50/60 dark:bg-gray-700/30',
        boton: 'bg-amber-600 hover:bg-amber-700',
    },
    // Recorre el camino al cierre que dio el servidor: una transición normal
    // por paso, en orden, cada una con su evento en el historial. No salta
    // reglas: si un paso falla, se detiene ahí y lo dice.
    walk: {
        clave: 'walk',
        titulo: 'Avanzar hacia el cierre',
        descripcion: 'Mueve el ticket paso a paso por los estados que faltan. Cada paso queda en el historial con tu nombre.',
        etiquetaMotivo: 'Motivo (opcional, va en cada paso)',
        placeholder: 'Por ejemplo: visita realizada, servicio funcionando…',
        motivoObligatorio: false,
        textoBoton: 'Avanzar',
        cabecera: 'bg-emerald-50/60 dark:bg-gray-700/30',
        boton: 'bg-emerald-600 hover:bg-emerald-700',
    },
    // Bitácora § 133 · TODO en una ventana: revisar asunto y diagnóstico,
    // recorrer los estados que falten, registrar la medición final (o decir
    // por qué no se pudo) y cerrar —o proponer el cierre si el rol no cierra—.
    // Cada parte usa su endpoint de siempre y deja su evento en el historial.
    resolve: {
        clave: 'resolve',
        titulo: 'Resolver y cerrar',
        descripcion: 'Registra lo que se hizo y cierra el ticket en un solo paso. Cada parte queda en el historial con tu nombre.',
        etiquetaMotivo: 'Observación de cierre (opcional)',
        placeholder: 'Por ejemplo: el cliente confirma que ya navega…',
        motivoObligatorio: false,
        textoBoton: 'Cerrar ticket',
        cabecera: 'bg-emerald-50/60 dark:bg-gray-700/30',
        boton: 'bg-emerald-600 hover:bg-emerald-700',
    },
    reopen: {
        clave: 'reopen',
        titulo: 'Reabrir el ticket',
        descripcion: 'Vuelve al flujo de trabajo. La fecha del cierre anterior se conserva.',
        etiquetaMotivo: 'Motivo de la reapertura',
        placeholder: 'Por ejemplo: la falla reapareció en el mismo servicio…',
        motivoObligatorio: true,
        textoBoton: 'Reabrir',
        cabecera: 'bg-blue-50/60 dark:bg-gray-700/30',
        boton: 'bg-blue-600 hover:bg-blue-700',
    },
}

// KAN-129 R2b · Duplicado y asociado no son «mover a»: son relacionar con otro
// ticket. El nombre del ESTADO no sirve de botón —en el modo simple, asociar se
// leería «En proceso · falla masiva»—, así que se nombra lo que se hace.
const ACCION_DE_VINCULO = {
    duplicate_of_id: {
        titulo: 'Marcar como duplicado',
        descripcion: 'El mismo problema del mismo cliente, reportado dos veces. Este ticket se cierra como duplicado y se atiende el original.',
        placeholder: 'Por ejemplo: llamó otra vez por la misma falla…',
        textoBoton: 'Marcar como duplicado',
    },
    parent_ticket_id: {
        titulo: 'Asociar a un incidente masivo',
        descripcion: 'La falla de este cliente es parte de una falla común. Cuando el incidente se restablezca, este ticket vuelve con él.',
        placeholder: 'Por ejemplo: se quedó sin servicio a la misma hora…',
        textoBoton: 'Asociar',
    },
}

const accion = ref(null)
const accionDestino = ref(null)
const vinculoElegido = ref(null)
const motivoAccion = ref('')

const SIGUE_ASOCIADO = 'asociado_incidente_masivo'
const sigueAUnIncidente = computed(() => ticket.value.status === SIGUE_ASOCIADO && !!relaciones.value?.parent)

/** Los estados con los que vuelve el servicio: al masivo le arrastran los asociados. */
const VUELVE_EL_SERVICIO = ['servicio_restablecido', 'en_observacion']

/** Qué les pasa a los vínculos con esta acción. Vacío si no les pasa nada. */
const avisoDeVinculos = computed(() => {
    if (!accion.value) return ''

    const restablece = accion.value.clave === 'transition'
        ? VUELVE_EL_SERVICIO.includes(accionDestino.value?.code)
        : ['walk', 'resolve', 'propose', 'close', 'exception'].includes(accion.value.clave)

    if (esMasivo.value) {
        const n = (relaciones.value?.incident_children ?? []).filter((t) => t.status === SIGUE_ASOCIADO).length
        if (!n || !restablece) return ''
        return n === 1
            ? 'El ticket asociado volverá con el incidente: pasará a restablecido y quedará por cerrar.'
            : `Los ${n} tickets asociados volverán con el incidente: pasarán a restablecidos y quedarán por cerrar, cada uno con lo suyo.`
    }

    if (sigueAUnIncidente.value && accion.value.clave === 'transition' && !restablece) {
        return `El ticket se soltará del incidente masivo #${relaciones.value.parent.id}: ya no volverá con él.`
    }

    return ''
})
const ejecutandoAccion = ref(false)

// ── Revisión del asunto y del diagnóstico al cerrar ──────────────────────
//
// Proponer cierre, cerrar y cierre especial muestran el asunto y el
// diagnóstico ya cargados y editables. Al confirmar, si algo cambió, se guarda
// con el `PUT` de siempre ANTES de la acción: los requisitos de cierre (causa
// confirmada, acción, resultado) se evalúan sobre lo guardado, así que el
// orden importa.
const ACCIONES_DE_CIERRE = ['propose', 'close', 'exception', 'resolve']
const revisaAlCerrar = computed(() => ACCIONES_DE_CIERRE.includes(accion.value?.clave))

const CAMPOS_DIAGNOSTICO = ['symptom', 'suspected_cause', 'confirmed_cause', 'solution', 'result']

const diagnosticoDelTicket = () => {
    const d = ticket.value.diagnosis ?? {}
    return Object.fromEntries(CAMPOS_DIAGNOSTICO.map((k) => [k, d[k]?.code ?? null]))
}

const revision = ref({ asunto: { subject_id: null, subject: '' }, diagnostico: {} })
const erroresRevision = ref({})

// Lo que el rol no puede cambiar se muestra bloqueado, no se deja a un 403.
const canDiagnose = computed(() => authStore.hasPermission('ticket_diagnose'))
const canConfirmCause = computed(() => authStore.hasPermission('ticket_confirm_cause'))
const camposDeDiagnosticoBloqueados = computed(() => [
    ...(canDiagnose.value ? [] : ['symptom', 'suspected_cause', 'solution', 'result']),
    ...(canConfirmCause.value ? [] : ['confirmed_cause']),
])

const prepararRevision = () => {
    revision.value = {
        asunto: { subject_id: ticket.value.subject_id ?? null, subject: ticket.value.subject || '' },
        diagnostico: diagnosticoDelTicket(),
    }
    erroresRevision.value = {}
}

/** Sólo lo que cambió: el `PUT` autoriza campo a campo lo que llega distinto. */
const cambiosDeRevision = () => {
    const cambios = {}
    const a = revision.value.asunto
    const idAntes = ticket.value.subject_id ?? null
    const idAhora = a.subject_id ?? null
    const textoAhora = (a.subject || '').trim()

    if (canEdit.value && (idAhora !== idAntes || (!idAhora && textoAhora !== (ticket.value.subject || '')))) {
        cambios.subject_id = idAhora
        cambios.subject = textoAhora || null
    }

    const antes = diagnosticoDelTicket()
    for (const campo of CAMPOS_DIAGNOSTICO) {
        if (camposDeDiagnosticoBloqueados.value.includes(campo)) continue
        if ((revision.value.diagnostico[campo] ?? null) !== antes[campo]) {
            cambios[campo] = revision.value.diagnostico[campo] ?? null
        }
    }

    return cambios
}

const accionLista = computed(() => {
    if (!accion.value) return false

    if (accion.value.clave === 'transition' && accionDestino.value?.requires_link && !vinculoElegido.value) return false

    if (revisaAlCerrar.value) {
        const a = revision.value.asunto
        if (!a.subject_id && !(a.subject || '').trim()) return false
    }

    if (accion.value.clave === 'resolve') {
        // Lo que se hizo es lo mínimo en los dos flujos.
        if (!revision.value.diagnostico?.solution && !camposDeDiagnosticoBloqueados.value.includes('solution')) return false

        if (faltaMedicionFinal.value) {
            const m = medicionFinal.value
            const ok = m.modo === 'medir'
                ? !!(m.test_type.trim() && String(m.value).trim() && m.source.trim())
                : !!(exencionPruebaFinal.value.reason && exencionPruebaFinal.value.note.trim().length >= 10)
            if (!ok) return false
        }

        // Proponer exige la observación técnica (≥ 10), como siempre.
        if (accionFinalDeResolver.value === 'propose') return motivoAccion.value.trim().length >= 10
        return true
    }

    return !accion.value.motivoObligatorio || motivoAccion.value.trim().length >= 10
})

/** Por qué el botón de la ventana está apagado (sólo «Resolver y cerrar»). */
const faltaParaResolver = computed(() => {
    if (accion.value?.clave !== 'resolve') return ''
    if (!revision.value.diagnostico?.solution && !camposDeDiagnosticoBloqueados.value.includes('solution')) {
        return workflow.value.mode === 'simple' ? 'Indica qué se hizo.' : 'Indica la acción realizada.'
    }
    if (faltaMedicionFinal.value) {
        const m = medicionFinal.value
        if (m.modo === 'medir' && !(m.test_type.trim() && String(m.value).trim() && m.source.trim())) return 'Completa la medición final (tipo, valor y fuente) o marca que no se pudo medir.'
        if (m.modo !== 'medir' && !(exencionPruebaFinal.value.reason && exencionPruebaFinal.value.note.trim().length >= 10)) return 'Indica por qué no se pudo medir (razón y al menos 10 caracteres).'
    }
    if (accionFinalDeResolver.value === 'propose' && motivoAccion.value.trim().length < 10) return 'La propuesta de cierre necesita una observación de al menos 10 caracteres.'
    return ''
})

const abrirAccion = (clave, destino = null) => {
    const base = ACCIONES[clave]
    if (!base) return

    accion.value = clave === 'transition' && destino
        ? { ...base, titulo: `Mover a «${destino.label}»`, ...(ACCION_DE_VINCULO[destino.requires_link] ?? {}) }
        : { ...base }

    accionDestino.value = destino
    vinculoElegido.value = null
    motivoAccion.value = ''

    if (ACCIONES_DE_CIERRE.includes(clave)) {
        prepararRevision()
    }
}

const cerrarAccion = () => {
    accion.value = null
    accionDestino.value = null
    exencionPruebaFinal.value = { reason: null, note: '' }
    medicionFinal.value = { modo: canIntervene.value ? 'medir' : 'exentar', test_type: '', value: '', unit: '', source: 'Técnico en sitio' }
}

/**
 * Solo se pide la justificacion cuando de verdad falta la medicion final, y solo
 * en propuesta y cierre ordinario. El cierre EXCEPCIONAL no la pide: ya deja
 * constancia del requisito incumplido por su propia via, y pedirla ahi seria
 * exigir dos veces lo mismo.
 */
const pideJustificacionDePruebaFinal = computed(() =>
    ['propose', 'close'].includes(accion.value?.clave)
    && workflow.value.closureRequirements.missing.some((m) => m.includes('Medición final')),
)

/** La exencion solo viaja si el usuario la lleno; si no, el backend la exige. */
const exencion = () => {
    if (!pideJustificacionDePruebaFinal.value || !exencionPruebaFinal.value.reason) return {}

    return {
        final_test_waiver_reason: exencionPruebaFinal.value.reason,
        final_test_waiver_note: exencionPruebaFinal.value.note,
    }
}

/**
 * «Resolver y cerrar» (bitácora § 133). La revisión del asunto y el
 * diagnóstico ya se guardó antes de llegar aquí (es común a las acciones de
 * cierre). Después, en orden:
 *
 *   1 · los estados que falten hasta uno cerrable (formal), uno por uno;
 *   2 · la medición final, si falta y se tomó (o la justificación viaja con
 *       el cierre);
 *   3 · cerrar o, si el rol no cierra, proponer el cierre.
 *
 * No es atómico, y no hace falta que lo sea: cada paso es válido por sí solo y
 * queda en el historial. Si uno falla, la ventana sigue abierta, la pantalla
 * se refresca con lo que sí avanzó y el error del servidor dice qué falta.
 */
const ejecutarResolver = async (motivo) => {
    let avanzo = false

    try {
        for (const paso of [...workflow.value.closePath]) {
            await api.support.updateStatus(ticketId, paso.code, motivo)
            avanzo = true
        }

        let exencionDeCierre = {}

        if (faltaMedicionFinal.value) {
            const m = medicionFinal.value

            if (m.modo === 'medir') {
                await api.support.createMeasurement(ticketId, {
                    test_type: m.test_type.trim(),
                    value: String(m.value).trim(),
                    unit: m.unit.trim() || null,
                    measured_at: new Date().toISOString(),
                    source: m.source.trim(),
                    phase: 'final',
                })
                avanzo = true
            } else {
                exencionDeCierre = {
                    final_test_waiver_reason: exencionPruebaFinal.value.reason,
                    final_test_waiver_note: exencionPruebaFinal.value.note.trim(),
                }
            }
        }

        const { data } = accionFinalDeResolver.value === 'propose'
            ? await api.support.proposeClosure(ticketId, motivo, exencionDeCierre)
            : await api.support.closeTicket(ticketId, motivo, exencionDeCierre)

        cerrarAccion()
        toast.value?.success('Listo', data.message || 'El ticket quedó resuelto.')

        await refrescarTicket()
        await cargarWorkflow()
        await cargarHistorial(1)
        await loadAvailableEquipment()
        measurementsRef.value?.cargar?.()
    } catch (err) {
        if (avanzo) {
            await refrescarTicket()
            await cargarWorkflow()
            await cargarHistorial(1)
            measurementsRef.value?.cargar?.()
        }
        throw err
    }
}

/** Texto del botón de la ventana: «Resolver» cierra o propone según el rol. */
const textoDelBoton = computed(() => {
    if (accion.value?.clave !== 'resolve') return accion.value?.textoBoton
    return accionFinalDeResolver.value === 'propose' ? 'Proponer cierre' : 'Cerrar ticket'
})

const ejecutarAccion = async () => {
    if (!accion.value || !accionLista.value || ejecutandoAccion.value) return

    const motivo = motivoAccion.value.trim() || null

    try {
        ejecutandoAccion.value = true

        if (revisaAlCerrar.value) {
            const cambios = cambiosDeRevision()

            if (Object.keys(cambios).length) {
                try {
                    const { data: guardado } = await api.support.update(ticketId, cambios)
                    // El cierre puede fallar después (p. ej. falta la medición
                    // final); lo revisado ya quedó guardado y se tiene que ver
                    // detrás del modal. Sin `loadTicket()`: pintaría la pantalla
                    // de carga encima del modal abierto.
                    // Sólo lo revisado: la respuesta del `PUT` trae las notas
                    // sin su autor y pisarlas rompería la bitácora.
                    if (guardado?.ticket) {
                        const { subject, subject_id, diagnosis } = guardado.ticket
                        ticket.value = { ...ticket.value, subject, subject_id, diagnosis }
                    }
                } catch (err) {
                    // Se queda en el modal con el error al lado del campo: el
                    // cierre no se intenta sobre un diagnóstico que no se guardó.
                    erroresRevision.value = err.response?.data?.errors ?? {}
                    const detalle = err.response?.data?.errors
                        ? Object.values(err.response.data.errors)[0]?.[0]
                        : err.response?.data?.message
                    toast.value?.error('No se guardó la revisión', detalle || 'No se pudo guardar el asunto o el diagnóstico.')
                    return
                }
            }
        }

        if (accion.value.clave === 'resolve') {
            await ejecutarResolver(motivo)
            return
        }

        if (accion.value.clave === 'walk') {
            const pasos = [...workflow.value.closePath]
            let hechos = 0
            try {
                for (const paso of pasos) {
                    await api.support.updateStatus(ticketId, paso.code, motivo)
                    hechos++
                }
            } finally {
                // Lo que sí avanzó tiene que verse aunque un paso falle.
                if (hechos) {
                    await loadTicket()
                    await cargarWorkflow()
                    await cargarHistorial(1)
                }
            }
            cerrarAccion()
            toast.value?.success('Listo', `El ticket quedó en «${pasos[pasos.length - 1].label}». Ya se puede cerrar.`)
            return
        }

        const { data } = await (() => {
            switch (accion.value.clave) {
                case 'transition': return api.support.updateStatus(
                    ticketId,
                    accionDestino.value.code,
                    motivo,
                    accionDestino.value.requires_link ? { [accionDestino.value.requires_link]: vinculoElegido.value } : {},
                )
                case 'propose':    return api.support.proposeClosure(ticketId, motivo, exencion())
                case 'close':      return api.support.closeTicket(ticketId, motivo, exencion())
                case 'exception':  return api.support.closeException(ticketId, motivo)
                case 'reopen':     return api.support.reopen(ticketId, motivo)
            }
        })()

        cerrarAccion()
        toast.value?.success('Listo', data.message || 'El ticket se actualizó.')

        await loadTicket()
        await cargarWorkflow()
        await cargarHistorial(1)
        // Cerrar o reabrir cambia si la hoja de equipos admite movimientos.
        await loadAvailableEquipment()
    } catch (err) {
        console.error('Error en la acción del ciclo de vida:', err)

        // El backend explica QUÉ falta y hacia dónde se puede ir; se muestra
        // entero. Ver el contenedor global de avisos.
        const errores = err.response?.data?.errors
        const detalle = errores ? Object.values(errores)[0]?.[0] : err.response?.data?.message

        toast.value?.error('No se pudo completar', detalle || 'No se pudo completar la acción.')
    } finally {
        ejecutandoAccion.value = false
    }
}

onMounted(() => {
    cargarCatalogos()
    loadTicket()
    loadCharges()
    cargarHistorial(1)
    cargarWorkflow()
    // PR F1: solo hace falta para poblar los desplegables de la intervencion.
    // § 133: también para reasignar el técnico desde la columna lateral.
    if (canIntervene.value || canAssign.value) loadStaff()
    loadEquipment()
    loadAvailableEquipment()
})
</script>

<style scoped>
/* Quita las flechas del input numérico (se encimaban con el valor). */
.charge-num::-webkit-outer-spin-button,
.charge-num::-webkit-inner-spin-button {
    -webkit-appearance: none;
    margin: 0;
}
.charge-num {
    -moz-appearance: textfield;
    appearance: textfield;
}
</style>
