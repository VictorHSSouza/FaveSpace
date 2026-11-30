<script setup lang="ts">
import { useFeaturedQuote } from './useFeaturedQuote';
import QuoteCard from './QuoteCard.vue';
import AppButton from '../../components/ui/AppButton.vue';
import FieldErrors from '../../components/ui/FieldErrors.vue';
const { quote, error, loading, busy, available, noAlternative, remaining, another } =
  useFeaturedQuote();
</script>
<template>
  <div class="min-w-0">
    <QuoteCard
      :quote="quote || undefined"
      :character="quote?.character.name"
      :character-id="quote?.character.id"
      :work="quote?.work?.title_english || quote?.work?.title"
      :unavailable="!available"
      ><p v-if="loading" role="status" class="mt-4 text-sm text-muted">Carregando citação…</p>
      <FieldErrors :error="error" />
      <p v-if="noAlternative" role="status" class="mt-4 text-sm text-muted">
        Não há outra citação disponível neste idioma.
      </p>
      <AppButton v-if="available" class="mt-5" type="button" :disabled="busy" @click="another">{{
        remaining
          ? `Aguarde ${remaining}s`
          : busy
            ? 'Carregando…'
            : quote
              ? 'Outra citação'
              : 'Tentar novamente'
      }}</AppButton></QuoteCard
    >
  </div>
</template>
