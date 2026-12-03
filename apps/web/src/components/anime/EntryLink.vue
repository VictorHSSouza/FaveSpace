<script setup lang="ts">
import type { RouteLocationRaw } from 'vue-router';

defineProps<{ to: RouteLocationRaw; title: string }>();
</script>

<!-- Link que cobre o item inteiro; ações internas usam z-20 para continuar clicáveis. -->
<template>
  <RouterLink
    :to="to"
    :aria-label="`Ver detalhes de ${title}`"
    class="absolute inset-0 z-10 rounded-[inherit] focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-brand-strong"
  />
</template>
