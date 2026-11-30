<script setup lang="ts">
import BrandMark from '../components/ui/BrandMark.vue';
</script>
<template>
  <footer class="mt-16 grid gap-8 border-t border-line py-10 text-sm sm:grid-cols-[2fr_1fr_1fr]">
    <div>
      <BrandMark />
      <p class="mt-3 max-w-sm text-muted">
        Sua biblioteca, suas avaliações e as pessoas que compartilham seus interesses.
      </p>
    </div>
    <nav aria-label="Plataforma" class="flex flex-col items-start gap-3">
      <RouterLink class="text-muted hover:text-accent" to="/inicio">Início</RouterLink>
      <RouterLink class="text-muted hover:text-accent" to="/minha-lista">Minha lista</RouterLink>
    </nav>
  </footer>
</template>
