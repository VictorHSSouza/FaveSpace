<script setup lang="ts">
import { computed, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { collectionApi } from '@/api';
import type { CollectionCard as Card } from '@/api/types';
import { useAsync } from '@/composables/useAsync';
import { useSession } from '@/composables/useSession';
import { vReveal } from '@/lib/reveal';
import AppTabs from '@/components/ui/AppTabs.vue';
import AsyncState from '@/components/ui/AsyncState.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import PageHero from '@/components/ui/PageHero.vue';
import PaginationBar from '@/components/ui/PaginationBar.vue';
import SearchField from '@/components/ui/SearchField.vue';
import SkeletonGrid from '@/components/ui/SkeletonGrid.vue';
import CollectionCard from '@/components/collection/CollectionCard.vue';
import FavoritesCard from '@/components/collection/FavoritesCard.vue';
import CollectionFormDialog from '@/components/collection/CollectionFormDialog.vue';

const { isVerified } = useSession();
type Tab = 'popular' | 'following' | 'mine';
const slugs: Record<Tab, string | undefined> = {
  mine: undefined,
  popular: 'populares',
  following: 'seguindo',
};
const tabs = [
  { value: 'mine' as const, label: 'Minhas' },
  { value: 'popular' as const, label: 'Populares' },
  { value: 'following' as const, label: 'De quem você segue' },
];
const route = useRoute();
const router = useRouter();
const text = (key: string) => (typeof route.query[key] === 'string' ? route.query[key] : '');
const tab = computed<Tab>({
  get: () => (Object.keys(slugs) as Tab[]).find((key) => slugs[key] === text('aba')) ?? 'mine',
  set: (value) => void router.replace({ query: slugs[value] ? { aba: slugs[value] } : {} }),
});
const search = computed(() => text('q'));
const page = computed(() => Math.max(1, Number(text('page')) || 1));
function setQuery(patch: Record<string, string | number | undefined>) {
  const merged: Record<string, unknown> = { ...route.query, page: undefined, ...patch };
  void router.replace({
    query: Object.fromEntries(
      Object.entries(merged).filter(
        ([, value]) => value !== undefined && value !== '' && value !== 1,
      ),
    ) as Record<string, string>,
  });
}

const list = useAsync(
  (signal) =>
    collectionApi.list(
      { scope: tab.value, q: search.value || undefined, page: page.value },
      signal,
    ),
  { watch: [tab, search, page] },
);
const emptyText = computed(() =>
  tab.value === 'mine' && search.value
    ? 'Nenhuma coleção sua com esse nome. Procure também em Populares.'
    : tab.value === 'mine'
      ? 'Você ainda não montou nenhuma coleção. Que tal "Animes para chorar"?'
      : tab.value === 'following'
        ? 'Ninguém que você segue montou uma coleção ainda.'
        : 'Nenhuma coleção encontrada.',
);

// A coleção automática vem primeiro em "Minhas"; na busca, só quando o nome dela combina.
const showFavorites = computed(
  () =>
    tab.value === 'mine' &&
    page.value === 1 &&
    'favoritos'.includes(search.value.trim().toLowerCase()),
);

const creating = ref(false);
function onCreated(collection: Card) {
  creating.value = false;
  void router.push({ name: 'collection', params: { id: collection.id } });
}
</script>

<template>
  <section class="flex flex-col divide-y divide-line page-x py-8 md:py-10">
    <PageHero
      eyebrow="Coleções"
      title="Listas com assunto."
      subtitle="“Animes para chorar”, “Vilões que a gente ama”… Monte as suas, siga as dos outros e comente."
    >
      <template #actions>
        <BaseButton
          icon="plus"
          :disabled="!isVerified"
          :title="isVerified ? undefined : 'Confirme seu e-mail para criar'"
          @click="creating = true"
        >
          Nova coleção
        </BaseButton>
      </template>
    </PageHero>

    <!-- As abas já têm a própria linha: a do bloco sairia repetida. -->
    <div class="flex flex-col gap-6 border-b-0 pt-8">
      <SearchField
        :model-value="search"
        quiet
        placeholder="Buscar coleções pelo título…"
        class="sm:max-w-md"
        @update:model-value="setQuery({ q: $event })"
      />
      <AppTabs v-model="tab" :tabs="tabs" />
    </div>

    <div
      :id="`panel-${tab}`"
      role="tabpanel"
      :aria-labelledby="`tab-${tab}`"
      class="flex flex-col gap-8 border-b-0 pt-8"
    >
      <AsyncState
        :loading="list.loading.value && !list.data.value"
        :error="list.error.value"
        :empty="!list.data.value?.data.length && !showFavorites"
        mascot="violet"
        :empty-text="emptyText"
        @retry="list.reload"
      >
        <template #loading><SkeletonGrid :count="8" /></template>
        <ul class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3 2xl:grid-cols-4">
          <li v-if="showFavorites"><FavoritesCard /></li>
          <li
            v-for="(collection, index) in list.data.value?.data"
            :key="collection.id"
            v-reveal="index"
          >
            <CollectionCard :collection="collection" :show-owner="tab !== 'mine'" />
          </li>
        </ul>
        <p v-if="!list.data.value?.data.length && !search" class="mt-6 text-sm text-muted">
          {{ emptyText }}
        </p>
      </AsyncState>
      <PaginationBar
        v-if="list.data.value"
        :page="list.data.value.meta.current_page"
        :last-page="list.data.value.meta.last_page"
        @change="setQuery({ page: $event })"
      />
    </div>

    <CollectionFormDialog :open="creating" @close="creating = false" @saved="onCreated" />
  </section>
</template>
