<script setup lang="ts">
import { ref } from 'vue';
import { useCharacterQuotes } from './queries';
import QuoteCard from './QuoteCard.vue';
import RandomQuote from './RandomQuote.vue';
import AsyncState from '../../components/ui/AsyncState.vue';
import PaginationBar from '../../components/ui/PaginationBar.vue';
const props = defineProps<{ id: number; name: string }>();
const currentPage = ref(1);
const quotes = useCharacterQuotes(props.id, currentPage);
</script>
<template>
  <section aria-label="Citações do personagem">
    <h2 class="mb-6 text-2xl font-bold">Citações</h2>
    <AsyncState
      :loading="quotes.isPending.value"
      :error="quotes.error.value"
      :empty="!quotes.data.value?.data.length"
      empty-title="Nenhuma citação cadastrada para este personagem"
      @retry="quotes.refetch()"
      ><RandomQuote :key="id" :character-id="id" class="mb-6" />
      <div class="grid gap-5 lg:grid-cols-2">
        <QuoteCard
          v-for="quote in quotes.data.value?.data"
          :key="quote.id"
          :quote="quote"
          :character="name"
        />
      </div>
      <PaginationBar :meta="quotes.data.value?.meta" @change="currentPage = $event"
    /></AsyncState>
  </section>
</template>
