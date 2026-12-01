<script setup lang="ts">
import { computed } from 'vue';
import { libraryApi, tierApi } from '@/api';
import { useAsync } from '@/composables/useAsync';
import { entryView, type EntryView } from '@/lib/library';
import { formatScore, tierTone } from '@/lib/format';
import PageHero from '@/components/ui/PageHero.vue';
import AsyncState from '@/components/ui/AsyncState.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import CoverImage from '@/components/ui/CoverImage.vue';

const board = useAsync(async (signal) => {
  const [settings, entries] = await Promise.all([
    tierApi.settings('franchise', signal),
    libraryApi.all({ sort: 'tier', order: 'asc' }, signal),
  ]);
  return { settings, entries };
});

/** Linhas da tier list na ordem configurada pelo usuário, mais "Sem tier". */
const rows = computed(() => {
  const data = board.data.value;
  if (!data) return [];
  const tiers = [...data.settings.tiers].sort((a, b) => a.rank - b.rank);
  const byTier = new Map<number | null, EntryView[]>();
  for (const entry of data.entries) {
    const key = entry.tier_id ?? null;
    byTier.set(key, [...(byTier.get(key) ?? []), entryView(entry)]);
  }
  return [
    ...tiers.map((tier) => ({
      key: String(tier.id),
      name: tier.name,
      hint: `nota ≥ ${formatScore(tier.minimum_score)}`,
      items: byTier.get(tier.id) ?? [],
    })),
    { key: 'none', name: '—', hint: 'sem tier', items: byTier.get(null) ?? [] },
  ];
});
</script>

<template>
  <section class="flex flex-col divide-y divide-line page-x py-12 md:py-16">
    <PageHero
      eyebrow="Tier List"
      title="Do S ao F, sem medo."
      subtitle="Os tiers são calculados pelas suas notas ou escolhidos manualmente em cada anime."
    >
      <template #actions>
        <BaseButton to="/biblioteca" icon="list" variant="outline">Voltar à biblioteca</BaseButton>
      </template>
    </PageHero>

    <div class="py-8">
      <AsyncState
        :loading="board.loading.value"
        :error="board.error.value"
        :empty="!board.data.value?.entries.length"
        empty-text="Adicione animes e dê notas para montar sua tier list."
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
              <span class="text-3xl font-black sm:text-4xl" :class="tierTone(row.name)">{{
                row.name
              }}</span>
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
  </section>
</template>
