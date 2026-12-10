<template>
  <!-- Una tarjeta por tema del formulario del router (Nuevo y Editar). El
       encabezado dice qué se configura ahí; `actions` deja un interruptor o
       un botón a la derecha del título (p. ej. encender la facturación). -->
  <section
    :id="id"
    :aria-labelledby="`${id}-title`"
    class="scroll-mt-6 rounded-2xl border border-gray-200 bg-white shadow-sm dark:border-gray-700/70 dark:bg-gray-800"
  >
    <header
      class="flex flex-wrap items-start justify-between gap-3 px-5 pt-5 sm:px-6"
      :class="$slots.default ? 'pb-4 border-b border-gray-100 dark:border-gray-700/60' : 'pb-5'"
    >
      <div class="flex min-w-0 items-start gap-3">
        <span
          class="mt-0.5 flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-blue-50 text-blue-600 dark:bg-blue-500/10 dark:text-blue-400"
          aria-hidden="true"
        >
          <slot name="icon" />
        </span>
        <div class="min-w-0">
          <h2 :id="`${id}-title`" class="text-base font-semibold text-gray-900 dark:text-gray-100">{{ title }}</h2>
          <p v-if="description" class="mt-0.5 max-w-2xl text-sm text-gray-500 dark:text-gray-400">{{ description }}</p>
        </div>
      </div>
      <slot name="actions" />
    </header>

    <div v-if="$slots.default" class="px-5 py-5 sm:px-6">
      <slot />
    </div>
  </section>
</template>

<script setup>
defineProps({
  id: { type: String, required: true },
  title: { type: String, required: true },
  description: { type: String, default: '' },
})
</script>
