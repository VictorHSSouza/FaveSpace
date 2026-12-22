<script setup lang="ts">
import { computed } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { characterApi } from '@/api';
import { useAsync } from '@/composables/useAsync';
import { useOwner } from '@/composables/useOwner';
import { plural } from '@/lib/format';
import AppTabs from '@/components/ui/AppTabs.vue';
import AsyncState from '@/components/ui/AsyncState.vue';
import PageHero from '@/components/ui/PageHero.vue';
import PaginationBar from '@/components/ui/PaginationBar.vue';
import SearchField from '@/components/ui/SearchField.vue';
import SkeletonGrid from '@/components/ui/SkeletonGrid.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import CharacterGrid from '@/components/character/CharacterGrid.vue';

/** Sem `id`: os meus personagens e o catálogo. Com `id`: os de outra pessoa (só leitura). */
const props = defineProps<{ id?: string }>();
const { ownerId, isMe, name, canView, owner } = useOwner(() => props.id);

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
  get: () => (isMe.value && text('aba') === 'descobrir' ? 'discover' : 'mine'),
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
        ownerId.value,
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
  { watch: [tab, search, page, ownerId] },
);
</script>

<template>
  <section class="flex flex-col divide-y divide-line page-x py-8 md:py-10">
    <PageHero
      v-if="isMe"
      eyebrow="Personagens"
      title="Quem ficou com você."
      subtitle="Dê notas e escreva sobre os personagens que marcaram suas histórias."
    >
      <template #actions>
        <BaseButton
          :to="{ name: 'tiers', query: { aba: 'personagens' } }"
          icon="tiers"
          variant="outline"
        >
          Ver minha tier list
        </BaseButton>
      </template>
    </PageHero>
    <PageHero
      v-else
      :eyebrow="`Personagens de ${name}`"
      :title="`Quem ficou com ${name}.`"
      subtitle="Notas e resenhas que essa pessoa deixou visíveis para você."
      :back="{ label: 'Voltar ao perfil', to: { name: 'profile', params: { id: ownerId } } }"
    >
      <template #actions>
        <BaseButton
          :to="{ name: 'user-tiers', params: { id: ownerId }, query: { aba: 'personagens' } }"
          icon="tiers"
          variant="outline"
        >
          Ver a tier list
        </BaseButton>
      </template>
    </PageHero>

    <div class="flex flex-col gap-6 py-8">
      <AppTabs v-if="isMe" v-model="tab" :tabs="tabs" />
      <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between sm:gap-8">
        <SearchField
          :key="tab"
          :model-value="search"
          quiet
          :placeholder="
            tab === 'discover'
              ? 'Buscar personagens…'
              : isMe
                ? 'Buscar nos meus personagens…'
                : 'Buscar nos personagens…'
          "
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

    <p v-if="owner.data.value && !canView" class="pt-8 text-muted">
      Este perfil é privado. Siga {{ name }} para ver os personagens.
    </p>
    <div
      v-else
      :id="`panel-${tab}`"
      role="tabpanel"
      :aria-labelledby="`tab-${tab}`"
      class="flex flex-col gap-8 pt-8"
    >
      <AsyncState
        :loading="results.loading.value && !results.data.value"
        :error="results.error.value"
        :empty="!results.data.value?.items.length"
        mascot="violet"
        @retry="results.reload"
      >
        <template #loading><SkeletonGrid :count="12" /></template>
        <template #empty>
          <template v-if="search">Nenhum personagem encontrado.</template>
          <template v-else-if="!isMe">{{ name }} ainda não tem personagens visíveis.</template>
          <template v-else-if="tab === 'mine'">
            Você ainda não avaliou personagens.
            <button
              type="button"
              class="tap font-semibold text-accent hover:underline"
              @click="tab = 'discover'"
            >
              Descubra alguns.
            </button>
          </template>
          <template v-else>Nenhum personagem no catálogo.</template>
        </template>
        <CharacterGrid
          :characters="results.data.value?.items ?? []"
          :user-id="ownerId"
          :dimmed="results.loading.value"
        />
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
