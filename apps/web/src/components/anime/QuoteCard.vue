<script setup lang="ts">
import type { Quote } from '@/api/types';
import { vReveal } from '@/lib/reveal';

defineProps<{ quote: Quote }>();
</script>

<!-- As partes da citação entram em sequência depois do card: aspas, texto e autor. -->
<template>
  <div class="@container flex items-center card px-8 py-10">
    <figure class="flex w-full flex-col items-start gap-4 @md:flex-row @md:gap-6">
      <span
        v-reveal="5"
        class="shrink-0 pt-12 font-serif text-9xl leading-0 text-accent @md:pt-4 @md:leading-[0.5]"
        aria-hidden="true"
        >“</span
      >
      <div>
        <blockquote v-reveal="7" class="mb-3 font-serif text-xl leading-tight whitespace-pre-line">
          {{ quote.text }}
        </blockquote>
        <figcaption v-reveal="9" class="text-sm text-muted">{{ quote.character.name }}</figcaption>
      </div>
    </figure>
  </div>
</template>
