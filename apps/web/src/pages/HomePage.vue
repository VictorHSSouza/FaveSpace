<script setup lang="ts">
import { computed } from 'vue';
import { characterApi, favoritesApi, libraryApi, recapApi } from '@/api';
import { useAsync } from '@/composables/useAsync';
import { originTitle } from '@/lib/format';
import { characterRoute, entryView } from '@/lib/library';
import { favoritesRoute, favoritesTotal } from '@/lib/favorites';
import { vReveal } from '@/lib/reveal';
import { bannerYear } from '@/lib/recap';
import { useOnboarding } from '@/composables/useOnboarding';
import { useSession } from '@/composables/useSession';
import BaseButton from '@/components/ui/BaseButton.vue';
import CoverCarousel from '@/components/ui/CoverCarousel.vue';
import SectionHeader from '@/components/ui/SectionHeader.vue';
import AsyncState from '@/components/ui/AsyncState.vue';
import SkeletonGrid from '@/components/ui/SkeletonGrid.vue';
import CoverCard from '@/components/anime/CoverCard.vue';
import CharacterCard from '@/components/anime/CharacterCard.vue';
import QuoteCard from '@/components/anime/QuoteCard.vue';
import HeroShowcase, { type Slide } from '@/components/anime/HeroShowcase.vue';
import SeasonFriendsCarousel from '@/components/anime/SeasonFriendsCarousel.vue';
import RecapBanner from '@/components/recap/RecapBanner.vue';
import PrivacyChoiceCard from '@/components/onboarding/PrivacyChoiceCard.vue';
import FirstStepsCard from '@/components/onboarding/FirstStepsCard.vue';

// Requisições independentes: cada bloco carrega e falha sozinho.
const top = useAsync((signal) =>
  libraryApi.list(1, { sort: 'score', order: 'desc', view: 'card' }, signal),
);
const stats = useAsync(async (signal) => {
  const [favorites, perfect] = await Promise.all([
    favoritesApi.summary(signal).then(favoritesTotal),
    libraryApi.count({ score_min: 10, score_max: 10 }, signal),
  ]);
  return { favorites, perfect };
});
const characters = useAsync((signal) =>
  characterApi.library(1, { sort: 'score', order: 'desc' }, signal),
);
const onboarding = useOnboarding();
const session = useSession();
const total = computed(() => top.data.value?.meta.total);
/** Biblioteca sem nenhum anime: a Home convida a começar, em vez de anunciar o que não existe. */
const newcomer = computed(() => total.value === 0);
// O banner só aparece de 15/12 a 15/01, e para quem começou ou concluiu animes naquele ano.
const recapYear = bannerYear();
const recapYears = useAsync((signal) => recapApi.years(signal), { immediate: recapYear !== null });
const showRecap = computed(
  () => recapYear !== null && !!recapYears.data.value?.includes(recapYear),
);
const quote = useAsync((signal) => characterApi.randomQuote(signal));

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
  { value: total.value, label: total.value === 1 ? 'anime salvo' : 'animes salvos' },
  {
    value: stats.data.value?.favorites,
    label: stats.data.value?.favorites === 1 ? 'favorito' : 'favoritos',
    to: favoritesRoute(),
  },
  {
    value: stats.data.value?.perfect,
    label: stats.data.value?.perfect === 1 ? 'nota 10' : 'notas 10',
  },
]);
</script>

<template>
  <section class="flex flex-col divide-y divide-line overflow-x-clip page-x py-8 md:py-10">
    <!-- Hero -->
    <div
      class="flex flex-col-reverse items-center justify-around gap-12 pb-16 md:flex-row md:gap-16"
    >
      <div class="flex max-w-[400px] flex-col gap-8 lg:max-w-[550px] 2xl:max-w-[700px]">
        <div class="flex flex-col gap-3">
          <p class="text-sm font-bold text-accent">✦ seu espaço para favoritos</p>
          <h1 class="text-4xl font-bold md:text-5xl lg:text-6xl xl:text-7xl">
            <span class="block text-ink-strong">O que você ama</span>
            <span class="block text-slate-600 dark:text-gray-500">fala por você.</span>
          </h1>
          <p class="sm:text-base lg:text-lg">
            Monte sua biblioteca de animes, dê notas, crie tiers, escreva resenhas e descubra o
            gosto de outras pessoas.
          </p>
        </div>
        <div class="flex flex-wrap gap-4">
          <BaseButton v-if="newcomer" @click="onboarding.start()">
            Montar minha biblioteca
          </BaseButton>
          <BaseButton v-else to="/biblioteca">Ver minha biblioteca</BaseButton>
          <BaseButton to="/explorar" variant="outline">Explorar animes</BaseButton>
        </div>
        <dl class="flex flex-wrap gap-8 text-xs text-muted">
          <div v-for="counter in counters" :key="counter.label" class="flex gap-1">
            <dt class="order-2">
              <RouterLink
                v-if="counter.to"
                :to="counter.to"
                class="tap rounded-sm text-accent underline underline-offset-4 focus-ring"
              >
                {{ counter.label }}
              </RouterLink>
              <template v-else>{{ counter.label }}</template>
            </dt>
            <dd class="font-semibold text-ink-strong">{{ counter.value ?? '–' }}</dd>
          </div>
        </dl>
      </div>

      <HeroShowcase :featured="featured" :loading="top.loading.value" />
    </div>

    <!-- Quem vê o que a pessoa salva (só para quem nunca escolheu) -->
    <div v-if="session.user.value" class="py-8 empty:hidden">
      <PrivacyChoiceCard :user="session.user.value" />
    </div>

    <!-- Trilha "Primeiros passos" (some ao completar ou ao esconder) -->
    <div v-if="session.user.value" class="py-8 empty:hidden">
      <FirstStepsCard :user-id="session.user.value.id" />
    </div>

    <!-- Retrospectiva do ano (só em dezembro e janeiro) -->
    <div v-if="showRecap" class="py-8"><RecapBanner /></div>

    <!-- O que a turma está vendo (some se ninguém que você segue estiver vendo nada) -->
    <SeasonFriendsCarousel class="py-8" />

    <!-- Animes mais bem avaliados -->
    <div class="flex flex-col gap-8 py-8 md:gap-12">
      <SectionHeader title="Animes mais bem avaliados" to="/biblioteca" />
      <AsyncState
        :loading="top.loading.value"
        :error="top.error.value"
        :empty="!rated.length"
        @retry="top.reload"
      >
        <template #loading><SkeletonGrid :count="5" /></template>
        <template #empty>
          Você ainda não deu notas.
          <RouterLink to="/explorar" class="font-semibold text-accent hover:underline">
            Explore animes
          </RouterLink>
          e comece sua biblioteca.
        </template>
        <CoverCarousel
          v-slot="{ item: entry, index }"
          :items="rated.slice(0, 15)"
          :item-key="(entry) => entry.id"
          label="Animes mais bem avaliados"
        >
          <CoverCard
            v-reveal="index"
            :to="entry.to"
            :title="entry.title"
            :image="entry.image"
            :score="entry.score"
            :subtitle="entry.meta"
            :text="entry.review"
          />
        </CoverCarousel>
      </AsyncState>
    </div>

    <!-- Personagens + citação -->
    <div class="flex flex-col gap-8 py-8 md:gap-12">
      <SectionHeader title="Personagens mais bem avaliados" to="/personagens" />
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
          <QuoteCard v-if="quote.data.value" v-reveal="3" :quote="quote.data.value" />
        </div>
      </div>
    </div>
  </section>
</template>
