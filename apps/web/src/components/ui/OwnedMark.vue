<script setup lang="ts">
import AppIcon from './AppIcon.vue';
</script>

<!-- "Já está na lista": é só um aviso. Fica fora do botão para ninguém achar que clicar remove. -->
<template>
  <p class="-mb-1 flex items-center gap-1.5 text-sm font-medium text-accent">
    <AppIcon name="check" class="size-4" />
    <slot />
  </p>
</template>
