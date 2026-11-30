<script setup lang="ts">
import { useRandomQuote } from './useRandomQuote';
import QuoteCard from './QuoteCard.vue';
import AppButton from '../../components/ui/AppButton.vue';
import FieldErrors from '../../components/ui/FieldErrors.vue';
const props = defineProps<{ characterId?: number; linkAuthor?: boolean }>();
const { quote, error, loading, busy, repeated, remaining, draw } = useRandomQuote(
  props.characterId,
);
</script>
<template>
  <div class="min-w-0">
    <QuoteCard
      :quote="quote || undefined"
      :character="quote?.character.name"
      :character-id="
        linkAuthor !== false && characterId === undefined ? quote?.character.id : undefined
      "
      :empty-message="
        quote === null ? 'Nenhuma citação em português sem spoiler disponível.' : undefined
      "
      ><p v-if="loading" role="status" class="mt-4 text-sm text-muted">Carregando citação…</p>
      <FieldErrors :error="error" />
      <p v-if="repeated && quote" role="status" class="mt-4 text-sm text-muted">
        O sorteio retornou a mesma citação.
      </p>
      <AppButton class="mt-5" type="button" :disabled="busy" @click="draw">{{
        remaining
          ? `Aguarde ${remaining}s`
          : busy
            ? 'Carregando…'
            : quote
              ? 'Outra citação'
              : error || quote === null
                ? 'Tentar novamente'
                : 'Sortear citação'
      }}</AppButton></QuoteCard
    >
  </div>
</template>
