<template>
  <div class="min-h-screen bg-gray-50 dark:bg-gray-900">
    <NotificationToast ref="toast" />

    <main class="mx-auto w-full max-w-4xl px-4 pt-6 sm:px-6 lg:px-8">
      <!-- Encabezado -->
      <header class="flex flex-wrap items-end justify-between gap-4">
        <div class="min-w-0">
          <button
            type="button"
            class="inline-flex items-center gap-1.5 rounded text-sm text-gray-500 hover:text-gray-800
                   focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-500 dark:text-gray-400 dark:hover:text-gray-200"
            @click="goBack"
          >
            <icon-lucide-arrow-left class="h-4 w-4" />
            Routers
          </button>
          <h1 class="mt-2 text-2xl font-semibold text-gray-900 dark:text-gray-100">Editar router</h1>
          <p class="mt-1 truncate text-sm text-gray-500 dark:text-gray-400">
            {{ loadedName || 'Cargando…' }}
          </p>
        </div>
        <span
          v-if="loaded"
          class="rounded-full px-2.5 py-1 text-xs font-medium"
          :class="form.activo
            ? 'bg-emerald-50 text-emerald-700 dark:bg-emerald-500/10 dark:text-emerald-400'
            : 'bg-gray-100 text-gray-600 dark:bg-gray-700 dark:text-gray-300'"
        >{{ form.activo ? 'Activo' : 'Inactivo' }}</span>
      </header>

      <div v-if="!loaded" class="mt-6 space-y-4" aria-hidden="true">
        <div v-for="n in 3" :key="n" class="h-40 animate-pulse rounded-2xl bg-gray-200/70 dark:bg-gray-800" />
      </div>

      <form v-else id="router-form" class="mt-6 space-y-6" @submit.prevent="saveRouter">
        <!-- Lo primero que se quiere saber al abrir un router: si el central llega a él -->
        <RouterTunnelPanel
          :router-id="routerId"
          :router-name="loadedName"
          :configured="vpnConfigured"
          :transport="vpnTransport"
          @connected="onTunnelConnected"
          @generated="onScriptGenerated"
        />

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
              <label for="r-external" class="field-label">External ID</label>
              <input id="r-external" v-model="form.external_id" class="field-input" placeholder="Ej: 000123" />
            </div>
            <div>
              <label for="r-ip" class="field-label">IP de gestión</label>
              <input id="r-ip" v-model="form.ip" type="text" placeholder="Ej: 172.16.16.248" class="field-input font-mono" />
              <p class="field-hint">La del túnel con el central. Se actualiza sola al comprobar la conexión.</p>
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
          description="El usuario y los puertos con los que ISPWatch entra al router. El script del central crea el usuario «ispwatch» y deja estos puertos abiertos."
        >
          <template #icon><icon-lucide-key-round class="h-5 w-5" /></template>
          <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
            <div>
              <label for="r-user" class="field-label">Usuario del router</label>
              <input id="r-user" v-model="form.usuario" type="text" placeholder="Ej: ispwatch" autocomplete="off" class="field-input" />
            </div>
            <div>
              <label for="r-pass" class="field-label">Contraseña del router</label>
              <div class="relative">
                <!-- La contraseña guardada no viaja al navegador (P-2 / KAN-45):
                     en blanco = se conserva la actual; se envía sólo si se escribe. -->
                <input
                  id="r-pass"
                  v-model="form.password"
                  :type="showPassword ? 'text' : 'password'"
                  :placeholder="hasStoredPassword ? 'Guardada · déjala en blanco para conservarla' : 'Escribe la contraseña'"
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
              <p class="field-hint">Si la cambias aquí, cámbiala también en el router (o vuelve a pegar el script).</p>
            </div>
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
                Por SSH el central carga clientes, planes y cortes. Vacío = 22.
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
              <textarea id="r-ranges" v-model="form.rangos_ip" rows="4" placeholder="Una red por línea. Ej: 192.168.1.0/24" class="field-input font-mono" />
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
              <textarea id="r-comments" v-model="form.comentarios_router" rows="3" class="field-input" data-testid="router-comments" />
            </div>
            <RouterSwitch
              v-model="form.activo"
              card
              title="Router activo"
              description="Si lo desactivas, ISPWatch deja de gestionarlo."
            />
          </div>
        </RouterSection>

        <!-- Barra de guardado: queda a la vista mientras se recorre el formulario -->
        <div
          class="sticky bottom-0 z-20 -mx-4 border-t border-gray-200 bg-gray-50/90 px-4 py-3 backdrop-blur
                 dark:border-gray-700 dark:bg-gray-900/90 sm:-mx-6 sm:px-6 lg:-mx-8 lg:px-8"
        >
          <div class="flex items-center justify-end gap-3">
            <span v-if="dirty" class="mr-auto text-xs font-medium text-amber-700 dark:text-amber-400">
              Tienes cambios sin guardar
            </span>
            <button type="button" class="btn-secondary" @click="goBack">Cancelar</button>
            <button type="submit" class="btn-primary" :disabled="saving" data-testid="router-save">
              <icon-lucide-loader-2 v-if="saving" class="h-4 w-4 animate-spin" />
              {{ saving ? 'Guardando…' : 'Guardar cambios' }}
            </button>
          </div>
        </div>
      </form>
    </main>
  </div>
</template>

<script setup>
import { ref, reactive, computed, onMounted } from "vue"
import { useRouter, useRoute } from "vue-router"
import catalogsApi from "@/services/api/catalogs"
import routersApi from "@/services/api/routers"
import BillingPanel from "@/components/BillingPanel.vue"
import NotificationToast from "@/components/NotificationToast.vue"
import RouterSection from "@/components/routers/RouterSection.vue"
import RouterSwitch from "@/components/routers/RouterSwitch.vue"
import RouterControlFields from "@/components/routers/RouterControlFields.vue"
import RouterTunnelPanel from "@/components/routers/RouterTunnelPanel.vue"
import { normalizeRouterControlMode } from "@/utils/routerControlMode"

const router = useRouter()
const route = useRoute()
const routerId = route.params.id // ID del router a editar
const loaded = ref(false)
const saving = ref(false)
const toast = ref(null)
const showPassword = ref(false)
// ¿Hay contraseña guardada? La API sólo dice eso, nunca el valor (P-2).
const hasStoredPassword = ref(false)
const loadedName = ref("")

// ¿Ya se generó el script del central? Antes la ficha no lo sabía y abría con
// «Activar Script» apagado, como si el router fuera nuevo.
const vpnConfigured = ref(false)
// Transporte del túnel con el CORE: lo que dice la ficha y lo que ISPWatch usa
// de verdad. Pueden diferir (WireGuard apagado en ISPWatch, P-146).
const vpnTransport = reactive({ stored: 'l2tp', effective: 'l2tp' })

/* ============================
   FUNCIONES DE LIMPIEZA (Billing)
============================ */
const cleanInt = (val) => {
  if (val === undefined || val === null || val === "" || val === false || val === "false") return null
  const n = Number(val)
  return isNaN(n) ? null : n
}

// Normaliza "HH:MM" (del <input type="time">) al formato TIME de Postgres
// "HH:MM:SS". Vacío → medianoche (conserva el comportamiento por fecha).
const timeToSql = (val) => {
  if (!val || typeof val !== "string") return "00:00:00"
  const [h = "0", m = "0", s = "0"] = val.split(":")
  return `${String(h).padStart(2, "0")}:${String(m).padStart(2, "0")}:${String(s).padStart(2, "0")}`
}

// Inverso: "HH:MM:SS" (de la BD) → "HH:MM" para el <input type="time">.
const sqlToTime = (val) => {
  if (!val || typeof val !== "string") return "00:00"
  const [h = "00", m = "00"] = val.split(":")
  return `${String(h).padStart(2, "0")}:${String(m).padStart(2, "0")}`
}

/* ============================
   DATOS DESDE DB (Selects)
============================ */
const tiposCorte = ref([])
const scriptVersions = ref([])
const types = ref([])

const loadInitialData = async () => {
  const { data: cortes } = await catalogsApi.getCutTypes()
  tiposCorte.value = cortes ?? []

  const { data: versions } = await catalogsApi.getScriptVersions()
  scriptVersions.value = versions ?? []

  const { data: tipos } = await catalogsApi.getTypeBillings()
  types.value = tipos ?? []
}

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
  usuario: "",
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
    id: null,
    create_invoice: null,
    create_invoice_time: '00:00',
    pay_day: null,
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
    notification_type: 'email',
    billing_mode: 'anticipado',
    first_invoice_policy: 'none',
    first_invoice_free_months: 0,
  }
})

// «Tienes cambios sin guardar»: foto del formulario tal como llegó de la API.
const snapshot = ref("")
const takeSnapshot = () => { snapshot.value = JSON.stringify(form) }
const dirty = computed(() => loaded.value && snapshot.value !== JSON.stringify(form))

/* ============================
   CARGAR DATOS DEL ROUTER (EDIT)
============================ */
const loadRouterData = async () => {
  try {
    const { data } = await routersApi.getOne(routerId)

    loadedName.value = data.name || ""
    form.nombre = data.name || ""
    form.ip = data.ip || ""
    form.ipv6 = data.ipv6 || ""
    form.failover = data.failover || ""
    form.external_id = data.external_id || ""
    form.usuario = data.user_rb || ""
    // Nunca se prellena: la API ya no devuelve la contraseña (P-2 / KAN-45).
    form.password = ""
    hasStoredPassword.value = data.has_password_rb === true
    form.puerto_api = data.puerto_api || 8728
    form.puerto_www = data.puerto_www || 80
    form.puerto_ssh = data.puerto_ssh || null
    form.interfaz_lan = data.lan_interface || ""
    form.rangos_ip = data.rangos_ip || ""
    form.tipo_corte = data.cut_type_id || null
    form.version = data.firmware_version || null
    form.comentarios_router = data.comments || ""
    form.activo = data.status === 'active'

    // Mapeo de Checkboxes
    form.agregar_cliente_mkt = !!data.agregar_cliente_mkt
    form.historial_trafico = !!data.historial_trafico
    form.simple_queue = !!data.simple_queue
    form.control_pcq = !!data.control_pcq
    form.hotspot = !!data.hotspot
    form.pppoe = !!data.pppoe
    form.ip_bindings = !!data.ip_bindings
    form.amarre = !!data.amarre
    form.dhcp_leases = !!data.dhcp_leases
    form.falla_general = !!data.falla_general
    form.pppoe_limit_mode = data.pppoe_limit_mode || 'dynamic'
    form.radius = !!data.radius

    vpnConfigured.value = data.vpn_configured === true
    vpnTransport.stored = data.vpn_transport === 'wireguard' ? 'wireguard' : 'l2tp'
    vpnTransport.effective = data.vpn_transport_effective === 'wireguard' ? 'wireguard' : 'l2tp'

    // El método de control es excluyente. Si por datos legados hubiera más de
    // uno activo, se conserva solo el primero por prioridad.
    normalizeRouterControlMode(form)

    // COORDENADAS - PostGIS returns WKT format like "SRID=4326;POINT(-75.8383 21.7484)"
    if (data.coordinates) {
      const match = String(data.coordinates).match(/POINT\s*\(\s*([-\d.]+)\s+([-\d.]+)\s*\)/i)
      if (match) {
        const lng = parseFloat(match[1])
        const lat = parseFloat(match[2])
        if (!isNaN(lat) && !isNaN(lng) && lat >= -90 && lat <= 90 && lng >= -180 && lng <= 180) {
          form.coordenadas = `${lat.toFixed(6)}, ${lng.toFixed(6)}`
        }
      }
    }

    // Mapear Billing. Helper: extrae el día (1-31) de una fecha YYYY-MM-DD
    const extractDay = (dateStr) => {
      if (!dateStr) return null
      const parts = String(dateStr).split('-')
      return parts.length === 3 ? parseInt(parts[2], 10) : null
    }

    if (data.billing) {
      form.facturacion_activa = true
      form.billing.id = data.billing.id

      // Convert to strings since DayPicker expects string modelValue
      const dayCreate = extractDay(data.billing.create_invoice)
      const dayCut = extractDay(data.billing.cut_day)
      const dayPay = extractDay(data.billing.payment_day)
      const dayRemind = extractDay(data.billing.payment_reminder)

      form.billing.create_invoice = dayCreate !== null ? String(dayCreate) : null
      form.billing.cut_day = dayCut !== null ? String(dayCut) : null
      form.billing.pay_day = dayPay !== null ? String(dayPay) : null
      form.billing.remember_day = dayRemind !== null ? String(dayRemind) : null

      // Horas (TIME en BD → "HH:MM" para el input). Filas viejas sin columna
      // llegan undefined → medianoche.
      form.billing.create_invoice_time = sqlToTime(data.billing.create_invoice_time)
      form.billing.cut_time = sqlToTime(data.billing.cut_time)
      form.billing.remember_time = sqlToTime(data.billing.payment_reminder_time)

      form.billing.overdue_invoices = data.billing.overdue_invoices
      // null explícito = sin tope; ausente (config anterior a la columna) = 2,
      // que es el default de la migración.
      form.billing.stop_invoicing_extra = data.billing.stop_invoicing_extra === undefined
        ? 2
        : (data.billing.stop_invoicing_extra === null ? null : Number(data.billing.stop_invoicing_extra))
      form.billing.amount = data.billing.amount
      form.billing.metodo = data.billing.id_type
      form.billing.comentarios = data.billing.comments || ''
      form.billing.notificar_wpp = !!data.billing.notificar_wpp
      // payment_reminder_enabled defaults to true when undefined/null for backwards compat
      // with rows created before the column existed.
      form.billing.payment_reminder_enabled = data.billing.payment_reminder_enabled === false ? false : true
      form.billing.notification_type = data.billing.notification_type || 'email'
      form.billing.billing_mode = data.billing.billing_mode || 'anticipado'
      form.billing.first_invoice_policy = data.billing.first_invoice_policy || 'none'
      form.billing.first_invoice_free_months = Number(data.billing.first_invoice_free_months ?? 0)
    }

    takeSnapshot()
    loaded.value = true
  } catch (e) {
    console.error("Error cargando router:", e)
    toast.value?.error(
      'No se pudo abrir el router',
      'Revisa tu conexión e inténtalo de nuevo.'
    )
    router.push('/routers')
  }
}

/* ============================
   TÚNEL CONECTADO
============================ */
// verify-vpn ya guardó en la base la IP del túnel. Aquí solo se refleja en el
// campo, y solo si nadie lo tocó: antes se recargaba el formulario entero y se
// perdía lo que el operador llevaba escrito.
// Un valor que el servidor ya guardó por su cuenta. Entra al campo solo si el
// operador no lo tocó, y entra también a la foto: no es un cambio sin guardar.
const adoptServerValue = (key, value) => {
  if (value === null || value === undefined || value === '') return
  const base = JSON.parse(snapshot.value || '{}')
  if (base[key] === form[key]) form[key] = value
  base[key] = value
  snapshot.value = JSON.stringify(base)
}

const onTunnelConnected = ({ ip, user_rb }) => {
  adoptServerValue('ip', ip)
  adoptServerValue('usuario', user_rb)
}

// Generar el script deja en la base el usuario «ispwatch» y su contraseña. Sin
// traerlos, el campo seguía vacío y «Guardar cambios» borraba ese usuario.
const onScriptGenerated = async () => {
  try {
    const { data } = await routersApi.getOne(routerId)
    adoptServerValue('usuario', data.user_rb)
    hasStoredPassword.value = data.has_password_rb === true
  } catch (e) {
    console.error("No se pudo releer el router tras generar el script:", e)
  }
}

/* ============================
   CONSTRUIR PAYLOAD DE BILLING
   (el backend lo crea/actualiza transaccionalmente junto al router)
============================ */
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
   GUARDAR ROUTER (UPDATE)
============================ */
const saveRouter = async () => {
  let coordinates = null
  if (form.coordenadas) {
    const [lat, lng] = form.coordenadas.split(",").map(v => parseFloat(v.trim()))
    if (!isNaN(lat) && !isNaN(lng)) {
      coordinates = `SRID=4326;POINT(${lng} ${lat})`
    }
  }

  const payload = {
    name: form.nombre,
    ip: form.ip,
    ipv6: form.ipv6 || null,
    failover: form.failover || null,
    external_id: form.external_id || null,
    user_rb: form.usuario,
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
  }

  // En blanco = conservar la contraseña guardada. Mandar "" la vaciaría (o la
  // rechazaría la validación), así que sólo viaja si se escribió una nueva.
  if (form.password) {
    payload.password_rb = form.password
  }

  // El backend crea/actualiza la config de facturación y enlaza billing_router_id.
  if (form.facturacion_activa) {
    payload.billing = buildBillingPayload()
  }

  saving.value = true
  try {
    await routersApi.update(routerId, payload)
  } catch (error) {
    console.error("❌ Error actualizando router:", error)
    toast.value?.error(
      'No se guardaron los cambios',
      error?.response?.data?.message || error?.message || 'Revisa los datos e inténtalo de nuevo.'
    )
    saving.value = false
    return
  }

  takeSnapshot()
  toast.value?.success('Cambios guardados', `${form.nombre} quedó actualizado.`)

  setTimeout(() => {
    router.push("/routers")
  }, 1500)
}

const goBack = () => router.back()

onMounted(async () => {
  await loadInitialData()
  await loadRouterData()
})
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
