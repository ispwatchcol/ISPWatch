<template>
    <!-- Cuántos servicios dejó sin servicio un incidente masivo, y si la cifra es
         estimada o confirmada (KAN-129 R2b). Van juntas: una cantidad sin decir
         de dónde sale no le sirve al tablero. La usan el alta y el detalle. -->
    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300">
            Servicios afectados
            <input
                type="number"
                min="0"
                step="1"
                max="1000000"
                onwheel="this.blur()"
                placeholder="Ej: 120"
                :value="modelValue.affected_services ?? ''"
                data-testid="affected-services"
                class="mt-1 w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm text-gray-800 focus:outline-none focus:ring-2 focus:ring-blue-500 dark:border-gray-600 dark:bg-gray-700 dark:text-white"
                @input="cambiarCifra($event.target.value)"
            />
        </label>

        <div>
            <p class="text-sm font-medium text-gray-700 dark:text-gray-300">La cifra es…</p>
            <div class="mt-1 grid grid-cols-2 gap-1">
                <button
                    v-for="b in BASES"
                    :key="b.code"
                    type="button"
                    :disabled="modelValue.affected_services === null"
                    :data-testid="`affected-basis-${b.code}`"
                    class="rounded-lg border px-2 py-2 text-sm font-medium transition disabled:cursor-not-allowed disabled:opacity-40"
                    :class="modelValue.affected_services_basis === b.code
                        ? 'border-blue-600 bg-blue-600 text-white'
                        : 'border-gray-300 text-gray-700 hover:bg-gray-50 dark:border-gray-600 dark:text-gray-200 dark:hover:bg-gray-700'"
                    @click="emit('update:modelValue', { ...modelValue, affected_services_basis: b.code })"
                >
                    {{ b.label }}
                </button>
            </div>
        </div>

        <p v-if="error" class="text-sm text-red-500 sm:col-span-2">{{ error }}</p>
    </div>
</template>

<script setup>
const BASES = [
    { code: 'estimado', label: 'Estimada' },
    { code: 'confirmado', label: 'Confirmada' },
]

const props = defineProps({
    /** `{ affected_services, affected_services_basis }`, los dos o ninguno. */
    modelValue: { type: Object, required: true },
    error: { type: String, default: '' },
})

const emit = defineEmits(['update:modelValue'])

const cambiarCifra = (valor) => {
    const n = valor === '' ? null : Math.trunc(Number(valor))
    const cifra = Number.isFinite(n) ? n : null

    emit('update:modelValue', {
        affected_services: cifra,
        // Al abrir el incidente casi siempre es una estimación.
        affected_services_basis: cifra === null ? null : (props.modelValue.affected_services_basis ?? 'estimado'),
    })
}
</script>
