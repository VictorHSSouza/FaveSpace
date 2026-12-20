<script setup lang="ts">
defineProps<{ title: string; subtitle?: string }>();
</script>

<!-- Cabeçalho compacto das telas de administração: título à esquerda, ações principais à direita. -->
<template>
  <header class="flex flex-col gap-4 py-6 sm:flex-row sm:items-end sm:justify-between">
    <div class="min-w-0">
      <p class="text-xs font-bold tracking-widest text-accent uppercase">Administração</p>
      <h1 class="text-2xl font-bold text-ink-strong md:text-3xl">{{ title }}</h1>
      <p v-if="subtitle" class="mt-1 text-sm text-muted">{{ subtitle }}</p>
    </div>
    <div v-if="$slots.default" class="flex shrink-0 flex-wrap gap-2">
      <slot />
    </div>
  </header>
</template>
