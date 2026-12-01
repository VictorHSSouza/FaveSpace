<script setup lang="ts">
defineProps<{ eyebrow: string; title: string; subtitle?: string }>();
</script>

<!-- Cabeçalho das páginas internas (Biblioteca, Explorar, Tiers). -->
<template>
  <div class="flex flex-wrap items-center justify-between gap-8 pb-8">
    <div class="flex flex-col gap-3 font-bold sm:gap-4">
      <p class="text-sm tracking-widest text-accent uppercase">{{ eyebrow }}</p>
      <h1 class="text-3xl text-ink-strong md:text-4xl xl:text-5xl 2xl:text-6xl">{{ title }}</h1>
      <p v-if="subtitle" class="text-xs text-muted sm:text-sm">{{ subtitle }}</p>
    </div>
    <div v-if="$slots.actions" class="flex flex-col gap-3 max-sm:w-full sm:flex-row lg:flex-col">
      <slot name="actions" />
    </div>
  </div>
</template>
