<script setup lang="ts">
import { computed, ref } from 'vue';
import { useRoute, useRouter, type RouteLocationRaw } from 'vue-router';
import { characterApi, libraryApi, tierApi, tierShareApi } from '@/api';
import type { Tier, TierShare } from '@/api/types';
import { useAsync } from '@/composables/useAsync';
import { useOwner } from '@/composables/useOwner';
import { characterRoute, entryView } from '@/lib/library';
import { formatScore, originTitle, tierTone } from '@/lib/format';
import AppTabs from '@/components/ui/AppTabs.vue';
import AsyncState from '@/components/ui/AsyncState.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import CoverImage from '@/components/ui/CoverImage.vue';
import PageHero from '@/components/ui/PageHero.vue';
import ShareTierDialog from '@/components/tier/ShareTierDialog.vue';

/** Sem `id`: a minha tier list. Com `id`: a de outra pessoa (só leitura). */
const props = defineProps<{ id?: string }>();
const { ownerId, isMe, name, canView, owner } = useOwner(() => props.id);

type Tab = 'animes' | 'characters';
const tabs = [
  { value: 'animes' as const, label: 'Animes' },
  { value: 'characters' as const, label: 'Personagens' },
];
const route = useRoute();
const router = useRouter();
const tab = computed<Tab>({
  get: () => (route.query.aba === 'personagens' ? 'characters' : 'animes'),
  set: (value) =>
    void router.replace({ query: value === 'characters' ? { aba: 'personagens' } : {} }),
});

interface Item {
  id: number;
  title: string;
  image?: string | null;
  score: number | null;
  tierId: number | null;
  to: RouteLocationRaw;
}

// Itens e faixas de cada categoria. As faixas configuradas só podem ser lidas por quem é
// dono; para outra pessoa, elas vêm das próprias entradas (cada uma traz o seu tier).
const board = useAsync(
  async (signal) => {
    if (!canView.value) return null;
    const category = tab.value === 'characters' ? 'character' : 'franchise';
    const loadItems = async (): Promise<{ items: Item[]; tiers: Tier[] }> => {
      if (tab.value === 'characters') {
        const entries = await characterApi.all(
          { sort: 'tier', order: 'asc' },
          signal,
          ownerId.value,
        );
        return {
          tiers: entries.flatMap((entry) => entry.tier ?? []),
          items: entries.map((entry) => ({
            id: entry.id,
            title: [entry.character.name, originTitle(entry.character)].filter(Boolean).join(' · '),
            image: entry.character.image,
            score: entry.score,
            tierId: entry.tier?.id ?? null,
            to: characterRoute(entry.character_id, ownerId.value),
          })),
        };
      }
      const entries = await libraryApi.all({ sort: 'tier', order: 'asc' }, signal, ownerId.value);
      return {
        tiers: entries.flatMap((entry) => entry.tier ?? []),
        items: entries.map((entry) => {
          const view = entryView(entry, { userId: ownerId.value });
          return { ...view, tierId: entry.tier?.id ?? null };
        }),
      };
    };
    const [settings, loaded] = await Promise.all([
      isMe.value ? tierApi.settings(category, signal) : Promise.resolve(null),
      loadItems(),
    ]);
    const tiers = new Map((settings?.tiers ?? loaded.tiers).map((tier) => [tier.id, tier]));
    return { tiers: [...tiers.values()].sort((a, b) => a.rank - b.rank), items: loaded.items };
  },
  { watch: [tab, ownerId, canView] },
);

/** Linhas na ordem das faixas, mais "Sem tier". */
const rows = computed(() => {
  const data = board.data.value;
  if (!data) return [];
  const byTier = new Map<number | null, Item[]>();
  for (const item of data.items)
    byTier.set(item.tierId, [...(byTier.get(item.tierId) ?? []), item]);
  return [
    ...data.tiers.map((tier) => ({
      key: String(tier.id),
      name: tier.name,
      hint: `nota ≥ ${formatScore(tier.minimum_score)}`,
      items: byTier.get(tier.id) ?? [],
    })),
    { key: 'none', name: '—', hint: 'sem tier', items: byTier.get(null) ?? [] },
  ].filter((row) => isMe.value || row.items.length);
});

// Link público da tier list (só a minha): o que está publicado e o diálogo para publicar.
const shares = useAsync(
  (signal) => (isMe.value ? tierShareApi.mine(signal) : Promise.resolve([])),
  {
    watch: [isMe],
  },
);
const shareCategory = computed<TierShare['category']>(() =>
  tab.value === 'characters' ? 'character' : 'franchise',
);
const changedShares = ref(new Map<TierShare['category'], TierShare | null>());
const currentShare = computed(() =>
  changedShares.value.has(shareCategory.value)
    ? changedShares.value.get(shareCategory.value)
    : (shares.data.value?.find((share) => share.category === shareCategory.value) ?? null),
);
function onShareChanged(share: TierShare | null) {
  changedShares.value = new Map(changedShares.value).set(shareCategory.value, share);
}
const sharing = ref(false);
const shareBoard = computed(() => ({
  heading: `Minha TierList · ${tab.value === 'characters' ? 'Personagens' : 'Animes'}`,
  tiers: board.data.value?.tiers ?? [],
  items: (board.data.value?.items ?? []).map((item) => ({
    id: item.id,
    title: item.title,
    image: item.image,
    tierId: item.tierId,
  })),
}));

const emptyText = computed(() => {
  const what = tab.value === 'characters' ? 'personagens' : 'animes';
  return isMe.value
    ? `Dê notas aos seus ${what} para montar sua tier list.`
    : `${name.value} ainda não tem ${what} na tier list.`;
});
</script>

<template>
  <section class="flex flex-col divide-y divide-line page-x py-12 md:py-16">
    <PageHero
      :eyebrow="isMe ? 'Tier List' : `Tier list de ${name}`"
      :title="isMe ? 'Do S ao F, sem medo.' : `O ranking de ${name}.`"
      :subtitle="
        isMe
          ? 'Os tiers são calculados pelas suas notas ou escolhidos manualmente em cada item.'
          : 'Só aparece o que essa pessoa deixou visível para você.'
      "
    >
      <template #actions>
        <BaseButton
          v-if="isMe"
          icon="sparkles"
          :disabled="!board.data.value?.items.length"
          @click="sharing = true"
        >
          {{ currentShare ? 'Link compartilhado' : 'Compartilhar' }}
        </BaseButton>
        <BaseButton
          v-if="isMe"
          :to="tab === 'characters' ? '/personagens' : '/biblioteca'"
          icon="list"
          variant="outline"
        >
          {{ tab === 'characters' ? 'Ver meus personagens' : 'Voltar à biblioteca' }}
        </BaseButton>
        <BaseButton
          v-else
          :to="{ name: 'profile', params: { id: ownerId } }"
          icon="user"
          variant="outline"
        >
          Ver perfil
        </BaseButton>
      </template>
    </PageHero>

    <div class="flex flex-col gap-8 py-8">
      <AppTabs v-model="tab" :tabs="tabs" />

      <p v-if="!isMe && owner.data.value && !canView" class="text-muted">
        Este perfil é privado. Siga {{ name }} para ver a tier list.
      </p>
      <AsyncState
        v-else
        :id="`panel-${tab}`"
        role="tabpanel"
        :aria-labelledby="`tab-${tab}`"
        :loading="board.loading.value || (!isMe && owner.loading.value)"
        :error="board.error.value"
        :empty="!board.data.value?.items.length"
        :empty-text="emptyText"
        @retry="board.reload"
      >
        <ol class="flex flex-col overflow-hidden rounded-xl border-2 border-line">
          <li
            v-for="row in rows"
            :key="row.key"
            class="grid grid-cols-[4.5rem_1fr] border-line not-last:border-b-2 sm:grid-cols-[6rem_1fr]"
          >
            <div
              class="flex flex-col items-center justify-center gap-1 border-e-2 border-line surface-gradient p-2 text-center"
            >
              <span class="text-3xl font-black sm:text-4xl" :class="tierTone(row.name)">
                {{ row.name }}
              </span>
              <span class="text-[10px] text-muted sm:text-xs">{{ row.hint }}</span>
            </div>
            <ul class="flex min-h-28 flex-wrap content-start gap-2 p-2">
              <li v-for="item in row.items" :key="item.id" class="w-16 sm:w-20">
                <RouterLink
                  :to="item.to"
                  :title="`${item.title} — ★ ${formatScore(item.score)}`"
                  class="block overflow-hidden rounded-md border border-line focus-ring transition hover:-translate-y-0.5 hover:border-brand-strong"
                >
                  <CoverImage
                    :src="item.image"
                    :alt="item.title"
                    class="aspect-2/3 w-full text-xs"
                  />
                </RouterLink>
              </li>
            </ul>
          </li>
        </ol>
      </AsyncState>
    </div>
    <ShareTierDialog
      v-if="isMe"
      :open="sharing"
      :category="shareCategory"
      :board="shareBoard"
      :share="currentShare"
      @changed="onShareChanged"
      @close="sharing = false"
    />
  </section>
</template>
