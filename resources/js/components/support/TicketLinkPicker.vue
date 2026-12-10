<template>
    <!-- Con QUÉ ticket se vincula (KAN-129 R2b): de cuál es duplicado, o a qué
         incidente masivo se asocia. Va dentro del modal de la transición: el
         servidor no acepta el estado sin el vínculo, así que se eligen juntos. -->
    <div data-testid="link-picker">
        <p class="text-sm font-semibold text-gray-700 dark:text-gray-200">
            {{ esDuplicado ? '¿De qué ticket es duplicado?' : '¿A qué incidente masivo se asocia?' }}
            <span class="text-red-500">*</span>
        </p>

        <div v-if="cargando" class="mt-2 flex items-center gap-2 text-sm text-gray-500 dark:text-gray-400">
            <div class="h-4 w-4 animate-spin rounded-full border-2 border-blue-500 border-t-transparent"></div>
            Buscando…
        </div>

        <template v-else>
            <p v-if="error" class="mt-2 text-sm text-red-600 dark:text-red-400">{{ error }}</p>

            <ul v-if="opciones.length" class="mt-2 max-h-60 space-y-2 overflow-y-auto">
                <li v-for="t in opciones" :key="t.id">
                    <label
                        class="flex cursor-pointer items-start gap-3 rounded-lg border p-3 transition"
                        :class="Number(modelValue) === t.id
                            ? 'border-blue-500 bg-blue-50 dark:border-blue-500 dark:bg-blue-900/20'
                            : 'border-gray-200 hover:bg-gray-50 dark:border-gray-700 dark:hover:bg-gray-700/50'"
                        :data-testid="`link-option-${t.id}`"
                    >
                        <input
                            type="radio"
                            name="vinculo"
                            class="mt-1 text-blue-600"
                            :value="t.id"
                            :checked="Number(modelValue) === t.id"
                            @change="elegir(t.id)"
                        />
                        <span class="min-w-0 flex-1 text-sm">
                            <span class="block font-medium text-gray-800 dark:text-gray-100">#{{ t.id }} · {{ t.subject }}</span>
                            <span class="mt-0.5 flex flex-wrap items-center gap-2 text-xs text-gray-500 dark:text-gray-400">
                                <span :class="groupBadgeClass(t.status_group)">{{ t.status_label }}</span>
                                <span v-if="t.sectorial">{{ t.sectorial.name }}</span>
                                <span v-if="t.children_count">{{ t.children_count }} asociado{{ t.children_count === 1 ? '' : 's' }}</span>
                                <span>{{ ageInfo(t.created_at).texto }}</span>
                            </span>
                        </span>
                    </label>
                </li>
            </ul>
            <p v-else class="mt-2 rounded-lg bg-slate-50 p-3 text-sm text-slate-600 dark:bg-gray-900/40 dark:text-slate-300">
                {{ esDuplicado
                    ? 'Este cliente no tiene otro ticket abierto.'
                    : (todos ? 'No hay incidentes masivos activos.' : 'No hay incidentes masivos activos en la red de este cliente.') }}
            </p>

            <!-- El cliente puede no tener la red cargada en la ficha. -->
            <button
                v-if="!esDuplicado && !todos"
                type="button"
                class="mt-2 text-xs font-medium text-blue-600 hover:underline dark:text-blue-400"
                data-testid="link-show-all"
                @click="todos = true; cargar()"
            >
                Ver todos los incidentes activos
            </button>

            <!-- El original puede estar ya cerrado: entonces no sale en la lista. -->
            <div v-if="esDuplicado" class="mt-3">
                <label class="block text-xs font-medium text-gray-600 dark:text-gray-400">
                    {{ opciones.length ? 'O escribe su número' : 'Escribe el número del ticket original' }}
                    <input
                        type="number"
                        min="1"
                        step="1"
                        onwheel="this.blur()"
                        placeholder="Ej: 1520"
                        :value="escrito"
                        data-testid="link-number"
                        class="mt-1 w-40 rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm text-gray-800 dark:border-gray-600 dark:bg-gray-900 dark:text-gray-100"
                        @input="escribir($event.target.value)"
                    />
                </label>
            </div>
        </template>
    </div>
</template>

<script setup>
import { ref, computed, watch } from 'vue'
import api from '@/services/api'
import { ageInfo, groupBadgeClass } from '@/utils/ticketStyles'

const props = defineProps({
    /** Id del ticket elegido. */
    modelValue: { type: Number, default: null },
    /** Lo que exige el destino: `duplicate_of_id` o `parent_ticket_id`. */
    vinculo: { type: String, required: true },
    ticketId: { type: [Number, String], required: true },
    userId: { type: [Number, String], default: null },
})

const emit = defineEmits(['update:modelValue'])

const esDuplicado = computed(() => props.vinculo === 'duplicate_of_id')

const opciones = ref([])
const cargando = ref(false)
const error = ref('')
const todos = ref(false)
const escrito = ref('')

const elegir = (id) => {
    escrito.value = ''
    emit('update:modelValue', id)
}

const escribir = (valor) => {
    escrito.value = valor
    const n = Number(valor)
    emit('update:modelValue', Number.isInteger(n) && n > 0 ? n : null)
}

const cargar = async () => {
    cargando.value = true
    error.value = ''
    try {
        const { data } = await api.support.openFor({
            exclude: props.ticketId,
            ...(props.userId && !todos.value ? { user_id: props.userId } : {}),
        })
        opciones.value = esDuplicado.value ? data.open_tickets : data.active_incidents

        // Con un solo incidente posible no hace falta obligar a un clic más.
        if (!esDuplicado.value && opciones.value.length === 1 && !props.modelValue) elegir(opciones.value[0].id)
    } catch {
        opciones.value = []
        error.value = esDuplicado.value
            ? 'No se pudieron cargar los tickets del cliente. Escribe el número del original.'
            : 'No se pudieron cargar los incidentes. Cierra esta ventana e inténtalo de nuevo.'
    } finally {
        cargando.value = false
    }
}

watch(() => [props.vinculo, props.ticketId], () => {
    todos.value = false
    escrito.value = ''
    cargar()
}, { immediate: true })
</script>
