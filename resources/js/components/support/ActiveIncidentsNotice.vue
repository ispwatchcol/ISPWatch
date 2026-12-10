<template>
    <!-- Incidentes masivos ya abiertos sobre la red del cliente o sobre el
         elemento elegido (KAN-129 R2b). Se avisa ANTES de radicar: es lo que
         evita dos masivos por la misma caída, o un ticket suelto por una falla
         que ya se está atendiendo. -->
    <div
        v-if="incidentes.length"
        class="rounded-lg border border-purple-300 bg-purple-50 p-3 dark:border-purple-700 dark:bg-purple-900/20"
        data-testid="active-incidents-warning"
    >
        <p class="text-xs font-semibold text-purple-900 dark:text-purple-200">
            {{ userId ? 'Hay una falla masiva en la red de este cliente:' : 'Ya hay un incidente masivo en este elemento:' }}
        </p>
        <ul class="mt-1 space-y-1">
            <li v-for="t in incidentes" :key="t.id" class="flex items-center justify-between gap-2 text-xs">
                <router-link :to="`/support/${t.id}`" class="truncate font-medium text-purple-900 hover:underline dark:text-purple-100">
                    #{{ t.id }} · {{ t.subject }}<template v-if="t.sectorial"> · {{ t.sectorial.name }}</template>
                </router-link>
                <span :class="groupBadgeClass(t.status_group)">{{ t.status_label }}</span>
            </li>
        </ul>
        <p class="mt-1.5 text-[11px] text-purple-800 dark:text-purple-300">
            {{ userId
                ? 'Si es la misma falla, crea el ticket y asócialo al incidente desde «Más acciones»: se restablecerá con él.'
                : 'Si es la misma caída, no abras otro: asocia los tickets de los clientes a ese.' }}
        </p>
    </div>
</template>

<script setup>
import { ref, watch } from 'vue'
import api from '@/services/api'
import { groupBadgeClass } from '@/utils/ticketStyles'

const props = defineProps({
    userId: { type: [Number, String], default: null },
    sectorialId: { type: [Number, String], default: null },
})

const incidentes = ref([])

let peticion = 0

watch(() => [props.userId, props.sectorialId], async () => {
    const mia = ++peticion
    incidentes.value = []

    if (!props.userId && !props.sectorialId) return

    try {
        const { data } = await api.support.openFor(
            props.userId ? { user_id: props.userId } : { sectorial_id: props.sectorialId },
        )
        if (mia === peticion) incidentes.value = data.active_incidents ?? []
    } catch {
        // Es un aviso: sin él se sigue pudiendo radicar.
    }
}, { immediate: true })
</script>
