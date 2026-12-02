<script setup lang="ts">
import { computed } from 'vue';
import { characterApi, favoritesApi, libraryApi } from '@/api';
import { useAsync } from '@/composables/useAsync';
import { originTitle, workTitle } from '@/lib/format';
import { characterRoute, entryRoute, entryView } from '@/lib/library';
import { vReveal } from '@/lib/reveal';
import { bannerYear } from '@/lib/recap';
import BaseButton from '@/components/ui/BaseButton.vue';
import CoverCarousel from '@/components/ui/CoverCarousel.vue';
import SectionHeader from '@/components/ui/SectionHeader.vue';
import AsyncState from '@/components/ui/AsyncState.vue';
import SkeletonGrid from '@/components/ui/SkeletonGrid.vue';
import CoverCard from '@/components/anime/CoverCard.vue';
import CharacterCard from '@/components/anime/CharacterCard.vue';
import RandomQuote from '@/components/anime/RandomQuote.vue';
import HeroShowcase, { type Slide } from '@/components/anime/HeroShowcase.vue';
import SeasonFriendsCarousel from '@/components/anime/SeasonFriendsCarousel.vue';
import RecapBanner from '@/components/recap/RecapBanner.vue';

// Requisições independentes: cada bloco carrega e falha sozinho.
const top = useAsync((signal) => libraryApi.list(1, { sort: 'score', order: 'desc' }, signal));
const favorites = useAsync(favoritesApi.catalog);
const perfect = useAsync((signal) => libraryApi.count({ score_min: 10, score_max: 10 }, signal));
const entriesByFranchise = computed(
  () => new Map(top.data.value?.data.map((entry) => [entry.franchise_id, entry])),
);
const favoriteCards = computed(() =>
  (favorites.data.value?.data ?? []).flatMap(({ id, type, target }) => {
    if (!target || type === 'list') return [];
    const entry = type === 'franchise' ? entriesByFranchise.value.get(target.id) : undefined;
    const title = entry ? workTitle(entry.franchise) : target.title;
    return [
      {
        ...target,
        key: id,
        title,
        score: entry?.score,
        to: entry ? entryRoute(entry.id) : { name: 'explore', query: { q: title, aba: 'animes' } },
      },
    ];
  }),
);
const characters = useAsync((signal) =>
  characterApi.library(1, { sort: 'score', order: 'desc' }, signal),
);
const showRecap = bannerYear() !== null;

const rated = computed(() =>
  (top.data.value?.data ?? [])
    .filter((entry) => entry.score != null)
    .map((entry) => entryView(entry)),
);
const featured = computed<Slide | undefined>(() => {
  const entry = rated.value[0];
  return entry && { ...entry, key: `entry-${entry.id}`, label: 'Seu destaque' };
});
const counters = computed(() => [
  { value: top.data.value?.meta.total, label: 'animes salvos' },
  { value: favorites.data.value?.meta.total, label: 'favoritos' },
  { value: perfect.data.value, label: 'notas 10' },
]);
</script>

<template>
  <section class="@container flex flex-col divide-y divide-line page-x py-12 md:py-16">
    <!-- Hero -->
    <div
      class="flex flex-col-reverse items-center justify-around gap-12 pb-16 @min-[680px]:flex-row @min-[680px]:gap-16"
    >
      <div class="flex max-w-[400px] min-w-0 flex-col gap-8 lg:max-w-[550px] 2xl:max-w-[700px]">
        <div class="flex flex-col gap-3">
          <p class="text-sm font-bold text-accent">✦ seu espaço para favoritos</p>
          <h1 class="text-4xl font-bold md:text-5xl lg:text-6xl xl:text-7xl">
            <span class="block text-ink-strong">O que você ama</span>
            <span class="block text-slate-600 dark:text-gray-600">fala por você.</span>
          </h1>
          <p class="sm:text-base lg:text-lg">
            Monte sua biblioteca de animes, dê notas, crie tiers, escreva reviews e descubra o gosto
            de outras pessoas.
          </p>
        </div>
        <div class="flex flex-wrap gap-4">
          <BaseButton to="/biblioteca">Montar minha biblioteca</BaseButton>
          <BaseButton to="/explorar" variant="outline">Explorar Animes</BaseButton>
        </div>
        <dl class="flex flex-wrap gap-8 text-xs text-gray-600">
          <div v-for="counter in counters" :key="counter.label" class="flex gap-1">
            <dt class="order-2">{{ counter.label }}</dt>
            <dd class="font-semibold text-ink-strong">{{ counter.value ?? '–' }}</dd>
          </div>
        </dl>
      </div>

      <HeroShowcase :featured="featured" :loading="top.loading.value" />
    </div>

    <!-- Retrospectiva do ano (só em dezembro e janeiro) -->
    <div v-if="showRecap" class="py-8"><RecapBanner /></div>

    <!-- O que a turma está vendo (some se ninguém que você segue estiver vendo nada) -->
    <SeasonFriendsCarousel class="py-8" />

    <!-- Favoritos do catálogo -->
    <div class="flex flex-col gap-8 py-8 md:gap-12">
      <SectionHeader title="Animes Favoritos" />
      <AsyncState
        :loading="favorites.loading.value"
        :error="favorites.error.value"
        :empty="!favoriteCards.length"
        @retry="favorites.reload"
      >
        <template #loading><SkeletonGrid :count="5" /></template>
        <template #empty>
          Você ainda não favoritou animes.
          <RouterLink to="/explorar" class="font-semibold text-accent hover:underline">
            Explore animes
          </RouterLink>
          e encontre seus favoritos.
        </template>
        <CoverCarousel
          v-slot="{ item: entry, index }"
          :items="favoriteCards.slice(0, 15)"
          :item-key="(entry) => entry.key"
          label="Animes favoritos"
        >
          <CoverCard
            v-reveal="index"
            :title="entry.title"
            :image="entry.image"
            :to="entry.to"
            :score="entry.score"
            score-label="Minha nota"
          />
        </CoverCarousel>
      </AsyncState>
    </div>

    <!-- Personagens + citação -->
    <div class="flex flex-col gap-8 py-8 md:gap-12">
      <SectionHeader title="Personagens Favoritos" to="/personagens" />
      <div class="grid gap-4 lg:grid-cols-[7fr_4fr]">
        <AsyncState
          :loading="characters.loading.value"
          :error="characters.error.value"
          :empty="!characters.data.value?.data.length"
          empty-text="Nenhum personagem na sua biblioteca ainda."
          @retry="characters.reload"
        >
          <template #loading><SkeletonGrid :count="4" item-class="h-24" /></template>
          <div
            class="grid grid-cols-[repeat(auto-fill,minmax(min(100%,250px),1fr))] content-start gap-4"
          >
            <CharacterCard
              v-for="(entry, index) in characters.data.value?.data.slice(0, 6)"
              :key="entry.id"
              v-reveal="index"
              :name="entry.character.name"
              :subtitle="originTitle(entry.character) || entry.character.name_kanji"
              :image="entry.character.image"
              :score="entry.score"
              :to="characterRoute(entry.character_id)"
            />
          </div>
        </AsyncState>
        <div>
          <RandomQuote v-reveal="3" />
        </div>
      </div>
    </div>
  </section>
</template>
