<template>
  <!-- Interruptor del formulario del router. `card` lo enmarca con su título y
       su explicación (opciones adicionales); sin `card` queda en línea, para
       el encabezado de una sección. Es un checkbox real: se enfoca con Tab y
       se cambia con la barra espaciadora. -->
  <label
    class="flex cursor-pointer items-center justify-between gap-4 transition-colors"
    :class="card
      ? ['rounded-xl border p-3.5', modelValue
          ? 'border-blue-500/70 bg-blue-50/60 dark:border-blue-500/60 dark:bg-blue-500/10'
          : 'border-gray-200 hover:border-gray-300 dark:border-gray-700 dark:hover:border-gray-600']
      : ''"
  >
    <span class="min-w-0 text-sm">
      <span class="block font-medium text-gray-800 dark:text-gray-100">{{ title }}</span>
      <span v-if="description" class="mt-0.5 block text-xs text-gray-500 dark:text-gray-400">{{ description }}</span>
    </span>

    <input
      type="checkbox"
      class="peer sr-only"
      :checked="modelValue"
      :data-testid="testid || undefined"
      @change="$emit('update:modelValue', $event.target.checked)"
    />
    <span
      aria-hidden="true"
      class="relative inline-flex h-6 w-11 shrink-0 items-center rounded-full transition-colors
             peer-focus-visible:ring-2 peer-focus-visible:ring-blue-500 peer-focus-visible:ring-offset-2
             dark:peer-focus-visible:ring-offset-gray-800"
      :class="modelValue ? 'bg-blue-600' : 'bg-gray-300 dark:bg-gray-600'"
    >
      <span
        class="absolute left-0.5 top-0.5 h-5 w-5 rounded-full bg-white shadow transition-transform motion-reduce:transition-none"
        :class="modelValue ? 'translate-x-5' : 'translate-x-0'"
      />
    </span>
  </label>
</template>

<script setup>
defineProps({
  modelValue: { type: Boolean, default: false },
  title: { type: String, required: true },
  description: { type: String, default: '' },
  card: { type: Boolean, default: false },
  testid: { type: String, default: '' },
})
defineEmits(['update:modelValue'])
</script>
