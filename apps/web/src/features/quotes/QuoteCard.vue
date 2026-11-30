<script setup lang="ts">
import { ref, watch } from 'vue';
import type { CharacterQuote } from './types';
import AppButton from '../../components/ui/AppButton.vue';
const props = defineProps<{
  quote?: CharacterQuote;
  character?: string;
  characterId?: number;
  emptyMessage?: string;
}>();
const revealed = ref(false);
watch(
  () => props.quote?.id,
  () => (revealed.value = false),
);
</script>
<template>
  <figure
    class="quote-card flex h-full min-w-0 flex-col justify-center rounded-xl border-2 border-line bg-linear-to-br from-subtle to-selected px-6 py-10 sm:px-8"
  >
    <div class="flex items-start gap-4">
      <span aria-hidden="true" class="shrink-0 pt-5 font-serif text-8xl leading-[.5] text-accent"
        >“</span
      >
      <div class="min-w-0">
        <template v-if="quote"
          ><AppButton v-if="quote.is_spoiler && !revealed" type="button" @click="revealed = true"
            >Revelar citação com spoiler</AppButton
          >
          <div v-else aria-live="polite">
            <blockquote
              class="mb-4 font-serif text-xl leading-snug wrap-anywhere whitespace-pre-wrap sm:text-2xl"
            >
              {{ quote.text }}
            </blockquote>
          </div>
          <figcaption class="mt-4 text-sm text-muted">
            <RouterLink
              v-if="characterId"
              :to="`/personagens/${characterId}`"
              class="hover:text-accent"
              >{{ character }}</RouterLink
            ><span v-else>{{ character }}</span
            ><span class="mt-2 block text-xs">{{ quote.language }}</span>
          </figcaption></template
        ><template v-else
          ><h3 class="font-serif text-2xl">Citação aleatória</h3>
          <p v-if="emptyMessage" role="status" class="mt-4 text-sm text-muted">
            {{ emptyMessage }}
          </p></template
        ><slot />
      </div>
    </div>
  </figure>
</template>
