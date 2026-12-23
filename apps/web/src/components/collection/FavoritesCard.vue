<script setup lang="ts">
import { computed } from 'vue';
import { favoritesApi } from '@/api';
import type { FavoritesSummary } from '@/api/types';
import { useAsync } from '@/composables/useAsync';
import { favoritesAudience, favoritesRoute, favoritesSummaryText } from '@/lib/favorites';
import AppIcon from '@/components/ui/AppIcon.vue';
import CoverMosaic from './CoverMosaic.vue';

/** No perfil de outra pessoa o resumo já veio com as coleções dela. */
const props = defineProps<{ ownerId?: number; shared?: FavoritesSummary }>();
const own = useAsync(async (signal) =>
  props.shared ? undefined : await favoritesApi.summary(signal),
);
const summary = computed(() => props.shared ?? own.data.value);
const covers = computed(() => summary.value?.covers ?? []);
const isPrivate = computed(() => (summary.value?.visibility ?? 'private') === 'private');
</script>

<!-- Coleção automática com o que a pessoa favoritou. Não dá para apagar nem renomear; quem vê é ela quem escolhe. -->
<template>
  <article class="group relative flex h-full lift flex-col gap-3 card p-3">
    <div class="relative">
      <CoverMosaic :covers="covers">
        <AppIcon v-if="!own.loading.value" name="heart" class="size-12" />
      </CoverMosaic>
      <span
        v-if="covers.length"
        class="absolute start-2 top-2 grid size-9 place-items-center rounded-full bg-black/75 text-red-500"
      >
        <AppIcon name="heart" class="size-5" solid />
      </span>
    </div>
    <div class="flex min-w-0 flex-col gap-1 px-1">
      <p class="flex items-center gap-1.5 text-xs font-bold tracking-widest text-accent uppercase">
        <template v-if="shared">Animes e personagens</template>
        <template v-else>
          <AppIcon v-if="isPrivate" name="lock" class="size-3.5!" />
          {{ favoritesAudience(summary?.visibility) }}
        </template>
      </p>
      <h3 class="leading-snug font-bold text-ink-strong">
        <RouterLink
          :to="favoritesRoute('animes', ownerId)"
          class="transition-colors group-hover:text-accent after:absolute after:inset-0 after:rounded-[inherit] focus:outline-none"
        >
          Favoritos
        </RouterLink>
      </h3>
      <p v-if="summary" class="text-xs text-muted">
        {{ favoritesSummaryText(summary) }}
      </p>
    </div>
    <span
      class="pointer-events-none absolute inset-0 rounded-[inherit] ring-brand-strong ring-inset group-focus-within:ring-2"
      aria-hidden="true"
    />
  </article>
</template>
