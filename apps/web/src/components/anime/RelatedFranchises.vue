<script setup lang="ts">
import type { RelatedFranchise } from '@/api/types';
import { workTitle } from '@/lib/format';
import { animeRoute } from '@/lib/library';
import { relatedMeta, relationLabel } from '@/lib/seasons';
import CoverImage from '@/components/ui/CoverImage.vue';

/**
 * Outras franquias ligadas a esta (Boruto para Naruto, Horizontes para Pokémon): cada uma leva à
 * página do anime, que já manda para a biblioteca de quem a tem.
 */
defineProps<{ franchises: RelatedFranchise[] }>();
</script>

<template>
  <section v-if="franchises.length" class="flex flex-col gap-4" aria-labelledby="related-title">
    <h2 id="related-title" class="text-2xl font-bold">Franquias relacionadas</h2>
    <ul class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
      <li v-for="franchise in franchises" :key="franchise.id">
        <RouterLink
          :to="animeRoute(franchise.id)"
          class="flex h-full items-stretch gap-4 card border focus-ring transition-colors hover:bg-hover"
        >
          <CoverImage
            :src="franchise.image"
            :alt="workTitle(franchise)"
            class="w-16 shrink-0 rounded-s-[10px]"
          />
          <span class="flex min-w-0 flex-1 flex-col justify-center gap-1 py-3 pe-4">
            <span class="text-xs font-semibold tracking-widest text-accent uppercase">
              {{ relationLabel(franchise.relation) }}
            </span>
            <span class="font-bold text-ink-strong">{{ workTitle(franchise) }}</span>
            <span v-if="relatedMeta(franchise)" class="text-xs text-muted">
              {{ relatedMeta(franchise) }}
            </span>
          </span>
        </RouterLink>
      </li>
    </ul>
  </section>
</template>
