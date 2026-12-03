<script setup lang="ts">
import { characterApi } from '@/api';
import { useAsync } from '@/composables/useAsync';
import QuoteCard from '@/components/anime/QuoteCard.vue';

// Mais curtidas da semana; se a semana estiver parada, as mais curtidas de sempre.
const ranking = useAsync(async (signal) => {
  const week = await characterApi.quoteRanking('week', 4, signal);
  if (week.length) return { title: 'Citações mais curtidas da semana', quotes: week };
  return {
    title: 'Citações mais curtidas',
    quotes: await characterApi.quoteRanking('all', 4, signal),
  };
});
</script>

<!-- Ranking de citações por curtidas. Some quando ninguém curtiu nada ainda. -->
<template>
  <section v-if="ranking.data.value?.quotes.length" class="flex flex-col gap-5">
    <header>
      <h2 class="text-xl font-bold">{{ ranking.data.value.title }}</h2>
      <p class="text-sm text-muted">
        Curta as frases que marcaram você. Dá para sugerir novas na página de cada personagem.
      </p>
    </header>
    <ul class="grid gap-4 lg:grid-cols-2">
      <li v-for="quote in ranking.data.value.quotes" :key="quote.id">
        <QuoteCard :quote="quote" />
      </li>
    </ul>
  </section>
</template>
