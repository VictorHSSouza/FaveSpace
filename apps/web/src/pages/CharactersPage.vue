<script setup lang="ts">
import { computed } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { characterApi } from '@/api';
import { useAsync } from '@/composables/useAsync';
import { plural } from '@/lib/format';
import { vReveal } from '@/lib/reveal';
import AppTabs from '@/components/ui/AppTabs.vue';
import AsyncState from '@/components/ui/AsyncState.vue';
import PageHero from '@/components/ui/PageHero.vue';
import PaginationBar from '@/components/ui/PaginationBar.vue';
import SearchField from '@/components/ui/SearchField.vue';
import SkeletonGrid from '@/components/ui/SkeletonGrid.vue';
import CharacterTile from '@/components/character/CharacterTile.vue';

type Tab = 'mine' | 'discover';
const tabs = [
  { value: 'mine' as const, label: 'Meus personagens' },
  { value: 'discover' as const, label: 'Descobrir' },
];

// Aba, busca e página ficam na URL, como na biblioteca.
const route = useRoute();
const router = useRouter();
const text = (key: string) => (typeof route.query[key] === 'string' ? route.query[key] : '');
const tab = computed<Tab>({
  get: () => (text('aba') === 'descobrir' ? 'discover' : 'mine'),
  set: (value) => void router.replace({ query: value === 'discover' ? { aba: 'descobrir' } : {} }),
});
const search = computed(() => text('q'));
const page = computed(() => Math.max(1, Number(text('page')) || 1));
function setQuery(patch: Record<string, string | number | undefined>) {
  const merged: Record<string, unknown> = { ...route.query, page: undefined, ...patch };
  void router.replace({
    query: Object.fromEntries(
      Object.entries(merged).filter(([, value]) => value !== undefined && value !== ''),
    ) as Record<string, string>,
  });
}

const results = useAsync(
  async (signal) => {
    if (tab.value === 'mine') {
      const list = await characterApi.library(
        page.value,
        { q: search.value || undefined, sort: 'score', order: 'desc' },
        signal,
      );
      return {
        meta: list.meta,
        items: list.data.map((entry) => ({ ...entry.character, score: entry.score })),
      };
    }
    const list = await characterApi.catalog(page.value, search.value, signal);
    return {
      meta: list.meta,
      items: list.data.map((character) => ({ ...character, score: null })),
    };
  },
  { watch: [tab, search, page] },
);
</script>

<template>
  <section class="flex flex-col divide-y divide-line page-x py-12 md:py-16">
    <PageHero
      eyebrow="Personagens"
      title="Quem ficou com você."
      subtitle="Dê notas e escreva sobre os personagens que marcaram suas histórias."
    />

    <div class="flex flex-col gap-6 py-8">
      <AppTabs v-model="tab" :tabs="tabs" />
      <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between sm:gap-8">
        <SearchField
          :key="tab"
          :model-value="search"
          quiet
          :placeholder="tab === 'mine' ? 'Buscar nos meus personagens…' : 'Buscar personagens…'"
          class="sm:max-w-sm"
          @update:model-value="setQuery({ q: $event })"
        />
        <p
          v-if="results.data.value"
          class="shrink-0 text-sm text-muted tabular-nums"
          aria-live="polite"
        >
          {{ plural(results.data.value.meta.total, 'personagem', 'personagens') }}
        </p>
      </div>
    </div>

    <div
      :id="`panel-${tab}`"
      role="tabpanel"
      :aria-labelledby="`tab-${tab}`"
      class="flex flex-col gap-8 pt-8"
    >
      <AsyncState
        :loading="results.loading.value && !results.data.value"
        :error="results.error.value"
        :empty="!results.data.value?.items.length"
        @retry="results.reload"
      >
        <template #loading><SkeletonGrid :count="12" /></template>
        <template #empty>
          <template v-if="search">Nenhum personagem encontrado.</template>
          <template v-else-if="tab === 'mine'">
            Você ainda não avaliou personagens.
            <button
              type="button"
              class="font-semibold text-accent hover:underline"
              @click="tab = 'discover'"
            >
              Descubra alguns.
            </button>
          </template>
          <template v-else>Nenhum personagem no catálogo.</template>
        </template>
        <ul
          class="grid grid-cols-2 gap-4 transition-opacity sm:grid-cols-[repeat(auto-fill,minmax(160px,1fr))]"
          :class="results.loading.value && 'pointer-events-none opacity-60'"
        >
          <li
            v-for="(character, index) in results.data.value?.items"
            :key="character.id"
            v-reveal="index"
          >
            <CharacterTile
              :name="character.name"
              :subtitle="character.name_kanji"
              :image="character.image"
              :score="character.score"
              :to="{ name: 'character', params: { id: character.id } }"
            />
          </li>
        </ul>
      </AsyncState>

      <PaginationBar
        v-if="results.data.value"
        :page="results.data.value.meta.current_page"
        :last-page="results.data.value.meta.last_page"
        @change="setQuery({ page: $event })"
      />
    </div>
  </section>
</template>
