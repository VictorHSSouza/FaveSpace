<script setup lang="ts">
import { computed, ref } from 'vue';
import type { Quote } from '@/api/types';
import { useSession } from '@/composables/useSession';
import { originTitle, quoteAuthor } from '@/lib/format';
import { characterRoute } from '@/lib/library';
import { vReveal } from '@/lib/reveal';
import AppIcon from '@/components/ui/AppIcon.vue';
import QuoteLikeButton from '@/components/quote/QuoteLikeButton.vue';
import SuggestQuoteDialog from '@/components/quote/SuggestQuoteDialog.vue';

const props = defineProps<{ quote: Quote }>();
const origin = computed(() => originTitle(props.quote.character));
const { user, isVerified } = useSession();
// Sugerir outra frase sem sair da página; já vem com este personagem, e dá para trocar.
const suggesting = ref(false);
</script>

<!--
  As partes da citação entram em sequência depois do card: aspas, texto e autor.
  O card inteiro leva à página do personagem (mesmo hover dos cards de personagem).
-->
<template>
  <div class="group @container relative flex lift items-center card px-8 py-10">
    <figure class="flex w-full flex-col items-start gap-4 @md:flex-row @md:gap-6">
      <span
        v-reveal="5"
        class="shrink-0 pt-12 font-serif text-9xl leading-0 text-accent @md:pt-4 @md:leading-[0.5]"
        aria-hidden="true"
        >“</span
      >
      <div class="min-w-0 flex-1">
        <blockquote v-reveal="7" class="mb-3 font-serif text-xl leading-tight whitespace-pre-line">
          {{ quote.text }}
        </blockquote>
        <figcaption v-reveal="9" class="text-sm text-muted">
          <RouterLink
            :to="characterRoute(quote.character.id)"
            class="font-semibold text-ink transition-colors group-hover:text-accent after:absolute after:inset-0 after:rounded-[inherit] focus:outline-none"
          >
            {{ quote.character.name }}
          </RouterLink>
          <template v-if="origin">
            em <span class="text-ink">{{ origin }}</span>
          </template>
        </figcaption>
        <div
          v-reveal="11"
          class="mt-3 flex flex-wrap items-center justify-between gap-x-3 gap-y-1 text-xs text-muted"
        >
          <span>Sugerida por {{ quoteAuthor(quote) }}</span>
          <!-- Cartão estreito (celular): os botões ganham a linha toda, com o coração à direita. -->
          <div
            class="-ms-2 -me-2 flex items-center @max-[19rem]:w-full @max-[19rem]:justify-between"
          >
            <button
              v-if="user"
              type="button"
              class="relative z-10 inline-flex items-center gap-1.5 rounded-lg px-2 py-1 text-sm text-muted focus-ring transition-colors hover:bg-hover hover:text-ink disabled:opacity-60"
              :disabled="!isVerified"
              :title="isVerified ? undefined : 'Confirme seu e-mail para sugerir'"
              @click.stop.prevent="suggesting = true"
            >
              <AppIcon name="quote" class="size-5" />
              Sugerir citação
            </button>
            <QuoteLikeButton
              :quote-id="quote.id"
              :count="quote.likes_count"
              :liked="quote.viewer_liked"
            />
          </div>
        </div>
      </div>
    </figure>
    <span
      class="pointer-events-none absolute inset-0 rounded-[inherit] ring-brand-strong ring-inset group-focus-within:ring-2"
      aria-hidden="true"
    />
    <SuggestQuoteDialog
      v-if="suggesting"
      :open="suggesting"
      :character="{
        id: quote.character.id,
        name: quote.character.name,
        name_kanji: quote.character.name_kanji,
        image: quote.character.image,
      }"
      @close="suggesting = false"
    />
  </div>
</template>
