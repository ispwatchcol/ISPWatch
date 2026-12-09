<script setup>
import { ref, computed, onMounted, onBeforeUnmount, watch } from 'vue'
import billingService from '@/services/billing'
import api, { apiClient } from '@/services/api'
import ConfirmModal from '@/components/ui/ConfirmModal.vue'
import DatePicker from '@/components/DatePicker.vue'
import SearchableSelect from '@/components/SearchableSelect.vue'
import { newRequestKey } from '@/utils/requestKey'

const user = ref({})
const customers = ref([])
const paymentMethods = ref([])
const loading = ref(false)
const successInfo = ref(null)
const errorMsg = ref('')
// Aviso neutro (ni éxito ni error): p. ej. «No se registró el pago».
const noticeMsg = ref('')

// ── Idempotencia del recaudo (KAN-128) ───────────────────────────────
// La clave nace al ABRIR el formulario, no al enviar. Así, si la respuesta no
// llega (504 mientras el servidor reconecta el router), pulsar otra vez manda
// la MISMA clave y el servidor devuelve el pago que ya guardó en vez de
// cobrarlo dos veces.
//
// Se cambia cuando empieza otro pago: tras un registro (nuevo o repetido),
// tras «No registrar», al cambiar de cliente, y al editar monto, fecha,
// referencia o forma de pago después de haberla enviado. Con otros datos ya
// no es un reintento, y el servidor rechazaría la clave vieja con
// `request_key_mismatch`.
const requestKey = ref(newRequestKey())
const keySent    = ref(false)
const rotateKey  = () => {
    requestKey.value = newRequestKey()
    keySent.value = false
}

// Pago anterior que el servidor encontró parecido (409 `possible_duplicate`).
const duplicate = ref(null)

const NO_CONFIRMATION_MSG = 'No llegó la confirmación del servidor. Puede que el pago sí haya entrado: '
    + 'vuelve a pulsar «Confirmar Recaudo». Es seguro, no se registra dos veces.'

const money = (v) => Number(v ?? 0).toLocaleString('es-CO')

// `payment_date` llega como AAAA-MM-DD: se arma la fecha local a mano para que
// la zona horaria no la corra un día.
const formatDate = (ymd) => {
    if (!ymd) return '—'
    const [y, m, d] = String(ymd).slice(0, 10).split('-').map(Number)
    return new Date(y, m - 1, d).toLocaleDateString('es-CO', { day: 'numeric', month: 'long', year: 'numeric' })
}

const formatDateTime = (iso) => iso
    ? new Date(iso).toLocaleString('es-CO', { dateStyle: 'medium', timeStyle: 'short' })
    : '—'

const personName = (p) => p
    ? ([p.user_name, p.user_lastname].filter(Boolean).join(' ') || p.name || `Usuario #${p.id}`)
    : 'Sin dato'

const replayed = computed(() => successInfo.value?.replayed === true)

const form = ref({
    customer_id: '',
    amount: 0,
    payment_date: new Date().toISOString().split('T')[0],
    // Por id del catálogo: el servidor copia el nombre vigente como constancia
    // y el pago sobrevive a que la forma de pago se renombre (KAN-109).
    payment_method_id: null,
    reference: '',
    notes: '',
    tenant_id: null
})

const customerBalance  = ref(0)
const creditBalance    = ref(0)
const netBalance       = ref(0)
// Abonos parciales anteriores que ya cerraron su factura y se cobrarán en la
// próxima: no se deben hoy, pero el cajero tiene que saber que existen.
const carryoverBalance = ref(0)
// Cuotas de instalación que esperan la mensualidad (una por factura).
const installmentsBalance = ref(0)
const installmentsPending = ref(0)
// Estado de corte del cliente seleccionado. Se pinta ANTES de cobrar: el cajero
// tiene que saber que está suspendido y que el pago lo va a reconectar.
const suspension       = ref(null)
const showPaymentModal = ref(false)
const showCreditModal  = ref(false)
const creditSubmitting = ref(false)
const creditError      = ref('')
const creditForm       = ref({ amount: 0, reason: '' })

// 'exact' | 'partial' | 'excess'  — compared against the net balance owed
const paymentType = computed(() => {
    const amt = Number(form.value.amount)
    const bal = netBalance.value
    if (!amt || bal === undefined) return null
    if (amt === bal) return 'exact'
    if (amt < bal)   return 'partial'
    return 'excess'
})

const paymentTypeMeta = computed(() => ({
    exact:   { label: 'Pago exacto',    classes: 'bg-emerald-50 dark:bg-emerald-900/20 text-emerald-700 dark:text-emerald-400 border-emerald-200 dark:border-emerald-700', icon: '✓' },
    partial: { label: 'Pago parcial',   classes: 'bg-amber-50 dark:bg-amber-900/20 text-amber-700 dark:text-amber-400 border-amber-200 dark:border-amber-700',   icon: '⬇' },
    excess:  { label: 'Pago en exceso', classes: 'bg-blue-50 dark:bg-blue-900/20 text-blue-700 dark:text-blue-400 border-blue-200 dark:border-blue-700',         icon: '⬆' },
}[paymentType.value] ?? null))

const modalTitle = computed(() =>
    paymentType.value === 'partial' ? 'Pago parcial' : 'Pago en exceso'
)

const modalMessage = computed(() => {
    const amt     = Number(form.value.amount).toLocaleString('es-CO')
    const bal     = Number(netBalance.value).toLocaleString('es-CO')
    const diff    = Number(Math.abs(form.value.amount - netBalance.value)).toLocaleString('es-CO')
    if (paymentType.value === 'excess') {
        return `El monto ingresado ($${amt}) supera el saldo pendiente ($${bal}). El excedente de $${diff} quedará registrado como saldo a favor del cliente y se aplicará automáticamente a la próxima factura.`
            + reconnectNotice.value
    }
    if (paymentType.value === 'partial') {
        return `El abono ($${amt}) no cubre el saldo pendiente ($${bal}). La factura quedará marcada como PAGADA y los $${diff} restantes pasarán como saldo pendiente a la próxima factura del cliente. `
            + 'Ojo: al quedar sin saldo vencido, el cliente sale de mora y, si estaba cortado, se reconecta.'
            + reconnectNotice.value
    }
    return ''
})

const isSuspended = computed(() => suspension.value?.is_suspended === true)

// Resultado de la reconexión que devuelve el backend junto con el pago.
const reactivation = computed(() => successInfo.value?.reactivation ?? null)

// El pago entró; lo que puede haber fallado es la reconexión. Se lee del
// desenlace normalizado (`pending`) y NO de `reactivated`, que sólo dice que se
// levantó el corte en la BD: el cliente puede figurar activo en el sistema y
// seguir sin servicio porque nadie tocó el equipo. Confundir esas dos cosas es
// lo que hacía que un cliente sin router asignado viera el aviso verde.
const reconnectionPending = computed(() => reactivation.value?.pending === true && !reconnectionInProgress.value)

// El router no contestó a tiempo y la reconexión sigue sola (KAN-128). También
// es «pendiente», pero no pide hacer nada: no se pinta de rojo.
const reconnectionInProgress = computed(() => reactivation.value?.in_progress === true)

// Éxito real: el equipo confirmó. Cualquier otra cosa no se pinta de verde.
const reconnectionOk = computed(() => reactivation.value?.router_ok === true)

// Tres desenlaces, tres colores: reconectado (verde), pendiente por un problema
// del equipo (rojo, hay que ir a resolverlo), y sigue cortado porque le quedan
// facturas vencidas (ámbar, no es una falla).
const reactivationClasses = computed(() => {
    if (reconnectionOk.value)      return 'bg-emerald-100/60 dark:bg-emerald-900/30 border-emerald-200 dark:border-emerald-700 text-emerald-800 dark:text-emerald-300'
    if (reconnectionPending.value) return 'bg-red-50 dark:bg-red-900/20 border-red-300 dark:border-red-700 text-red-800 dark:text-red-300'
    return 'bg-amber-50 dark:bg-amber-900/20 border-amber-200 dark:border-amber-700 text-amber-800 dark:text-amber-300'
})

const reactivationIcon = computed(() => {
    if (reconnectionOk.value) return 'bi-wifi'
    return reconnectionInProgress.value ? 'bi-arrow-repeat' : 'bi-exclamation-triangle-fill'
})

// ── Reconexión en curso: consultar cómo va ───────────────────────────
// Pregunta sola cada 20 s durante 10 minutos, y con el botón cuando se quiera.
// Sólo lee: no vuelve a hablar con el router ni registra nada.
const CHECK_EVERY_MS = 20_000
const CHECK_FOR_MS   = 10 * 60_000
const checking       = ref(false)
const checkError     = ref('')
let checkTimer = null
let checkUntil = 0

const stopChecking = () => {
    clearInterval(checkTimer)
    checkTimer = null
}

const checkReconnection = async () => {
    const paymentId = successInfo.value?.id
    if (!paymentId || checking.value) return

    checking.value = true
    checkError.value = ''
    try {
        const { data } = await billingService.getPaymentReconnection(paymentId)
        // Mientras llegaba la respuesta pudo empezar otro pago.
        if (successInfo.value?.id !== paymentId) return
        successInfo.value.reactivation = data
        if (!data.in_progress) getBalance()
    } catch (e) {
        checkError.value = 'No se pudo consultar el estado. Inténtalo de nuevo.'
    } finally {
        checking.value = false
    }
}

watch(() => reconnectionInProgress.value && successInfo.value?.id, (watching) => {
    stopChecking()
    checkError.value = ''
    if (!watching) return

    checkUntil = Date.now() + CHECK_FOR_MS
    checkTimer = setInterval(() => {
        if (Date.now() > checkUntil) return stopChecking()
        checkReconnection()
    }, CHECK_EVERY_MS)
})

onBeforeUnmount(stopChecking)

// ── Reintento de reconexión ──────────────────────────────────────────
// El botón sólo aparece si el BACKEND dice que este usuario puede (can_retry).
// Esconderlo en el front no protege nada; la puerta está en el endpoint, que
// exige `execute_mass_actions`. Esto es sólo no ofrecer lo que no se puede.
// Con la reconexión en curso no se ofrece: la está terminando el sistema.
const canRetryReconnection = computed(() => reactivation.value?.can_retry === true && !reconnectionInProgress.value)
const retrying   = ref(false)
const retryDone  = ref(null)   // { ok: bool, message: string }

const retryReconnection = async () => {
    // Guardia contra el doble click: el servidor también rechaza reintentos
    // simultáneos (409), pero no hay razón para llegar a pedírselo.
    if (retrying.value) return

    retrying.value = true
    retryDone.value = null
    try {
        const { data } = await apiClient.post(
            `/billing/customers/${successInfo.value.customer_id}/retry-reconnection`
        )
        retryDone.value = {
            ok: data.reconnected === true,
            message: data.reconnected
                ? 'Servicio reactivado correctamente.'
                : `${data.message} ${data.action}`.trim(),
        }
        // Al cerrar el caso, el aviso deja de tener sentido.
        if (data.reconnected && successInfo.value?.reactivation) {
            successInfo.value.reactivation = {
                ...successInfo.value.reactivation,
                pending: false,
                router_ok: true,
                can_retry: false,
            }
        }
    } catch (e) {
        retryDone.value = {
            ok: false,
            message: e.response?.status === 409
                ? 'Ya hay una reconexión en curso para este cliente. Espera a que termine.'
                : (e.response?.data?.message || 'No se pudo reintentar la reconexión.'),
        }
    } finally {
        retrying.value = false
    }
}

// Aviso de reconexión que se suma al modal de confirmación cuando el cliente
// está cortado: pagar lo reconecta, y el cajero lo confirma sabiéndolo.
const reconnectNotice = computed(() => {
    if (!isSuspended.value) return ''
    const amt = Number(form.value.amount)
    return amt >= netBalance.value
        ? ' El cliente está SUSPENDIDO: al quedar sin saldo vencido se reactivará automáticamente.'
        : ' El cliente está SUSPENDIDO: al salir de mora con este abono se reactivará automáticamente.'
})

const customerLabel = (c) => `${c.name} ${c.last_name}`

watch(() => form.value.customer_id, (val) => {
    // Un pago a otro cliente nunca es el reintento del anterior.
    rotateKey()
    if (val) getBalance()
})

// Cambiar los datos después de haber enviado la clave es otro pago.
watch(
    [() => form.value.amount, () => form.value.payment_date, () => form.value.reference, () => form.value.payment_method_id],
    () => { if (keySent.value) rotateKey() }
)

const fetchCustomers = async () => {
    try {
        const res = await api.customers.getAll()
        customers.value = res.data.data || res.data
    } catch (e) {
        console.error(e)
    }
}

const fetchPaymentMethods = async () => {
    try {
        const { data } = await apiClient.get('/billing/payment-methods')
        paymentMethods.value = data.filter(m => m.is_active)
        if (paymentMethods.value.length > 0 && !form.value.payment_method_id) {
            form.value.payment_method_id = paymentMethods.value[0].id
        }
    } catch (e) {
        console.error(e)
    }
}

const getBalance = async () => {
    if (!form.value.customer_id) return
    customerBalance.value = 0
    creditBalance.value   = 0
    netBalance.value      = 0
    carryoverBalance.value = 0
    installmentsBalance.value = 0
    installmentsPending.value = 0
    suspension.value      = null
    try {
        const res = await billingService.getBalance(form.value.customer_id)
        customerBalance.value  = res.data.balance           ?? 0
        creditBalance.value    = res.data.credit_balance    ?? 0
        netBalance.value       = res.data.net_balance       ?? res.data.balance ?? 0
        carryoverBalance.value = res.data.carryover_balance ?? 0
        installmentsBalance.value = res.data.installments_balance ?? 0
        installmentsPending.value = res.data.installments_pending ?? 0
        suspension.value       = res.data.suspension        ?? null
    } catch (e) {
        // ignore
    }
}

const submitPayment = () => {
    if (loading.value) return
    errorMsg.value = ''
    noticeMsg.value = ''
    successInfo.value = null
    // Un abono parcial cierra la factura y arrastra el faltante: eso cambia el
    // estado de mora del cliente, así que se confirma igual que el exceso.
    if (paymentType.value === 'excess' || paymentType.value === 'partial') {
        showPaymentModal.value = true
    } else {
        doRegister()
    }
}

const openCreditModal = () => {
    creditForm.value = { amount: creditBalance.value, reason: '' }
    creditError.value = ''
    showCreditModal.value = true
}

const submitCreditUpdate = async () => {
    creditError.value = ''
    creditSubmitting.value = true
    try {
        await billingService.updateCredit(form.value.customer_id, creditForm.value.amount, creditForm.value.reason)
        showCreditModal.value = false
        successInfo.value = { allocations: [] }
        getBalance()
    } catch (e) {
        creditError.value = e.response?.data?.message || 'Error al actualizar el saldo.'
    } finally {
        creditSubmitting.value = false
    }
}

const clearAmountFields = () => {
    form.value.amount = 0
    form.value.reference = ''
    form.value.notes = ''
}

/**
 * Envía el pago con la clave del formulario. `confirmDuplicate` sólo lo manda
 * el botón «Registrar de todas formas» del aviso de pago repetido.
 */
const doRegister = async ({ confirmDuplicate = false } = {}) => {
    // Una sola petición en vuelo: el botón ya está deshabilitado, esto cubre
    // el Enter del formulario y el doble clic que llega antes del repintado.
    if (loading.value) return

    showPaymentModal.value = false
    loading.value = true
    errorMsg.value = ''
    noticeMsg.value = ''
    keySent.value = true

    try {
        const res = await billingService.registerPayment({
            ...form.value,
            client_request_id: requestKey.value,
            ...(confirmDuplicate ? { confirm_duplicate: true } : {}),
        })
        duplicate.value = null
        // 201 (nuevo) o 200 `replayed` (ya estaba): en los dos el pago está
        // guardado y lo que sigue es otro pago.
        successInfo.value = res.data
        rotateKey()
        clearAmountFields()
        getBalance()
    } catch (e) {
        const status = e.response?.status
        const data   = e.response?.data

        if (status === 409 && data?.code === 'possible_duplicate') {
            // Ni se limpia el formulario ni se cambia la clave: si el cajero
            // confirma, se envía este mismo intento.
            duplicate.value = data.existing
            return
        }

        duplicate.value = null

        if (!e.response || status === 502 || status === 503 || status === 504) {
            // No se sabe si el pago entró. Formulario y clave intactos: el
            // reintento es seguro porque el servidor reconoce la clave.
            errorMsg.value = NO_CONFIRMATION_MSG
        } else if (status >= 500) {
            errorMsg.value = `${data?.message || 'No se pudo registrar el pago.'} `
                + 'Puedes volver a intentarlo: es seguro, no se registra dos veces.'
        } else if (status === 422 && data?.code === 'request_key_mismatch') {
            const prev = data.existing ?? {}
            errorMsg.value = `${data.message} Pago guardado: $${money(prev.amount)} del ${formatDate(prev.payment_date)}`
                + (prev.reference ? `, referencia ${prev.reference}.` : '.')
            // Lo que hay en pantalla es otro pago: el próximo envío lleva clave nueva.
            rotateKey()
        } else {
            errorMsg.value = data?.message || e.message || 'Error al registrar el pago.'
        }
    } finally {
        loading.value = false
    }
}

/** «No registrar»: el pago anterior ya es este dinero. No se envía nada. */
const discardDuplicate = () => {
    if (loading.value) return
    duplicate.value = null
    rotateKey()
    clearAmountFields()
    noticeMsg.value = 'No se registró el pago: el anterior ya cubre este recaudo.'
}

onMounted(() => {
    const stored = localStorage.getItem('userData') || sessionStorage.getItem('userData')
    if (stored) {
        user.value = JSON.parse(stored)
        form.value.tenant_id = user.value.tenant_id
    }
    fetchCustomers()
    fetchPaymentMethods()
})
</script>

<template>
    <div class="p-6 min-h-screen bg-slate-50 dark:bg-gray-900 transition-colors duration-300">
        <div class="max-w-3xl mx-auto">
            <h1 class="text-4xl font-medium text-slate-900 dark:text-white mb-10 tracking-tight">Registrar Recaudo</h1>

            <div class="grid grid-cols-1 md:grid-cols-3 gap-8">
                <!-- Form Column -->
                <div class="md:col-span-2 space-y-6">
                    <div class="bg-white dark:bg-gray-800 shadow-xl shadow-slate-200/50 dark:shadow-none rounded-3xl border border-slate-200 dark:border-gray-700 p-8">
                        <form @submit.prevent="submitPayment" class="space-y-6">
                            <!-- Customer Select -->
                            <div>
                                <label class="block text-xs font-medium text-slate-500 dark:text-slate-400 uppercase tracking-widest mb-2">Cliente</label>
                                <div data-testid="payment-customer">
                                    <SearchableSelect
                                        v-model="form.customer_id"
                                        :items="customers"
                                        item-key="user_id"
                                        :item-label="customerLabel"
                                        item-icon="bi-person"
                                        placeholder="Seleccione un cliente"
                                        search-placeholder="Buscar por nombre..."
                                        :required="true"
                                    />
                                </div>
                                <!-- Aviso de cliente cortado: se muestra al seleccionarlo, antes de cobrar -->
                                <Transition name="fade">
                                    <div v-if="isSuspended"
                                        class="mt-3 flex items-start gap-3 bg-amber-50 dark:bg-amber-900/20 border border-amber-200 dark:border-amber-700 rounded-2xl px-4 py-3">
                                        <v-icon name="bi-exclamation-triangle-fill" class="w-5 h-5 text-amber-500 shrink-0 mt-0.5" />
                                        <div class="text-sm">
                                            <p class="font-medium text-amber-800 dark:text-amber-300">Este cliente está SUSPENDIDO</p>
                                            <p class="text-amber-700 dark:text-amber-400 mt-0.5">
                                                Al registrar el pago se reactivará automáticamente si queda sin saldo vencido.
                                                <span v-if="suspension?.since"> Cortado desde {{ suspension.since }}.</span>
                                            </p>
                                        </div>
                                    </div>
                                </Transition>
                            </div>

                            <!-- Amount -->
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                <div>
                                    <label class="block text-xs font-medium text-slate-500 dark:text-slate-400 uppercase tracking-widest mb-2">Valor del Pago</label>
                                    <div class="relative">
                                        <div class="absolute inset-y-0 left-0 pl-4 flex items-center pointer-events-none">
                                            <v-icon name="la-dollar-sign-solid" class="h-5 w-5 text-emerald-500" />
                                        </div>
                                        <input v-model="form.amount" type="number" step="0.01" data-testid="payment-amount"
                                            class="block w-full pl-11 pr-4 py-3 bg-slate-50 dark:bg-gray-900 border-none rounded-2xl focus:outline-none focus:ring-2 focus:ring-emerald-500 focus:border-emerald-500 dark:text-white transition-all font-medium text-xl"
                                            placeholder="0.00" required>
                                    </div>
                                    <!-- Payment type badge -->
                                    <Transition name="fade">
                                        <div v-if="paymentTypeMeta" class="mt-2 flex items-center gap-1.5 text-xs font-medium px-3 py-1.5 rounded-xl border w-fit" :class="paymentTypeMeta.classes">
                                            <span>{{ paymentTypeMeta.icon }}</span>
                                            <span>{{ paymentTypeMeta.label }}</span>
                                        </div>
                                    </Transition>
                                </div>
                                <div>
                                    <label class="block text-xs font-medium text-slate-500 dark:text-slate-400 uppercase tracking-widest mb-2">Forma de Pago</label>
                                    <SearchableSelect
                                        v-model="form.payment_method_id"
                                        :items="paymentMethods"
                                        item-key="id"
                                        item-label="name"
                                        item-icon="bi-credit-card"
                                        placeholder="Seleccione forma de pago"
                                        search-placeholder="Buscar método..."
                                    />
                                </div>
                            </div>

                            <!-- Date & Reference -->
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                                <div>
                                    <label class="block text-xs font-medium text-slate-500 dark:text-slate-400 uppercase tracking-widest mb-2">Fecha de Pago</label>
                                    <div class="relative">
                                        <DatePicker v-model="form.payment_date" accent="emerald" />
                                    </div>
                                </div>
                                <div>
                                    <label class="block text-xs font-medium text-slate-500 dark:text-slate-400 uppercase tracking-widest mb-2">Referencia / No. Comprobante</label>
                                    <div class="relative">
                                        <div class="absolute inset-y-0 left-0 pl-4 flex items-center pointer-events-none">
                                            <v-icon name="bi-list-task" class="h-5 w-5 text-slate-400" />
                                        </div>
                                        <input v-model="form.reference" type="text" data-testid="payment-reference" class="block w-full pl-11 pr-4 py-3 bg-slate-50 dark:bg-gray-900 border-none rounded-2xl focus:outline-none focus:ring-2 focus:ring-emerald-500 focus:border-emerald-500 dark:text-white transition-all" placeholder="ID de transacción">
                                    </div>
                                </div>
                            </div>

                            <!-- Notes -->
                            <div>
                                <label class="block text-xs font-medium text-slate-500 dark:text-slate-400 uppercase tracking-widest mb-2">Notas</label>
                                <textarea v-model="form.notes" rows="3" class="block w-full px-4 py-3 bg-slate-50 dark:bg-gray-900 border-none rounded-2xl focus:outline-none focus:ring-2 focus:ring-emerald-500 focus:border-emerald-500 dark:text-white transition-all"></textarea>
                            </div>

                            <!-- Error message -->
                            <div v-if="errorMsg" data-testid="payment-error" role="alert"
                                class="flex items-center gap-3 bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-800 rounded-2xl px-4 py-3 text-sm text-red-700 dark:text-red-400">
                                <span class="text-lg">⚠</span>
                                {{ errorMsg }}
                            </div>

                            <!-- Aviso neutro: p. ej. tras «No registrar» -->
                            <div v-if="noticeMsg" data-testid="payment-notice" role="status"
                                class="flex items-center gap-3 bg-slate-100 dark:bg-gray-900 border border-slate-200 dark:border-gray-700 rounded-2xl px-4 py-3 text-sm text-slate-700 dark:text-slate-300">
                                <v-icon name="bi-info-circle" class="w-5 h-5 shrink-0" />
                                {{ noticeMsg }}
                            </div>

                            <button type="submit" :disabled="loading" data-testid="payment-submit"
                                class="w-full py-4 bg-emerald-600 hover:bg-emerald-700 text-white font-medium text-lg rounded-2xl transition-all shadow-lg shadow-emerald-500/25 dark:shadow-none disabled:bg-slate-300 dark:disabled:bg-slate-800 flex items-center justify-center gap-2">
                                <v-icon v-if="loading" name="bi-arrow-repeat" class="w-6 h-6 animate-spin" />
                                {{ loading ? 'Procesando...' : 'Confirmar Recaudo' }}
                            </button>
                        </form>
                    </div>

                    <!-- Success Alert -->
                    <div v-if="successInfo" data-testid="payment-success"
                        class="bg-emerald-50 dark:bg-emerald-900/20 border border-emerald-100 dark:border-emerald-800 p-6 rounded-3xl">
                        <div class="flex items-center gap-4">
                            <v-icon name="bi-check-circle-fill" class="w-10 h-10 text-emerald-500" />
                            <!--
                                Repetición (KAN-128): el servidor reconoció la
                                clave del formulario y devolvió el pago que ya
                                había guardado. Se dice en voz alta para que el
                                cajero no lo cobre por tercera vez.
                            -->
                            <div v-if="replayed" data-testid="payment-replayed">
                                <h4 class="font-medium text-emerald-800 dark:text-emerald-400 text-lg">Este pago ya estaba registrado</h4>
                                <p class="text-emerald-700 dark:text-emerald-500 text-sm">
                                    No se cobró otra vez. Se registró el {{ formatDateTime(successInfo.created_at) }}:
                                    ${{ money(successInfo.amount) }} del {{ formatDate(successInfo.payment_date) }}<span v-if="successInfo.reference">, referencia {{ successInfo.reference }}</span>.
                                </p>
                            </div>
                            <div v-else>
                                <h4 class="font-medium text-emerald-800 dark:text-emerald-400 text-lg">
                                    {{ reconnectionInProgress ? 'Pago registrado · Reconexión en curso' : 'Pago Registrado' }}
                                </h4>
                                <p class="text-emerald-700 dark:text-emerald-500 text-sm">Se aplicó abono a {{ successInfo.allocations?.length }} facturas.</p>
                            </div>
                        </div>

                        <!--
                            Resultado de la reconexión automática.

                            El pago siempre se dio por bueno arriba; esto dice
                            si el SERVICIO quedó restablecido, que es otra cosa.
                            Cuando queda pendiente no es un matiz de color: el
                            cliente se va del mostrador creyendo que ya tiene
                            internet, así que el aviso ocupa espacio, dice el
                            motivo y dice qué hacer.
                        -->
                        <div v-if="reactivation?.was_suspended"
                            class="mt-4 rounded-2xl px-4 py-3 border"
                            :class="reactivationClasses"
                            data-testid="payment-reconnection"
                            role="alert"
                            :aria-live="reconnectionPending ? 'assertive' : 'polite'">
                            <div class="flex items-start gap-3">
                                <v-icon :name="reactivationIcon" class="w-5 h-5 shrink-0 mt-0.5" />
                                <div class="space-y-1">
                                    <p v-if="reconnectionPending" class="text-sm font-semibold uppercase tracking-wide">
                                        El servicio NO quedó reactivado
                                    </p>
                                    <p v-else-if="reconnectionInProgress" class="text-sm font-semibold">
                                        Reconexión en curso
                                    </p>
                                    <p class="text-sm">{{ reactivation.message }}</p>
                                    <p v-if="reactivation.action" class="text-sm font-medium">
                                        {{ reactivation.action }}
                                    </p>
                                </div>
                            </div>

                            <!-- En curso: preguntar cómo va, sin recargar la página. -->
                            <div v-if="reconnectionInProgress" class="mt-3 pl-8 flex flex-wrap items-center gap-3">
                                <button type="button" data-testid="payment-reconnection-check"
                                    class="px-4 py-2 rounded-xl text-sm font-medium bg-amber-600 text-white hover:bg-amber-700 disabled:opacity-60 disabled:cursor-not-allowed"
                                    :disabled="checking"
                                    @click="checkReconnection">
                                    {{ checking ? 'Consultando…' : 'Consultar estado' }}
                                </button>
                                <span v-if="checkError" class="text-sm">{{ checkError }}</span>
                            </div>

                            <!-- Reintento, sólo para quien tiene permiso. -->
                            <div v-if="canRetryReconnection" class="mt-3 pl-8">
                                <button type="button"
                                    class="px-4 py-2 rounded-xl text-sm font-medium bg-red-600 text-white hover:bg-red-700 disabled:opacity-60 disabled:cursor-not-allowed"
                                    :disabled="retrying"
                                    @click="retryReconnection">
                                    {{ retrying ? 'Reintentando…' : 'Reintentar reconexión' }}
                                </button>
                            </div>

                            <p v-if="retryDone" class="mt-2 pl-8 text-sm font-medium">
                                {{ retryDone.message }}
                            </p>
                        </div>
                    </div>
                </div>

                <!-- Info Column -->
                <div class="space-y-6">
                    <!-- Balance Card -->
                    <div class="bg-emerald-600 p-8 rounded-3xl text-white shadow-2xl shadow-emerald-500/30 dark:shadow-none">
                        <h4 class="text-xs font-medium uppercase tracking-widest opacity-80 mb-1">Saldo Pendiente</h4>
                        <div class="text-4xl font-medium mb-1">${{ Number(netBalance).toLocaleString('es-CO') }}</div>
                        <div v-if="creditBalance > 0" class="flex items-center gap-2 mb-2">
                            <span class="text-xs font-medium bg-white/20 rounded-lg px-2 py-1 inline-block">
                                + ${{ Number(creditBalance).toLocaleString('es-CO') }} de saldo a favor
                            </span>
                            <button v-if="form.customer_id" @click="openCreditModal"
                                title="Ajustar saldo a favor"
                                class="text-white/70 hover:text-white transition p-1 rounded">
                                <svg xmlns="http://www.w3.org/2000/svg" class="w-3.5 h-3.5" viewBox="0 0 20 20" fill="currentColor">
                                    <path d="M13.586 3.586a2 2 0 112.828 2.828l-.793.793-2.828-2.828.793-.793zM11.379 5.793L3 14.172V17h2.828l8.38-8.379-2.83-2.828z"/>
                                </svg>
                            </button>
                        </div>
                        <button v-if="form.customer_id && creditBalance === 0" @click="openCreditModal"
                            class="text-xs text-white/70 hover:text-white transition mb-2 flex items-center gap-1">
                            <svg xmlns="http://www.w3.org/2000/svg" class="w-3 h-3" viewBox="0 0 20 20" fill="currentColor">
                                <path d="M13.586 3.586a2 2 0 112.828 2.828l-.793.793-2.828-2.828.793-.793zM11.379 5.793L3 14.172V17h2.828l8.38-8.379-2.83-2.828z"/>
                            </svg>
                            Ajustar crédito
                        </button>
                        <div v-if="carryoverBalance > 0" class="mb-2">
                            <span class="text-xs font-medium bg-amber-400/30 rounded-lg px-2 py-1 inline-block">
                                ↷ ${{ Number(carryoverBalance).toLocaleString('es-CO') }} pendiente de abonos anteriores
                            </span>
                        </div>
                        <div v-if="installmentsBalance > 0" class="mb-2">
                            <span class="text-xs font-medium bg-blue-400/30 rounded-lg px-2 py-1 inline-block">
                                ${{ Number(installmentsBalance).toLocaleString('es-CO') }} en {{ installmentsPending }} cuota(s) de instalación por cobrar, una por mensualidad
                            </span>
                        </div>
                        <p class="text-sm opacity-70">Saldo neto descontando crédito disponible.</p>
                    </div>

                    <!-- Help Card -->
                    <div class="bg-white dark:bg-gray-800 p-6 rounded-3xl border border-slate-200 dark:border-gray-700">
                        <h4 class="font-bold text-slate-900 dark:text-white mb-2">Asignación Automática</h4>
                        <p class="text-xs text-slate-500 dark:text-slate-400 leading-relaxed">
                            Los pagos se aplicarán automáticamente a las facturas más antiguas (método FIFO) hasta agotar el saldo.
                        </p>
                        <p class="text-xs text-slate-500 dark:text-slate-400 leading-relaxed mt-3">
                            <span class="font-semibold text-slate-700 dark:text-slate-300">Abonos parciales:</span>
                            la factura queda pagada y el faltante se cobra en la próxima factura del cliente.
                        </p>
                    </div>

                    <!-- Saldo arrastrado en detalle -->
                    <div v-if="carryoverBalance > 0" class="bg-amber-50 dark:bg-amber-900/20 border border-amber-200 dark:border-amber-800 p-6 rounded-3xl">
                        <h4 class="font-bold text-amber-800 dark:text-amber-400 mb-1">Saldo pendiente arrastrado</h4>
                        <div class="text-2xl font-medium text-amber-700 dark:text-amber-300 mb-1">
                            ${{ Number(carryoverBalance).toLocaleString('es-CO') }}
                        </div>
                        <p class="text-xs text-amber-700/80 dark:text-amber-400/80 leading-relaxed">
                            Viene de abonos parciales cuyas facturas ya se cerraron. Se sumará automáticamente a la próxima factura mensual.
                        </p>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Credit adjustment modal -->
    <Teleport to="body">
        <Transition name="fade">
            <div v-if="showCreditModal"
                class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 backdrop-blur-sm p-4"
                @click.self="showCreditModal = false">
                <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-2xl w-full max-w-sm p-6">
                    <h3 class="text-lg font-bold text-slate-900 dark:text-white mb-1">Ajustar Saldo a Favor</h3>
                    <p class="text-sm text-slate-500 dark:text-slate-400 mb-5">
                        Saldo actual: <strong>${{ Number(creditBalance).toLocaleString('es-CO') }}</strong>
                    </p>
                    <form @submit.prevent="submitCreditUpdate" class="space-y-4">
                        <div>
                            <label class="block text-xs font-medium text-slate-500 dark:text-slate-400 uppercase tracking-widest mb-2">Nuevo Saldo a Favor</label>
                            <input v-model.number="creditForm.amount" type="number" step="0.01" min="0" required
                                class="block w-full px-4 py-3 bg-slate-50 dark:bg-gray-900 border-none rounded-2xl focus:outline-none focus:ring-2 focus:ring-emerald-500 dark:text-white transition-all" />
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-slate-500 dark:text-slate-400 uppercase tracking-widest mb-2">Razón del ajuste</label>
                            <input v-model="creditForm.reason" type="text" placeholder="Ej: corrección de pago duplicado"
                                class="block w-full px-4 py-3 bg-slate-50 dark:bg-gray-900 border-none rounded-2xl focus:outline-none focus:ring-2 focus:ring-emerald-500 dark:text-white transition-all" />
                        </div>
                        <div v-if="creditError" class="text-sm text-red-600 dark:text-red-400">{{ creditError }}</div>
                        <div class="flex gap-3 pt-1">
                            <button type="submit" :disabled="creditSubmitting"
                                class="flex-1 py-3 bg-emerald-600 hover:bg-emerald-700 text-white font-medium rounded-2xl transition disabled:opacity-50">
                                {{ creditSubmitting ? 'Guardando...' : 'Guardar' }}
                            </button>
                            <button type="button" @click="showCreditModal = false"
                                class="px-5 bg-slate-100 dark:bg-gray-700 hover:bg-slate-200 text-slate-800 dark:text-white rounded-2xl transition">
                                Cancelar
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </Transition>
    </Teleport>

    <!-- Confirmación de abono parcial / pago en exceso -->
    <ConfirmModal
        :visible="showPaymentModal"
        :variant="paymentType === 'partial' ? 'warning' : 'info'"
        :title="modalTitle"
        :message="modalMessage"
        confirm-text="Registrar de todos modos"
        cancel-text="Cancelar"
        :loading="loading"
        @confirm="doRegister()"
        @cancel="showPaymentModal = false"
    />

    <!--
        Posible pago repetido (KAN-128). El servidor encontró un pago del mismo
        cliente, monto y fecha con la misma referencia (o sin referencia y de
        hace unos minutos). Se muestra el pago anterior completo, porque el
        cajero sólo puede decidir si es el mismo dinero viéndolo. Cerrar el
        modal equivale a «No registrar».
    -->
    <ConfirmModal
        :visible="!!duplicate"
        variant="warning"
        title="Posible pago repetido"
        confirm-text="Registrar de todas formas"
        cancel-text="No registrar"
        loading-text="Registrando…"
        :loading="loading"
        @confirm="doRegister({ confirmDuplicate: true })"
        @cancel="discardDuplicate"
    >
        <div v-if="duplicate" data-testid="duplicate-warning" class="space-y-3 text-sm text-gray-700 dark:text-gray-300">
            <p>
                Este cliente ya tiene un pago por el mismo valor y la misma fecha<span v-if="duplicate.reference"> con la misma referencia</span><span v-else>, registrado hace unos minutos</span>.
                ¿Es el mismo dinero?
            </p>
            <dl class="grid grid-cols-[auto_1fr] gap-x-4 gap-y-1.5 rounded-lg border border-yellow-200 dark:border-yellow-800 bg-yellow-50 dark:bg-yellow-900/20 p-3">
                <dt class="text-gray-500 dark:text-gray-400">Monto</dt>
                <dd data-testid="duplicate-amount" class="font-medium">${{ money(duplicate.amount) }}</dd>
                <dt class="text-gray-500 dark:text-gray-400">Fecha del pago</dt>
                <dd data-testid="duplicate-date">{{ formatDate(duplicate.payment_date) }}</dd>
                <dt class="text-gray-500 dark:text-gray-400">Referencia</dt>
                <dd data-testid="duplicate-reference">{{ duplicate.reference || 'Sin referencia' }}</dd>
                <dt class="text-gray-500 dark:text-gray-400">Registrado por</dt>
                <dd data-testid="duplicate-creator">{{ personName(duplicate.creator) }}</dd>
                <dt class="text-gray-500 dark:text-gray-400">Registrado el</dt>
                <dd data-testid="duplicate-created-at">{{ formatDateTime(duplicate.created_at) }}</dd>
            </dl>
            <p class="text-xs text-gray-500 dark:text-gray-400">
                Si el cliente de verdad pagó dos veces, usa «Registrar de todas formas»: queda constancia de quién lo registró.
            </p>
        </div>
    </ConfirmModal>
</template>

<style scoped>
.fade-enter-active, .fade-leave-active { transition: opacity 0.2s ease, transform 0.2s ease; }
.fade-enter-from, .fade-leave-to       { opacity: 0; transform: translateY(-4px); }
</style>
