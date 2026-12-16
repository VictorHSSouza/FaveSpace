<script setup lang="ts">
defineProps<{ title: string; hint?: string }>();
</script>

<!-- Uma linha das configurações: o que é, uma explicação curta e a ação ao lado. -->
<template>
  <div class="flex items-center justify-between gap-5 border-b border-line py-4 last:border-b-0">
    <div class="min-w-0">
      <p class="font-semibold">{{ title }}</p>
      <p class="text-sm wrap-break-word text-muted">
        <slot name="hint">{{ hint }}</slot>
      </p>
    </div>
    <div class="shrink-0"><slot /></div>
  </div>
</template>
