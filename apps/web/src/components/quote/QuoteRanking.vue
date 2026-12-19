<script setup lang="ts">
import { ref } from 'vue';
import { characterApi } from '@/api';
import { useAsync } from '@/composables/useAsync';
import { useSession } from '@/composables/useSession';
import BaseButton from '@/components/ui/BaseButton.vue';
import QuoteCard from '@/components/anime/QuoteCard.vue';
import SuggestQuoteDialog from './SuggestQuoteDialog.vue';

// Mais curtidas da semana; se a semana estiver parada, as mais curtidas de sempre.
const ranking = useAsync(async (signal) => {
  const week = await characterApi.quoteRanking('week', 4, signal);
  if (week.length) return { title: 'Citações mais curtidas da semana', quotes: week };
  return {
    title: 'Citações mais curtidas',
    quotes: await characterApi.quoteRanking('all', 4, signal),
  };
});
const { user, isVerified } = useSession();
const suggesting = ref(false);
</script>

<!-- Ranking de citações por curtidas. Some quando ninguém curtiu nada ainda. -->
<template>
  <section v-if="ranking.data.value?.quotes.length" class="flex flex-col gap-5">
    <header class="flex flex-wrap items-end justify-between gap-3">
      <div>
        <h2 class="text-xl font-bold">{{ ranking.data.value.title }}</h2>
        <p class="text-sm text-muted">
          Curta as frases que marcaram você, ou sugira uma que esteja faltando.
        </p>
      </div>
      <BaseButton
        v-if="user"
        icon="quote"
        variant="outline"
        size="sm"
        :disabled="!isVerified"
        :title="isVerified ? undefined : 'Confirme seu e-mail para sugerir'"
        @click="suggesting = true"
      >
        Sugerir citação
      </BaseButton>
    </header>
    <ul class="grid gap-4 lg:grid-cols-2">
      <li v-for="quote in ranking.data.value.quotes" :key="quote.id">
        <QuoteCard :quote="quote" />
      </li>
    </ul>
    <SuggestQuoteDialog v-if="suggesting" :open="suggesting" @close="suggesting = false" />
  </section>
</template>
