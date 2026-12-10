<template>
  <div class="min-h-screen bg-gray-50 dark:bg-gray-900">
    <NotificationToast ref="toast" />

    <main class="mx-auto w-full max-w-4xl px-4 pt-6 sm:px-6 lg:px-8">
      <!-- Encabezado -->
      <header>
        <button
          type="button"
          class="inline-flex items-center gap-1.5 rounded text-sm text-gray-500 hover:text-gray-800
                 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-500 dark:text-gray-400 dark:hover:text-gray-200"
          @click="goBack"
        >
          <icon-lucide-arrow-left class="h-4 w-4" />
          Routers
        </button>
        <h1 class="mt-2 text-2xl font-semibold text-gray-900 dark:text-gray-100">Nuevo router</h1>
      </header>

      <!-- Lo que viene después de guardar: el script del central -->
      <div class="mt-5 flex items-start gap-3 rounded-xl border border-blue-200 bg-blue-50/70 px-4 py-3 text-sm text-blue-900
                  dark:border-blue-500/20 dark:bg-blue-500/10 dark:text-blue-200">
        <icon-lucide-cable class="mt-0.5 h-4 w-4 shrink-0" />
        <p>
          Al crear el router te llevamos a su ficha para generar el <strong>script del central</strong>:
          lo copias, lo pegas en la terminal del router y ISPWatch queda conectado.
        </p>
      </div>

      <form id="router-form" class="mt-6 space-y-6" @submit.prevent="saveRouter">
        <RouterSection id="datos" title="Datos del equipo" description="Cómo se llama, qué RouterOS corre y dónde está.">
          <template #icon><icon-lucide-router class="h-5 w-5" /></template>
          <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
            <div class="sm:col-span-2">
              <label for="r-name" class="field-label">Nombre</label>
              <input id="r-name" v-model="form.nombre" type="text" placeholder="Ej: RB 2011" class="field-input" />
            </div>
            <div>
              <label for="r-version" class="field-label">Versión de RouterOS</label>
              <select id="r-version" v-model="form.version" class="field-input">
                <option :value="null" disabled>Selecciona una versión</option>
                <option v-for="v in scriptVersions" :key="v.id" :value="v.version">{{ v.version }}</option>
              </select>
            </div>
            <div>
              <label for="r-external" class="field-label">External ID <span class="font-normal text-gray-400">(opcional)</span></label>
              <input id="r-external" v-model="form.external_id" class="field-input" placeholder="Ej: 000123" />
            </div>
            <div>
              <label for="r-ip" class="field-label">IP de gestión</label>
              <input id="r-ip" v-model="form.ip" type="text" placeholder="Ej: 190.14.255.110" class="field-input font-mono" />
              <p class="field-hint">Por ahora la pública. Al conectar el router con el central se cambia sola por la del túnel.</p>
            </div>
            <div>
              <label for="r-ipv6" class="field-label">IPv6 <span class="font-normal text-gray-400">(opcional)</span></label>
              <input id="r-ipv6" v-model="form.ipv6" type="text" placeholder="Ej: 2800:abcd::1" class="field-input font-mono" />
            </div>
            <div>
              <label for="r-failover" class="field-label">Failover <span class="font-normal text-gray-400">(opcional)</span></label>
              <input id="r-failover" v-model="form.failover" type="text" placeholder="Ej: IP Mikrotik Cloud" class="field-input" />
              <p class="field-hint">Solo de referencia: ISPWatch todavía no lo usa.</p>
            </div>
            <div>
              <label for="r-coords" class="field-label">Coordenadas <span class="font-normal text-gray-400">(opcional)</span></label>
              <input id="r-coords" v-model="form.coordenadas" type="text" placeholder="Ej: 4.296540, -74.808460" class="field-input font-mono" />
            </div>
          </div>
        </RouterSection>

        <RouterSection
          id="acceso"
          title="Acceso al equipo"
          description="El usuario y los puertos con los que ISPWatch entra al router."
        >
          <template #icon><icon-lucide-key-round class="h-5 w-5" /></template>
          <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
            <div>
              <label for="r-user" class="field-label">Usuario del router</label>
              <input id="r-user" v-model="form.usuario" type="text" placeholder="ispwatch" autocomplete="off" class="field-input" />
            </div>
            <div>
              <label for="r-pass" class="field-label">Contraseña del router</label>
              <div class="relative">
                <input
                  id="r-pass"
                  v-model="form.password"
                  :type="showPassword ? 'text' : 'password'"
                  placeholder="Una contraseña nueva"
                  autocomplete="new-password"
                  class="field-input pr-10"
                />
                <button
                  type="button"
                  class="absolute inset-y-0 right-0 flex items-center rounded-r-lg px-3 text-gray-400 hover:text-gray-600
                         focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-500 dark:hover:text-gray-300"
                  :aria-label="showPassword ? 'Ocultar contraseña' : 'Mostrar contraseña'"
                  @click="showPassword = !showPassword"
                >
                  <icon-lucide-eye v-if="!showPassword" class="h-5 w-5" />
                  <icon-lucide-eye-off v-else class="h-5 w-5" />
                </button>
              </div>
            </div>
            <p class="field-hint sm:col-span-2 !mt-0">
              El script del central crea en el router el usuario <code class="font-mono">ispwatch</code> con esta
              contraseña. No hace falta crearlo a mano.
            </p>
            <div class="grid grid-cols-3 gap-3 sm:col-span-2">
              <div>
                <label for="r-ssh" class="field-label">Puerto SSH</label>
                <input id="r-ssh" v-model="form.puerto_ssh" type="number" placeholder="22" class="field-input" />
              </div>
              <div>
                <label for="r-api" class="field-label">Puerto API</label>
                <input id="r-api" v-model="form.puerto_api" type="number" placeholder="8728" class="field-input" />
              </div>
              <div>
                <label for="r-www" class="field-label">Puerto WWW</label>
                <input id="r-www" v-model="form.puerto_www" type="number" placeholder="80" class="field-input" />
              </div>
              <p class="field-hint col-span-3 !mt-0">
                Por SSH el central carga clientes, planes y cortes. Vacío = 22. El script deja el router en estos puertos.
              </p>
            </div>
          </div>
        </RouterSection>

        <RouterSection id="red" title="Red de clientes" description="La interfaz por la que salen tus clientes y las redes de las que toman IP.">
          <template #icon><icon-lucide-network class="h-5 w-5" /></template>
          <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
            <div>
              <label for="r-lan" class="field-label">Interfaz LAN</label>
              <input id="r-lan" v-model="form.interfaz_lan" type="text" placeholder="Ej: ether2" class="field-input font-mono" />
            </div>
            <div class="sm:col-span-2">
              <label for="r-ranges" class="field-label">Rangos IP</label>
              <textarea id="r-ranges" v-model="form.rangos_ip" rows="3" placeholder="Una red por línea. Ej: 192.168.1.0/24" class="field-input font-mono" />
              <p class="field-hint">Formato CIDR, de /20 a /30. Debajo verás qué IP están libres.</p>
            </div>
          </div>

          <!-- Analizador: qué IP de los rangos ya usan otros clientes -->
          <div v-if="parsedRanges.length > 0" class="mt-5 overflow-hidden rounded-xl border border-gray-200 dark:border-gray-700">
            <div class="flex items-center justify-between border-b border-gray-200 bg-gray-50 px-4 py-2.5 dark:border-gray-700 dark:bg-gray-900/40">
              <span class="text-sm font-medium text-gray-800 dark:text-gray-100">IP de los rangos</span>
              <span v-if="loadingIps" class="inline-flex items-center gap-1.5 text-xs text-gray-500">
                <icon-lucide-loader-2 class="h-3.5 w-3.5 animate-spin" /> Consultando…
              </span>
            </div>

            <div class="grid grid-cols-3 divide-x divide-gray-200 border-b border-gray-200 dark:divide-gray-700 dark:border-gray-700">
              <div class="px-4 py-3 text-center">
                <p class="text-lg font-semibold text-gray-800 dark:text-white">{{ ipStats.total }}</p>
                <p class="text-xs text-gray-500 dark:text-gray-400">En total</p>
              </div>
              <div class="px-4 py-3 text-center">
                <p class="text-lg font-semibold text-emerald-600 dark:text-emerald-400">{{ ipStats.free }}</p>
                <p class="text-xs text-gray-500 dark:text-gray-400">Libres</p>
              </div>
              <div class="px-4 py-3 text-center">
                <p class="text-lg font-semibold text-red-500 dark:text-red-400">{{ ipStats.used }}</p>
                <p class="text-xs text-gray-500 dark:text-gray-400">Ocupadas</p>
              </div>
            </div>

            <div class="px-4 py-2">
              <div class="flex items-center gap-2">
                <div class="h-1.5 flex-1 overflow-hidden rounded-full bg-gray-200 dark:bg-gray-700">
                  <div
                    class="h-full rounded-full transition-all duration-500 motion-reduce:transition-none"
                    :class="ipStats.usagePercent > 80 ? 'bg-red-500' : ipStats.usagePercent > 50 ? 'bg-amber-500' : 'bg-emerald-500'"
                    :style="{ width: ipStats.usagePercent + '%' }"
                  />
                </div>
                <span class="w-10 text-right text-xs font-medium text-gray-600 dark:text-gray-400">{{ ipStats.usagePercent }}%</span>
              </div>
            </div>

            <div v-for="(range, idx) in parsedRanges" :key="idx" class="border-t border-gray-200 dark:border-gray-700">
              <div class="flex items-center justify-between bg-gray-50 px-4 py-2 dark:bg-gray-900/30">
                <span class="font-mono text-xs font-semibold text-gray-700 dark:text-gray-300">{{ range.cidr }}</span>
                <span class="text-xs text-gray-500">{{ range.hosts.length }} IP · {{ range.freeHosts.length }} libres</span>
              </div>
              <div class="max-h-48 overflow-y-auto px-4 py-3">
                <div class="grid grid-cols-6 gap-1 sm:grid-cols-8 md:grid-cols-12">
                  <button
                    v-for="ip in range.hosts"
                    :key="ip"
                    type="button"
                    :class="[
                      'truncate rounded px-1 py-1 font-mono text-[10px] transition-colors',
                      usedIpsSet.has(ip)
                        ? 'cursor-not-allowed bg-red-100 text-red-700 line-through dark:bg-red-900/30 dark:text-red-400'
                        : 'cursor-pointer bg-emerald-50 text-emerald-700 hover:bg-emerald-200 dark:bg-emerald-900/20 dark:text-emerald-400 dark:hover:bg-emerald-900/40'
                    ]"
                    :title="usedIpsSet.has(ip) ? `${ip} en uso` : `Copiar ${ip}`"
                    :disabled="usedIpsSet.has(ip)"
                    @click="copyIp(ip)"
                  >
                    {{ ip.split('.').pop() }}
                  </button>
                </div>
              </div>
            </div>

            <div class="flex items-center gap-4 border-t border-gray-200 bg-gray-50 px-4 py-2 dark:border-gray-700 dark:bg-gray-900/40">
              <span class="flex items-center gap-1.5 text-[11px] text-gray-500 dark:text-gray-400">
                <span class="h-3 w-3 rounded border border-emerald-300 bg-emerald-100 dark:border-emerald-700 dark:bg-emerald-900/30" />
                Libre (pulsa para copiar)
              </span>
              <span class="flex items-center gap-1.5 text-[11px] text-gray-500 dark:text-gray-400">
                <span class="h-3 w-3 rounded border border-red-300 bg-red-100 dark:border-red-700 dark:bg-red-900/30" />
                En uso
              </span>
              <span v-if="copiedIp" class="ml-auto text-[11px] font-medium text-emerald-600 dark:text-emerald-400">
                {{ copiedIp }} copiada
              </span>
            </div>
          </div>
        </RouterSection>

        <RouterSection id="control" title="Control de clientes" description="Cómo corta, identifica y limita el router a cada cliente.">
          <template #icon><icon-lucide-sliders-horizontal class="h-5 w-5" /></template>
          <RouterControlFields :form="form" :cut-types="tiposCorte" />
        </RouterSection>

        <RouterSection id="facturacion" title="Facturación" description="Cuándo se emiten las facturas, se recuerda el pago y se corta a los clientes de este router.">
          <template #icon><icon-lucide-receipt class="h-5 w-5" /></template>
          <template #actions>
            <RouterSwitch v-model="form.facturacion_activa" title="Facturar este router" />
          </template>
          <template v-if="form.facturacion_activa" #default>
            <BillingPanel :active="form.facturacion_activa" :billing="form.billing" :types="types" />
          </template>
        </RouterSection>

        <RouterSection id="notas" title="Notas y estado">
          <template #icon><icon-lucide-sticky-note class="h-5 w-5" /></template>
          <div class="space-y-4">
            <div>
              <label for="r-comments" class="field-label">Comentarios</label>
              <textarea id="r-comments" v-model="form.comentarios_router" rows="3" class="field-input" />
            </div>
            <RouterSwitch
              v-model="form.activo"
              card
              title="Router activo"
              description="Si lo desactivas, ISPWatch no lo gestiona."
            />
          </div>
        </RouterSection>

        <!-- Barra de guardado: queda a la vista mientras se recorre el formulario -->
        <div
          class="sticky bottom-0 z-20 -mx-4 border-t border-gray-200 bg-gray-50/90 px-4 py-3 backdrop-blur
                 dark:border-gray-700 dark:bg-gray-900/90 sm:-mx-6 sm:px-6 lg:-mx-8 lg:px-8"
        >
          <div class="flex items-center justify-end gap-3">
            <button type="button" class="btn-secondary" @click="goBack">Cancelar</button>
            <button type="submit" class="btn-primary" :disabled="saving" data-testid="router-create">
              <icon-lucide-loader-2 v-if="saving" class="h-4 w-4 animate-spin" />
              {{ saving ? 'Creando…' : 'Crear router' }}
            </button>
          </div>
        </div>
      </form>
    </main>
  </div>
</template>

<script setup>
import { ref, reactive, onMounted, computed, watch } from "vue"
import { useRouter } from "vue-router"
import catalogsApi from "@/services/api/catalogs"
import routersApi from "@/services/api/routers"
import customersApi from "@/services/api/customers"
import BillingPanel from "@/components/BillingPanel.vue"
import NotificationToast from "@/components/NotificationToast.vue"
import RouterSection from "@/components/routers/RouterSection.vue"
import RouterSwitch from "@/components/routers/RouterSwitch.vue"
import RouterControlFields from "@/components/routers/RouterControlFields.vue"

const router = useRouter()
const toast = ref(null)
const showPassword = ref(false)
const saving = ref(false)

/* ============================
   DATOS DESDE DB
============================ */
const tiposCorte = ref([])
const scriptVersions = ref([])
const types = ref([])

onMounted(async () => {
  const { data: cortes } = await catalogsApi.getCutTypes()
  tiposCorte.value = cortes ?? []

  const { data: versions } = await catalogsApi.getScriptVersions()
  scriptVersions.value = versions ?? []

  const { data: tipos } = await catalogsApi.getTypeBillings()
  types.value = tipos ?? []
})

/* ============================
        FORMULARIO
============================ */
const form = reactive({
  nombre: "",
  ip: "",
  ipv6: "",
  failover: "",
  coordenadas: "",
  version: null,
  external_id: "",
  usuario: "ispwatch",
  password: "",
  puerto_api: 8728,
  puerto_www: 80,
  puerto_ssh: null,
  interfaz_lan: "",
  rangos_ip: "",
  tipo_corte: null,
  agregar_cliente_mkt: false,
  historial_trafico: false,
  simple_queue: false,
  control_pcq: false,
  hotspot: false,
  pppoe: false,
  pppoe_limit_mode: 'dynamic',
  ip_bindings: false,
  amarre: false,
  dhcp_leases: false,
  radius: false,
  falla_general: false,
  comentarios_router: "",
  activo: true,

  facturacion_activa: false,
  billing: {
    create_invoice: null,
    create_invoice_time: '00:00',
    payment_day: null,
    cut_day: null,
    cut_time: '00:00',
    overdue_invoices: "",
    // Margen del tope de facturación (null = sin tope). Ver BillingPanel.
    stop_invoicing_extra: 2,
    amount: null,
    comentarios: "",
    metodo: "",
    notificar_wpp: false,
    remember_day: null,
    remember_time: '00:00',
    payment_reminder_enabled: true,
    pay_day: null,
    notification_type: 'email',
    billing_mode: 'anticipado',
    first_invoice_policy: 'none',
    first_invoice_free_months: 0,
  }
})

/* ============================
   IP RANGE ANALYZER
============================ */
const usedIps = ref([])
const loadingIps = ref(false)
const copiedIp = ref('')
const usedIpsSet = computed(() => new Set(usedIps.value))

// Parse CIDR notation to array of host IPs
const parseCIDR = (cidr) => {
  const match = cidr.trim().match(/^(\d{1,3}\.\d{1,3}\.\d{1,3}\.\d{1,3})\/(\d{1,2})$/)
  if (!match) return null

  const ip = match[1]
  const prefix = parseInt(match[2])
  if (prefix < 20 || prefix > 30) return null // only /20 to /30

  const parts = ip.split('.').map(Number)
  if (parts.some(p => p < 0 || p > 255)) return null

  const ipNum = ((parts[0] << 24) | (parts[1] << 16) | (parts[2] << 8) | parts[3]) >>> 0
  const mask = (~((1 << (32 - prefix)) - 1)) >>> 0
  const network = (ipNum & mask) >>> 0
  const broadcast = (network | (~mask >>> 0)) >>> 0

  const hosts = []
  for (let i = network + 1; i < broadcast; i++) {
    hosts.push(
      ((i >>> 24) & 255) + '.' +
      ((i >>> 16) & 255) + '.' +
      ((i >>> 8) & 255) + '.' +
      (i & 255)
    )
  }
  return { cidr: cidr.trim(), hosts }
}

const parsedRanges = computed(() => {
  if (!form.rangos_ip) return []
  const lines = form.rangos_ip.split('\n').map(l => l.trim()).filter(Boolean)
  const ranges = []
  for (const line of lines) {
    const parsed = parseCIDR(line)
    if (parsed) {
      parsed.freeHosts = parsed.hosts.filter(ip => !usedIpsSet.value.has(ip))
      ranges.push(parsed)
    }
  }
  return ranges
})

const ipStats = computed(() => {
  const allHosts = parsedRanges.value.flatMap(r => r.hosts)
  const total = allHosts.length
  const used = allHosts.filter(ip => usedIpsSet.value.has(ip)).length
  const free = total - used
  const usagePercent = total > 0 ? Math.round((used / total) * 100) : 0
  return { total, used, free, usagePercent }
})

const loadUsedIps = async () => {
  loadingIps.value = true
  try {
    const { data } = await customersApi.getUsedIps()
    usedIps.value = (data || []).filter(Boolean)
  } catch (e) {
    console.error('Error loading used IPs:', e)
  } finally {
    loadingIps.value = false
  }
}

const copyIp = async (ip) => {
  try {
    await navigator.clipboard.writeText(ip)
    copiedIp.value = ip
    setTimeout(() => { copiedIp.value = '' }, 2000)
  } catch (e) {
    console.error('Copy failed:', e)
  }
}

// Load used IPs when ranges change
let ipDebounce = null
watch(() => form.rangos_ip, (val) => {
  clearTimeout(ipDebounce)
  if (val && val.includes('/')) {
    ipDebounce = setTimeout(loadUsedIps, 500)
  }
})

/* ============================
      INSERT EN BILLING
============================ */
const cleanInt = (val) => {
  if (val === undefined || val === null || val === "" || val === false || val === "false") {
    return null
  }
  const n = Number(val)
  return isNaN(n) ? null : n
}

// Normaliza una hora del input <input type="time"> ("HH:MM") al formato TIME de
// Postgres ("HH:MM:SS"). Un valor vacío cae a medianoche, que conserva el
// comportamiento anterior (la factura/recordatorio/corte se dispara al primer
// barrido del día configurado).
const timeToSql = (val) => {
  if (!val || typeof val !== "string") return "00:00:00"
  const [h = "0", m = "0", s = "0"] = val.split(":")
  return `${String(h).padStart(2, "0")}:${String(m).padStart(2, "0")}:${String(s).padStart(2, "0")}`
}

// Construye el payload de configuración de facturación que se envía anidado
// junto al router. El backend (RouterController::store) lo crea de forma
// transaccional y asigna billing_router_id + tenant_id.
const buildBillingPayload = () => {
  // Helper: convierte un día (1-31) a fecha YYYY-MM-DD del mes actual
  // Clamp: si el mes no tiene ese día, usa el último día válido
  // Ej: día 31 en febrero → 28 (o 29 en bisiesto)
  const dayToDate = (day) => {
    const num = cleanInt(day)
    if (!num || num < 1 || num > 31) return null
    const now = new Date()
    const year = now.getFullYear()
    const month = now.getMonth() + 1 // 1-based
    const lastDay = new Date(year, month, 0).getDate() // último día del mes
    const clampedDay = Math.min(num, lastDay)
    const m = String(month).padStart(2, '0')
    const d = String(clampedDay).padStart(2, '0')
    return `${year}-${m}-${d}`
  }

  return {
    create_invoice: dayToDate(form.billing.create_invoice),
    create_invoice_time: timeToSql(form.billing.create_invoice_time),
    cut_day: dayToDate(form.billing.cut_day),
    cut_time: timeToSql(form.billing.cut_time),
    payment_day: dayToDate(form.billing.pay_day),
    payment_reminder: dayToDate(form.billing.remember_day),
    payment_reminder_time: timeToSql(form.billing.remember_time),
    payment_reminder_enabled: form.billing.payment_reminder_enabled !== false,
    overdue_invoices: cleanInt(form.billing.overdue_invoices) ?? 0,
    // null = sin tope; 0 es un valor válido (dejar de facturar al cortar).
    stop_invoicing_extra: form.billing.stop_invoicing_extra === null || form.billing.stop_invoicing_extra === ''
      ? null
      : Number(form.billing.stop_invoicing_extra),
    amount: cleanInt(form.billing.amount),
    id_type: cleanInt(form.billing.metodo),
    status: 'pending',
    notificar_wpp: form.billing.notificar_wpp || false,
    notification_type: form.billing.notification_type || 'email',
    billing_mode: form.billing.billing_mode || 'anticipado',
    first_invoice_policy: form.billing.first_invoice_policy || 'none',
    first_invoice_free_months: cleanInt(form.billing.first_invoice_free_months) ?? 0,
    comments: form.billing.comentarios || null,
  }
}


/* ============================
  INSERT EN ROUTER PRINCIPAL
============================ */
const saveRouter = async () => {
  const userData =
    JSON.parse(localStorage.getItem("userData")) ??
    JSON.parse(sessionStorage.getItem("userData"))

  const tenantId = userData?.tenant_id
  if (!tenantId) {
    toast.value?.error(
      'Tu sesión no tiene empresa',
      'Cierra sesión y vuelve a entrar.'
    )
    return
  }

  let coordinates = null
  if (form.coordenadas) {
    const [lat, lng] = form.coordenadas.split(",").map(v => parseFloat(v.trim()))
    if (!isNaN(lat) && !isNaN(lng)) {
      coordinates = `SRID=4326;POINT(${lng} ${lat})`
    }
  }

  // El router y su configuración de facturación se crean de forma
  // transaccional en el backend (billing anidado → RouterController::store).
  const payload = {
    name: form.nombre,
    ip: form.ip,
    ipv6: form.ipv6 || null,
    failover: form.failover || null,
    external_id: form.external_id || null,
    user_rb: form.usuario,
    password_rb: form.password,
    puerto_api: form.puerto_api || 8728,
    puerto_www: form.puerto_www || 80,
    puerto_ssh: form.puerto_ssh || null,
    lan_interface: form.interfaz_lan,
    cut_type_id: form.tipo_corte,
    firmware_version: form.version,
    comments: form.comentarios_router,
    coordinates,
    status: form.activo ? 'active' : 'inactive',
    agregar_cliente_mkt: form.agregar_cliente_mkt || false,
    historial_trafico: form.historial_trafico || false,
    simple_queue: form.simple_queue || false,
    control_pcq: form.control_pcq || false,
    hotspot: form.hotspot || false,
    pppoe: form.pppoe || false,
    pppoe_limit_mode: form.pppoe_limit_mode || 'dynamic',
    ip_bindings: form.ip_bindings || false,
    amarre: form.amarre || false,
    dhcp_leases: form.dhcp_leases || false,
    radius: form.radius || false,
    falla_general: form.falla_general || false,
    rangos_ip: form.rangos_ip || null,
    billing: buildBillingPayload(),
  }

  saving.value = true
  let created = null
  try {
    const { data } = await routersApi.create(payload)
    created = data?.router ?? null
  } catch (error) {
    console.error("❌ Error guardando router:", error)
    toast.value?.error(
      'No se creó el router',
      error?.response?.data?.message || error?.message || 'Revisa los datos e inténtalo de nuevo.'
    )
    saving.value = false
    return
  }

  // Siguiente paso: el script del central, en la ficha del router. Un router
  // RADIUS puede no tener un MikroTik detrás (KAN-102): ese vuelve a la lista.
  if (created?.id && !form.radius) {
    toast.value?.success('Router creado', 'Ahora genera el script y pégalo en el router.')
    router.push(`/routers/${created.id}/edit`)
    return
  }

  toast.value?.success('Router creado', `${form.nombre} ya está en la lista.`)
  router.push("/routers")
}

const goBack = () => router.back()
</script>

<style scoped>
.field-label {
  @apply mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300;
}
.field-input {
  @apply w-full rounded-lg border border-gray-300 bg-white px-3 py-2.5 text-sm text-gray-900 placeholder-gray-400
         focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-500/40
         dark:border-gray-600 dark:bg-gray-900/40 dark:text-gray-100 dark:placeholder-gray-500;
}
.field-hint {
  @apply mt-1.5 text-xs text-gray-500 dark:text-gray-400;
}
.btn-primary {
  @apply inline-flex items-center gap-2 rounded-lg bg-blue-600 px-5 py-2.5 text-sm font-semibold text-white shadow-sm
         transition-colors hover:bg-blue-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-500
         focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-60 dark:focus-visible:ring-offset-gray-900;
}
.btn-secondary {
  @apply inline-flex items-center rounded-lg border border-gray-300 bg-white px-4 py-2.5 text-sm font-medium text-gray-700
         transition-colors hover:bg-gray-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-500
         dark:border-gray-600 dark:bg-gray-800 dark:text-gray-200 dark:hover:bg-gray-700;
}
</style>
