<template>
  <RouterSection
    id="conexion"
    title="Conexión con el central"
    description="Por este túnel ISPWatch entra al router para cargar clientes, planes y cortes."
  >
    <template #icon><icon-lucide-cable class="h-5 w-5" /></template>
    <template #actions>
      <!-- Por qué túnel lo gestiona ISPWatch de verdad (P-146) -->
      <span
        class="rounded-full border border-gray-200 px-2.5 py-1 text-xs text-gray-600 dark:border-gray-600 dark:text-gray-300"
        data-testid="vpn-transport"
      >
        Túnel: <strong class="font-semibold">{{ transportLabel(transport.effective) }}</strong>
      </span>
    </template>

    <!-- El túnel, dibujado: central ── estado ── router -->
    <div class="flex items-center gap-3 sm:gap-4" aria-hidden="true">
      <div class="tunnel-node">
        <icon-lucide-server class="h-4 w-4 shrink-0 text-blue-600 dark:text-blue-400" />
        <span class="truncate">Central ISPWatch</span>
      </div>
      <div class="relative flex-1">
        <div class="tunnel-line" :class="`tunnel-line--${tone}`" />
        <span v-if="tone === 'up'" class="tunnel-pulse" />
        <span
          v-if="lineLabel"
          class="absolute left-1/2 top-1/2 -translate-x-1/2 -translate-y-1/2 whitespace-nowrap rounded-full bg-white px-2 font-mono text-[11px] dark:bg-gray-800"
          :class="toneText"
        >{{ lineLabel }}</span>
      </div>
      <div class="tunnel-node">
        <icon-lucide-router class="h-4 w-4 shrink-0 text-gray-500 dark:text-gray-400" />
        <span class="truncate">{{ routerName || 'Este router' }}</span>
      </div>
    </div>

    <!-- Estado en palabras: lo que lee un lector de pantalla y el recorrido -->
    <div class="mt-5 flex items-start gap-2.5" role="status" aria-live="polite">
      <icon-lucide-loader-2 v-if="tone === 'checking'" class="mt-0.5 h-4 w-4 shrink-0 animate-spin text-blue-500" />
      <icon-lucide-check v-else-if="tone === 'up'" class="mt-0.5 h-4 w-4 shrink-0 text-emerald-500" />
      <icon-lucide-triangle-alert v-else-if="tone === 'down' || tone === 'error'" class="mt-0.5 h-4 w-4 shrink-0 text-red-500" />
      <icon-lucide-info v-else class="mt-0.5 h-4 w-4 shrink-0 text-gray-400" />
      <p class="text-sm font-medium text-gray-800 dark:text-gray-100" data-testid="vpn-state">{{ stateText }}</p>
    </div>

    <p v-if="warning" class="mt-2 rounded-lg border border-amber-300/60 bg-amber-50 px-3 py-2 text-xs text-amber-800 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-300">
      {{ warning }}
    </p>

    <ul v-if="tone === 'down'" class="mt-2 list-disc space-y-1 pl-9 text-xs text-gray-500 dark:text-gray-400">
      <li>Si todavía no pegaste el script en este router, ábrelo con «Ver script» y sigue los pasos.</li>
      <li>Si ya lo pegaste, revisa que el router tenga internet y vuelve a comprobar en un minuto.</li>
    </ul>

    <div
      v-if="transport.stored !== transport.effective"
      class="mt-3 text-xs text-amber-700 dark:text-amber-400"
      data-testid="vpn-transport-mismatch"
    >
      La ficha de este router dice {{ transportLabel(transport.stored) }}, pero ISPWatch lo
      gestiona por {{ transportLabel(transport.effective) }}: el túnel WireGuard está apagado en ISPWatch.
    </div>

    <div class="mt-5 flex flex-wrap gap-2">
      <button
        v-if="isConfigured"
        type="button"
        class="btn-tunnel btn-tunnel--primary"
        data-testid="vpn-verify"
        :disabled="tone === 'checking'"
        @click="verify"
      >
        <icon-lucide-refresh-cw class="h-4 w-4" :class="{ 'animate-spin': tone === 'checking' }" />
        Comprobar conexión
      </button>
      <button
        v-if="!showScript"
        type="button"
        class="btn-tunnel"
        :class="isConfigured ? 'btn-tunnel--ghost' : 'btn-tunnel--primary'"
        data-testid="vpn-generate"
        :disabled="loadingScript"
        @click="loadScript"
      >
        <icon-lucide-loader-2 v-if="loadingScript" class="h-4 w-4 animate-spin" />
        <icon-lucide-terminal v-else class="h-4 w-4" />
        {{ isConfigured ? 'Ver script' : 'Generar script' }}
      </button>
    </div>

    <!-- Script + pasos -->
    <div v-if="showScript" ref="scriptBox" class="mt-6 border-t border-gray-100 pt-5 dark:border-gray-700/60">
      <ol class="space-y-3 text-sm text-gray-700 dark:text-gray-300">
        <li class="flex items-start gap-3">
          <span class="step">1</span>
          <span class="flex flex-1 flex-wrap items-center gap-x-3 gap-y-2">
            Copia el script.
            <button type="button" class="btn-tunnel btn-tunnel--primary !py-1.5" data-testid="vpn-copy" @click="copyScript">
              <icon-lucide-check v-if="copyState === 'copied'" class="h-4 w-4" />
              <icon-lucide-copy v-else class="h-4 w-4" />
              {{ copyState === 'copied' ? 'Copiado' : 'Copiar script' }}
            </button>
            <span v-if="copyState === 'failed'" class="text-xs text-amber-700 dark:text-amber-400">
              El navegador no dejó copiar: selecciona el texto de abajo y usa Ctrl+C.
            </span>
          </span>
        </li>
        <li class="flex items-start gap-3">
          <span class="step">2</span>
          <span>Pégalo en la terminal del router (Winbox → <em>New Terminal</em>) y pulsa Enter.</span>
        </li>
        <li class="flex items-start gap-3">
          <span class="step">3</span>
          <span>Espera unos segundos a que suba el túnel y pulsa «Comprobar conexión».</span>
        </li>
      </ol>

      <p class="mt-4 text-xs text-gray-500 dark:text-gray-400">
        El script crea el usuario <code class="font-mono">ispwatch</code>, deja entrar al central por SSH y
        API aunque esos servicios estén limitados a tus redes, y levanta el túnel. Puedes pegarlo otra vez:
        no duplica nada.
      </p>

      <p v-if="scriptWarning" class="mt-3 rounded-lg border border-amber-300/60 bg-amber-50 px-3 py-2 text-xs text-amber-800 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-300">
        {{ scriptWarning }}
      </p>

      <div class="mt-4 overflow-hidden rounded-xl border border-gray-700 bg-gray-950">
        <div class="flex items-center justify-between border-b border-gray-800 px-4 py-2">
          <span class="font-mono text-xs text-gray-400">{{ transport.effective === 'wireguard' ? 'VPN-WireGuard-Client.rsc' : 'VPN-L2TP-Client.rsc' }}</span>
          <button type="button" class="text-xs text-gray-400 hover:text-gray-200" @click="showScript = false">Ocultar</button>
        </div>
        <pre class="max-h-96 overflow-auto p-4 font-mono text-xs leading-relaxed text-emerald-300" data-testid="vpn-script"><code>{{ script }}</code></pre>
      </div>
    </div>
  </RouterSection>
</template>

<script setup>
import { ref, computed, nextTick, onMounted } from 'vue'
import routersApi from '@/services/api/routers'
import RouterSection from '@/components/routers/RouterSection.vue'

const props = defineProps({
  routerId: { type: [String, Number], required: true },
  routerName: { type: String, default: '' },
  // ¿Ya se generó el script alguna vez? (GET /routers/{id} → vpn_configured)
  configured: { type: Boolean, default: false },
  transport: { type: Object, default: () => ({ stored: 'l2tp', effective: 'l2tp' }) },
})
const emit = defineEmits(['connected', 'generated'])

const transportLabel = (t) => (t === 'wireguard' ? 'WireGuard' : 'L2TP')

const isConfigured = ref(props.configured)
const status = ref(props.configured ? 'checking' : 'idle') // idle | checking | up | down | error
const result = ref(null)

const script = ref('')
const showScript = ref(false)
const loadingScript = ref(false)
const scriptWarning = ref('')
const copyState = ref('idle') // idle | copied | failed
const scriptBox = ref(null)

const tone = computed(() => (status.value === 'idle' ? 'none' : status.value))

const stateText = computed(() => {
  const r = result.value || {}
  switch (status.value) {
    case 'checking':
      return 'Comprobando el túnel con el central…'
    case 'up':
      return `Conectado por ${transportLabel(r.transport || props.transport.effective)}`
        + (r.assigned_ip ? ` · IP ${r.assigned_ip}` : '')
        + (r.uptime ? ` · lleva ${r.uptime}` : '')
        + (r.last_handshake ? ` · último saludo hace ${r.last_handshake}` : '')
    case 'down':
      return 'Sin conexión: el router no está conectado al central.'
    case 'error':
      return `No se pudo consultar el central. ${r.message || ''}`.trim()
    default:
      return showScript.value
        ? 'Script generado. Pégalo en el router y comprueba la conexión.'
        : 'A este router no se le ha generado el script del central.'
  }
})

const lineLabel = computed(() => {
  if (status.value === 'up') return result.value?.assigned_ip || 'conectado'
  if (status.value === 'down') return 'sin túnel'
  if (status.value === 'checking') return 'comprobando'
  return isConfigured.value ? '' : 'sin configurar'
})

const toneText = computed(() => ({
  up: 'text-emerald-600 dark:text-emerald-400',
  down: 'text-red-600 dark:text-red-400',
  error: 'text-red-600 dark:text-red-400',
  checking: 'text-blue-600 dark:text-blue-400',
}[tone.value] || 'text-gray-500 dark:text-gray-400'))

// El mensaje del backend solo se muestra cuando trae un aviso (túnel duplicado,
// L2TP sobrante): el «✅ VPN ACTIVA» ya lo dice la línea de estado.
const warning = computed(() => {
  const r = result.value
  if (!r || status.value !== 'up') return ''
  const hasWarning = (r.duplicate_tunnels?.length ?? 0) > 0 || !!r.leftover_l2tp
  return hasWarning ? String(r.message || '').replace(/^[✅⚠️❌\s]+/u, '') : ''
})

const verify = async () => {
  status.value = 'checking'
  try {
    const { data } = await routersApi.verifyVpnConnection(props.routerId)
    result.value = data
    if (data?.success === false) {
      status.value = 'error'
    } else if (data?.connected) {
      status.value = 'up'
      emit('connected', { ip: data.assigned_ip || null, user_rb: data.user_rb || null })
    } else {
      status.value = 'down'
    }
  } catch (error) {
    result.value = { message: error?.response?.data?.message || 'Revisa tu conexión e inténtalo de nuevo.' }
    status.value = 'error'
  }
}

const loadScript = async () => {
  loadingScript.value = true
  scriptWarning.value = ''
  try {
    const { data } = await routersApi.getVpnScript(props.routerId)
    if (!data?.success || !data.script) {
      throw new Error(data?.message || 'El servidor no devolvió el script.')
    }
    script.value = data.script
    showScript.value = true
    isConfigured.value = true
    emit('generated')
    if (data.secret_synced === false) {
      scriptWarning.value = 'No se pudo confirmar en el central el usuario del túnel. Si después de pegar el script '
        + 'el router no conecta, vuelve a abrir «Ver script» para registrarlo de nuevo.'
    }
    await nextTick()
    scriptBox.value?.scrollIntoView({ block: 'nearest' })
  } catch (error) {
    status.value = 'error'
    result.value = {
      message: error?.response?.data?.message || error?.message || 'No se pudo generar el script.',
    }
  } finally {
    loadingScript.value = false
  }
}

const copyScript = async () => {
  try {
    if (navigator.clipboard?.writeText) {
      await navigator.clipboard.writeText(script.value)
    } else {
      // http sin TLS: el portapapeles moderno no existe; se usa el clásico.
      const area = document.createElement('textarea')
      area.value = script.value
      area.setAttribute('readonly', '')
      area.style.position = 'fixed'
      area.style.opacity = '0'
      document.body.appendChild(area)
      area.select()
      const ok = document.execCommand('copy')
      document.body.removeChild(area)
      if (!ok) throw new Error('copy')
    }
    copyState.value = 'copied'
    setTimeout(() => { copyState.value = 'idle' }, 2500)
  } catch {
    copyState.value = 'failed'
  }
}

// Un router que ya tiene script abre comprobando el túnel: es lo primero que
// quiere saber quien entra a editarlo.
onMounted(() => {
  if (isConfigured.value) verify()
})
</script>

<style scoped>
.tunnel-node {
  @apply flex min-w-0 max-w-[40%] items-center gap-2 rounded-lg border border-gray-200 bg-gray-50 px-3 py-2
         text-xs font-medium text-gray-700 dark:border-gray-700 dark:bg-gray-900/40 dark:text-gray-200;
}
.tunnel-line {
  @apply h-0 w-full border-t-2;
}
.tunnel-line--none { @apply border-dashed border-gray-300 dark:border-gray-600; }
.tunnel-line--checking { @apply border-dashed border-blue-400; }
.tunnel-line--up { @apply border-solid border-emerald-500; }
.tunnel-line--down,
.tunnel-line--error { @apply border-dashed border-red-400; }

/* Un punto que recorre el túnel cuando está arriba. Sin animación si el
   sistema pide movimiento reducido. */
.tunnel-pulse {
  @apply absolute top-1/2 h-2 w-2 -translate-y-1/2 rounded-full bg-emerald-400;
  box-shadow: 0 0 0 3px rgb(16 185 129 / 0.2);
  animation: tunnel-travel 2.4s ease-in-out infinite;
}
@keyframes tunnel-travel {
  0% { left: 0; opacity: 0; }
  15% { opacity: 1; }
  85% { opacity: 1; }
  100% { left: calc(100% - 0.5rem); opacity: 0; }
}
@media (prefers-reduced-motion: reduce) {
  .tunnel-pulse { display: none; }
}

.step {
  @apply flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-blue-600 text-xs font-semibold text-white;
}
.btn-tunnel {
  @apply inline-flex items-center gap-2 rounded-lg px-3.5 py-2 text-sm font-medium transition-colors
         focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-500 focus-visible:ring-offset-2
         disabled:cursor-not-allowed disabled:opacity-60 dark:focus-visible:ring-offset-gray-800;
}
.btn-tunnel--primary { @apply bg-blue-600 text-white hover:bg-blue-700; }
.btn-tunnel--ghost {
  @apply border border-gray-300 text-gray-700 hover:bg-gray-50
         dark:border-gray-600 dark:text-gray-200 dark:hover:bg-gray-700/60;
}
</style>
