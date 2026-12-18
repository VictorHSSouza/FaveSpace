<script setup lang="ts">
withDefaults(defineProps<{ tone?: 'error' | 'success' }>(), { tone: 'error' });
</script>

<!-- Caixa de mensagem dos formulários (erro geral ou confirmação). -->
<template>
  <div
    class="rounded-md border p-3 text-sm"
    :class="
      tone === 'error'
        ? 'border-red-500/30 bg-red-500/10 text-red-700 dark:text-red-300'
        : 'border-brand-strong/40 bg-brand/15 text-brand-800 dark:text-brand-200'
    "
    :role="tone === 'error' ? 'alert' : 'status'"
  >
    <slot />
  </div>
</template>
