<template>
  <!-- Tipo de corte, método de control y opciones adicionales: lo mismo en
       «Nuevo router» y en «Editar router». Escribe directo sobre `form`, igual
       que BillingPanel con `billing`. -->
  <div class="space-y-7">
    <div class="max-w-md">
      <label for="router-cut-type" class="field-label">Tipo de corte de servicio</label>
      <select id="router-cut-type" v-model="form.tipo_corte" class="field-input">
        <option :value="null" disabled>Selecciona una opción</option>
        <option v-for="t in cutTypes" :key="t.id" :value="t.id">{{ t.name }}</option>
      </select>
    </div>

    <fieldset>
      <legend class="text-sm font-semibold text-gray-800 dark:text-gray-100">Método de control</legend>
      <p class="mt-0.5 text-xs text-gray-500 dark:text-gray-400">
        Uno solo. Define cómo el router identifica y limita a cada cliente. Púlsalo otra vez para quitarlo.
      </p>

      <div role="radiogroup" aria-label="Método de control" class="mt-3 grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3">
        <button
          v-for="m in modes"
          :key="m.key"
          type="button"
          role="radio"
          :aria-checked="form[m.key] ? 'true' : 'false'"
          :data-testid="`control-${m.key}`"
          class="flex items-start gap-3 rounded-xl border p-3.5 text-left transition-colors
                 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-500"
          :class="form[m.key]
            ? 'border-blue-500/70 bg-blue-50/60 dark:border-blue-500/60 dark:bg-blue-500/10'
            : 'border-gray-200 hover:border-gray-300 dark:border-gray-700 dark:hover:border-gray-600'"
          @click="setRouterControlMode(form, m.key)"
        >
          <span
            class="mt-0.5 flex h-4 w-4 shrink-0 items-center justify-center rounded-full border-2"
            :class="form[m.key] ? 'border-blue-600 dark:border-blue-400' : 'border-gray-300 dark:border-gray-500'"
            aria-hidden="true"
          >
            <span v-if="form[m.key]" class="h-2 w-2 rounded-full bg-blue-600 dark:bg-blue-400" />
          </span>
          <span class="min-w-0 text-sm">
            <span class="block font-medium text-gray-800 dark:text-gray-100">{{ m.title }}</span>
            <span class="mt-0.5 block text-xs text-gray-500 dark:text-gray-400">{{ m.description }}</span>
          </span>
        </button>
      </div>

      <!-- Sub-opción de PPPoE -->
      <div
        v-if="form.pppoe"
        class="mt-4 rounded-xl border border-blue-200 bg-blue-50/50 p-4 dark:border-blue-500/20 dark:bg-blue-500/5"
      >
        <p class="text-sm font-medium text-gray-800 dark:text-gray-100">Límite de velocidad en PPPoE</p>
        <p class="mt-0.5 text-xs text-gray-500 dark:text-gray-400">
          El usuario y la contraseña PPPoE se crean siempre. Elige dónde se aplica la velocidad del plan.
        </p>
        <div class="mt-3 grid grid-cols-1 gap-3 sm:grid-cols-2">
          <label
            v-for="opt in pppoeLimitModes"
            :key="opt.value"
            class="flex cursor-pointer items-start gap-3 rounded-lg border bg-white p-3 transition-colors dark:bg-gray-800"
            :class="form.pppoe_limit_mode === opt.value
              ? 'border-blue-500/70 ring-1 ring-blue-500/30'
              : 'border-gray-200 dark:border-gray-700'"
          >
            <input v-model="form.pppoe_limit_mode" type="radio" :value="opt.value" class="mt-1 accent-blue-600" />
            <span class="text-sm">
              <span class="block font-medium text-gray-800 dark:text-gray-100">{{ opt.title }}</span>
              <span class="mt-0.5 block text-xs text-gray-500 dark:text-gray-400">{{ opt.description }}</span>
            </span>
          </label>
        </div>
      </div>
    </fieldset>

    <fieldset>
      <legend class="text-sm font-semibold text-gray-800 dark:text-gray-100">Opciones adicionales</legend>
      <p class="mt-0.5 text-xs text-gray-500 dark:text-gray-400">Se combinan con el método de control.</p>
      <div class="mt-3 grid grid-cols-1 gap-3 sm:grid-cols-2">
        <RouterSwitch
          v-for="o in extras"
          :key="o.key"
          v-model="form[o.key]"
          card
          :title="o.title"
          :description="o.description"
        />
      </div>
    </fieldset>
  </div>
</template>

<script setup>
import RouterSwitch from '@/components/routers/RouterSwitch.vue'
import { setRouterControlMode } from '@/utils/routerControlMode'

defineProps({
  form: { type: Object, required: true },
  cutTypes: { type: Array, default: () => [] },
})

// DHCP Leases no aparece: la carga existe en el backend, pero su uso no está
// documentado (igual que antes, cuando el interruptor iba con v-if="false").
const modes = [
  { key: 'simple_queue', title: 'Simple Queue', description: 'Una cola por cliente con la velocidad del plan.' },
  { key: 'control_pcq', title: 'PCQ + Address-list', description: 'Colas PCQ y listas de direcciones.' },
  { key: 'hotspot', title: 'HotSpot', description: 'Cada cliente es un usuario del portal HotSpot.' },
  { key: 'pppoe', title: 'PPPoE', description: 'Cada cliente se conecta con usuario y contraseña.' },
  { key: 'radius', title: 'RADIUS (AAA)', description: 'El router consulta a un servidor RADIUS; ISPWatch no escribe clientes en él.' },
]

const pppoeLimitModes = [
  { value: 'dynamic', title: 'En el perfil (dinámica)', description: 'El rate-limit del perfil del plan. No crea Simple Queue.' },
  { value: 'queue', title: 'Con Simple Queue', description: 'Además del secret, crea una Simple Queue con la velocidad del plan.' },
]

const extras = [
  { key: 'agregar_cliente_mkt', title: 'Agregar clientes en Mikrotik', description: 'Al crear o editar un cliente, ISPWatch lo escribe en el equipo.' },
  { key: 'historial_trafico', title: 'Historial de tráfico', description: 'Guarda el consumo de la WAN para las gráficas.' },
  { key: 'ip_bindings', title: 'IP Bindings', description: 'Fija la IP de cada cliente a su MAC.' },
  { key: 'amarre', title: 'Amarre IP/MAC', description: 'Bloquea el tráfico cuando la IP y la MAC no coinciden.' },
  { key: 'falla_general', title: 'Falla general', description: 'Marca este router como en falla.' },
]
</script>

<style scoped>
.field-label {
  @apply mb-1.5 block text-sm font-medium text-gray-700 dark:text-gray-300;
}
.field-input {
  @apply w-full rounded-lg border border-gray-300 bg-white px-3 py-2.5 text-sm text-gray-900
         focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-500/40
         dark:border-gray-600 dark:bg-gray-900/40 dark:text-gray-100;
}
</style>
