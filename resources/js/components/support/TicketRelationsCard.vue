<template>
    <!-- Con qué otros tickets está relacionado (KAN-129 R2b): el incidente del
         que cuelga, los que cuelgan de él, sus duplicados, y si la falla se
         está repitiendo. Los datos los trae el detalle (`GET .../links`). -->
    <div class="rounded-xl bg-white p-5 shadow-md dark:bg-gray-800" data-testid="relations-card">
        <h3 class="mb-3 text-base font-bold text-gray-800 dark:text-white">Relaciones</h3>

        <div class="space-y-4">
            <div v-if="links.parent" data-testid="relation-parent">
                <p class="titulo">Parte del incidente masivo</p>
                <router-link :to="`/support/${links.parent.id}`" class="fila">
                    <span class="min-w-0 flex-1">
                        <span class="block truncate font-medium">#{{ links.parent.id }} · {{ links.parent.subject }}</span>
                        <span v-if="links.parent.sectorial" class="block truncate text-xs text-gray-500 dark:text-gray-400">
                            {{ links.parent.sectorial.name }}
                        </span>
                    </span>
                    <span :class="groupBadgeClass(links.parent.status_group)">{{ links.parent.status_label }}</span>
                </router-link>
            </div>

            <div v-if="links.duplicate_of" data-testid="relation-duplicate-of">
                <p class="titulo">Es duplicado de</p>
                <router-link :to="`/support/${links.duplicate_of.id}`" class="fila">
                    <span class="min-w-0 flex-1 truncate font-medium">#{{ links.duplicate_of.id }} · {{ links.duplicate_of.subject }}</span>
                    <span :class="groupBadgeClass(links.duplicate_of.status_group)">{{ links.duplicate_of.status_label }}</span>
                </router-link>
            </div>

            <div v-if="esMasivo" data-testid="relation-children">
                <p class="titulo">Tickets asociados ({{ links.incident_children.length }})</p>
                <ul v-if="links.incident_children.length" class="max-h-72 space-y-1 overflow-y-auto">
                    <li v-for="t in links.incident_children" :key="t.id">
                        <router-link :to="`/support/${t.id}`" class="fila" :data-testid="`relation-child-${t.id}`">
                            <span class="min-w-0 flex-1">
                                <span class="block truncate font-medium">#{{ t.id }} · {{ t.customer || 'Sin cliente' }}</span>
                                <span class="block truncate text-xs text-gray-500 dark:text-gray-400">{{ t.subject }}</span>
                            </span>
                            <span :class="groupBadgeClass(t.status_group)">{{ t.status_label }}</span>
                        </router-link>
                    </li>
                </ul>
                <p v-else class="text-sm text-gray-500 dark:text-gray-400">
                    Todavía ninguno. Desde el ticket de cada cliente, en «Más acciones», elige asociarlo a este incidente.
                </p>
            </div>

            <div v-if="links.duplicates.length" data-testid="relation-duplicates">
                <p class="titulo">Duplicados de este ({{ links.duplicates.length }})</p>
                <ul class="space-y-1">
                    <li v-for="t in links.duplicates" :key="t.id">
                        <router-link :to="`/support/${t.id}`" class="fila">
                            <span class="min-w-0 flex-1 truncate font-medium">#{{ t.id }} · {{ t.subject }}</span>
                        </router-link>
                    </li>
                </ul>
            </div>

            <!-- Reincidencia: sólo las dimensiones en las que hay algo que decir. -->
            <div data-testid="relation-recurrence">
                <p class="titulo">Reincidencia</p>
                <p v-if="!dimensiones.length" class="text-sm text-gray-500 dark:text-gray-400">
                    Sin repeticiones en los 90 días anteriores.
                </p>
                <template v-else>
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="text-xs text-gray-500 dark:text-gray-400">
                                <th class="pb-1 text-left font-medium">Tickets anteriores</th>
                                <th v-for="d in VENTANAS" :key="d" class="pb-1 text-right font-medium">{{ d }} días</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="dim in dimensiones" :key="dim.clave" class="border-t border-gray-100 dark:border-gray-700">
                                <td class="py-1 text-gray-700 dark:text-gray-300">{{ dim.etiqueta }}</td>
                                <td
                                    v-for="d in VENTANAS"
                                    :key="d"
                                    class="py-1 text-right tabular-nums"
                                    :class="dim.valores[d] ? 'font-semibold text-gray-800 dark:text-gray-100' : 'text-gray-400'"
                                >{{ dim.valores[d] }}</td>
                            </tr>
                        </tbody>
                    </table>

                    <details v-if="anteriores.length" class="mt-2">
                        <summary class="cursor-pointer text-xs font-medium text-blue-600 dark:text-blue-400">
                            Ver los {{ anteriores.length }} del cliente
                        </summary>
                        <ul class="mt-1 max-h-48 space-y-1 overflow-y-auto">
                            <li v-for="t in anteriores" :key="t.id">
                                <router-link :to="`/support/${t.id}`" class="fila">
                                    <span class="min-w-0 flex-1 truncate">#{{ t.id }} · {{ t.subject }}</span>
                                    <span class="text-xs text-gray-500 dark:text-gray-400">{{ ageInfo(t.created_at).texto }}</span>
                                </router-link>
                            </li>
                        </ul>
                    </details>
                </template>
            </div>
        </div>
    </div>
</template>

<script setup>
import { computed } from 'vue'
import { ageInfo, groupBadgeClass } from '@/utils/ticketStyles'

const props = defineProps({
    /** Respuesta de `GET /support/{id}/links`. */
    links: { type: Object, required: true },
})

const VENTANAS = [7, 30, 90]

const DIMENSIONES = [
    { clave: 'service', etiqueta: 'Del mismo cliente' },
    { clave: 'symptom', etiqueta: 'Con el mismo síntoma' },
    { clave: 'cause', etiqueta: 'Con la misma causa' },
    { clave: 'infrastructure', etiqueta: 'En el mismo elemento' },
]

const esMasivo = computed(() => props.links.modality === 'masivo')

const dimensiones = computed(() => {
    const ventanas = props.links.recurrence?.windows ?? {}

    return DIMENSIONES
        .map((d) => ({ ...d, valores: Object.fromEntries(VENTANAS.map((v) => [v, ventanas[v]?.[d.clave] ?? 0])) }))
        .filter((d) => d.valores[90] > 0)
})

const anteriores = computed(() => props.links.recurrence?.previous ?? [])
</script>

<style scoped>
.titulo {
    @apply mb-1 text-xs font-medium text-gray-500 dark:text-gray-400;
}
.fila {
    @apply flex items-center gap-2 rounded-lg px-2 py-1.5 text-sm text-gray-800 transition hover:bg-gray-50 dark:text-gray-100 dark:hover:bg-gray-700/50;
}
</style>
