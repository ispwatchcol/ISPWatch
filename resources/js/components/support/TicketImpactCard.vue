<template>
    <!-- Afectación de un incidente masivo (KAN-129 R2b · F1-16): qué cayó, a
         cuántos servicios y por cuánto tiempo. Los CONTACTOS (quienes llamaron)
         van aparte de los SERVICIOS AFECTADOS: un nodo con 120 clientes puede
         generar 15 llamadas. -->
    <div class="rounded-xl bg-white p-5 shadow-md dark:bg-gray-800" data-testid="impact-card">
        <div class="mb-3 flex items-center justify-between gap-2">
            <h3 class="text-base font-bold text-gray-800 dark:text-white">Afectación</h3>
            <button
                v-if="puedeEditar && !editando"
                type="button"
                class="text-xs font-medium text-blue-600 hover:underline dark:text-blue-400"
                data-testid="impact-edit"
                @click="abrir"
            >
                {{ impacto.affected_services === null ? 'Registrar la cifra' : 'Corregir la cifra' }}
            </button>
        </div>

        <p v-if="sectorial" class="mb-3 text-sm text-gray-800 dark:text-gray-100">
            <v-icon name="bi-broadcast" class="mr-1 inline h-4 w-4 text-gray-400" />
            <strong>{{ sectorial.name }}</strong>
            <span class="text-gray-500 dark:text-gray-400"> · {{ networkElementLabel(sectorial.element_type) }}</span>
        </p>

        <form v-if="editando" class="mb-3 space-y-3 rounded-lg border border-gray-200 p-3 dark:border-gray-700" data-testid="impact-form" @submit.prevent="guardar">
            <AffectedServicesFields v-model="borrador" :error="error" />
            <div class="flex justify-end gap-2">
                <button type="button" class="rounded-lg px-3 py-1.5 text-sm text-gray-600 hover:bg-gray-100 dark:text-gray-300 dark:hover:bg-gray-700" @click="editando = false">
                    Cancelar
                </button>
                <button type="submit" :disabled="guardando" class="rounded-lg bg-blue-600 px-3 py-1.5 text-sm font-semibold text-white hover:bg-blue-700 disabled:opacity-50" data-testid="impact-save">
                    {{ guardando ? 'Guardando…' : 'Guardar' }}
                </button>
            </div>
        </form>

        <dl class="space-y-2 text-sm">
            <div class="flex items-baseline justify-between gap-2">
                <dt class="text-gray-500 dark:text-gray-400">Servicios afectados</dt>
                <dd class="text-right font-semibold text-gray-800 dark:text-gray-100" data-testid="impact-services">
                    <template v-if="impacto.affected_services !== null">
                        {{ numero(impacto.affected_services) }}
                        <span class="text-xs font-normal text-gray-500 dark:text-gray-400">({{ impacto.basis }})</span>
                    </template>
                    <span v-else class="font-normal italic text-gray-400">Sin registrar</span>
                </dd>
            </div>
            <div class="flex items-baseline justify-between gap-2">
                <dt class="text-gray-500 dark:text-gray-400">Contactos recibidos</dt>
                <dd class="font-semibold text-gray-800 dark:text-gray-100" data-testid="impact-contacts">{{ numero(impacto.contacts) }}</dd>
            </div>
            <div class="flex items-baseline justify-between gap-2">
                <dt class="text-gray-500 dark:text-gray-400">Duración</dt>
                <dd class="font-semibold text-gray-800 dark:text-gray-100" data-testid="impact-duration">{{ duracion }}</dd>
            </div>
            <div class="flex items-baseline justify-between gap-2 border-t border-gray-100 pt-2 dark:border-gray-700">
                <dt class="text-gray-500 dark:text-gray-400">Minutos-cliente</dt>
                <dd class="font-semibold text-gray-800 dark:text-gray-100" data-testid="impact-customer-minutes">
                    {{ impacto.customer_minutes === null ? '—' : numero(impacto.customer_minutes) }}
                </dd>
            </div>
        </dl>

        <p v-if="impacto.ongoing" class="mt-2 text-xs text-amber-700 dark:text-amber-300" data-testid="impact-ongoing">
            El incidente sigue abierto: la duración y los minutos-cliente son provisionales.
        </p>
    </div>
</template>

<script setup>
import { ref, computed } from 'vue'
import api from '@/services/api'
import AffectedServicesFields from './AffectedServicesFields.vue'
import { networkElementLabel } from '@/utils/ticketStyles'

const props = defineProps({
    ticketId: { type: [Number, String], required: true },
    /** `impact` de `GET /support/{id}/links`. */
    impacto: { type: Object, required: true },
    sectorial: { type: Object, default: null },
    /** Corregir la cifra exige `ticket_edit`; el servidor lo vuelve a comprobar. */
    puedeEditar: { type: Boolean, default: false },
})

const emit = defineEmits(['guardado'])

const editando = ref(false)
const guardando = ref(false)
const error = ref('')
const borrador = ref({ affected_services: null, affected_services_basis: null })

const numero = (n) => Number(n ?? 0).toLocaleString('es-CO')

/** Minutos a algo que se lea: «2 h 05 min», «3 d 4 h». */
const duracion = computed(() => {
    const m = props.impacto.duration_minutes
    if (m === null || m === undefined) return '—'
    if (m < 60) return `${m} min`
    const horas = Math.floor(m / 60)
    if (horas < 24) return m % 60 ? `${horas} h ${m % 60} min` : `${horas} h`
    return horas % 24 ? `${Math.floor(horas / 24)} d ${horas % 24} h` : `${Math.floor(horas / 24)} d`
})

const abrir = () => {
    borrador.value = {
        affected_services: props.impacto.affected_services,
        affected_services_basis: props.impacto.basis,
    }
    error.value = ''
    editando.value = true
}

const guardar = async () => {
    const cifra = borrador.value.affected_services
    if (cifra !== null && !borrador.value.affected_services_basis) {
        error.value = 'Indica si la cifra es estimada o confirmada.'
        return
    }

    guardando.value = true
    error.value = ''
    try {
        await api.support.update(props.ticketId, {
            affected_services: cifra,
            affected_services_basis: cifra === null ? null : borrador.value.affected_services_basis,
        })
        editando.value = false
        emit('guardado')
    } catch (err) {
        const errores = err.response?.data?.errors
        error.value = (errores && Object.values(errores)[0]?.[0])
            || err.response?.data?.message
            || 'No se pudo guardar la cifra.'
    } finally {
        guardando.value = false
    }
}
</script>
