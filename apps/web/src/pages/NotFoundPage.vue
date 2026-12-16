<script setup lang="ts">
import BaseButton from '@/components/ui/BaseButton.vue';
</script>

<template>
  <section class="flex min-h-[60dvh] flex-col items-start justify-center gap-6 page-x py-16">
    <p class="text-sm font-bold tracking-widest text-accent">ERRO 404</p>
    <h1 class="text-2xl font-bold text-ink-strong md:text-4xl">Página não encontrada.</h1>
    <p class="text-muted">O endereço pode ter mudado ou o conteúdo não está mais disponível.</p>
    <BaseButton to="/">Voltar para a Home</BaseButton>
  </section>
</template>
