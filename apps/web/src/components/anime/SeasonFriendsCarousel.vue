<script setup lang="ts">
import { computed } from 'vue';
import { seasonApi } from '@/api';
import type { SeasonFriendsItem } from '@/api/types';
import { useAsync } from '@/composables/useAsync';
import { formatScore, seasonLabel, workTitle } from '@/lib/format';
import { animeRoute } from '@/lib/library';
import CoverImage from '@/components/ui/CoverImage.vue';
import CoverCarousel from '@/components/ui/CoverCarousel.vue';
import UserAvatar from '@/components/ui/UserAvatar.vue';

const season = useAsync((signal) => seasonApi.friends(signal));

const title = computed(() => {
  const data = season.data.value;
  if (!data) return '';
  return data.mode === 'season'
    ? `${seasonLabel(data.season, data.year)} entre quem você segue`
    : 'O que quem você segue está assistindo';
});
const verb = computed(() =>
  season.data.value?.mode === 'season' ? 'viram ou veem' : 'assistindo',
);

/** "Marina", "Marina e Lucas", "Marina, Lucas e +3". */
function people(item: SeasonFriendsItem) {
  const names = item.people.slice(0, 2).map((person) => person.name.split(' ')[0]);
  const rest = item.people_count - names.length;
  if (rest > 0) return `${names.join(', ')} e +${rest}`;
  return names.join(' e ');
}
// A página do anime no catálogo; sem franquia conhecida, a busca no Explorar.
const animeLink = (item: SeasonFriendsItem) =>
  item.anime.franchise_id
    ? animeRoute(item.anime.franchise_id)
    : { name: 'explore', query: { q: workTitle(item.anime), aba: 'animes' } };
</script>

<!-- Carrossel da temporada: capa, nota média entre amigos e quem está vendo. -->
<template>
  <section v-if="season.data.value?.items.length" class="flex flex-col gap-6">
    <header>
      <h2 class="text-xl font-bold md:text-2xl">{{ title }}</h2>
      <p class="text-sm text-muted">
        A nota é a média de quem você segue; descubra o que está em alta na sua turma.
      </p>
    </header>
    <CoverCarousel
      v-slot="{ item }"
      :items="season.data.value.items"
      :item-key="(item) => item.anime.id"
      :label="title"
      :interval="0"
    >
      <RouterLink
        :to="animeLink(item)"
        class="group flex h-full flex-col gap-3 rounded-xl focus-ring"
      >
        <div class="relative aspect-2/3 overflow-hidden rounded-xl border-2 border-line bg-hover">
          <CoverImage
            :src="item.anime.image"
            :alt="workTitle(item.anime)"
            class="size-full text-2xl transition-transform duration-300 group-hover:scale-105"
          />
          <span
            v-if="item.average_score != null"
            class="absolute end-2 top-2 rounded-full bg-black/75 px-2 py-0.5 text-sm font-bold text-brand-bright tabular-nums"
            :title="`Média de ${item.people_count} pessoa(s)`"
          >
            ★ {{ formatScore(item.average_score) }}
          </span>
        </div>
        <div class="flex min-w-0 flex-col gap-2">
          <p class="line-clamp-2 leading-snug font-semibold group-hover:text-accent">
            {{ workTitle(item.anime) }}
          </p>
          <div class="flex items-center gap-2">
            <div class="flex -space-x-2">
              <UserAvatar
                v-for="person in item.people.slice(0, 3)"
                :key="person.id"
                :name="person.name"
                :src="person.avatar"
                size="sm"
                class="size-7! rounded-full! border-canvas! text-xs!"
              />
            </div>
            <p class="min-w-0 truncate text-xs text-muted">{{ people(item) }} · {{ verb }}</p>
          </div>
        </div>
      </RouterLink>
    </CoverCarousel>
  </section>
</template>
