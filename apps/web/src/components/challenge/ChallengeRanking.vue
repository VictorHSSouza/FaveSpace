<script setup lang="ts">
import { ref } from 'vue';
import { challengeApi } from '@/api';
import { useAsync } from '@/composables/useAsync';
import { plural } from '@/lib/format';
import { groupName, groupOrigin } from '@/lib/challenges';
import { characterRoute } from '@/lib/library';
import AppTabs from '@/components/ui/AppTabs.vue';
import AsyncState from '@/components/ui/AsyncState.vue';
import CoverImage from '@/components/ui/CoverImage.vue';

const props = defineProps<{ slug: string }>();

type Scope = 'all' | 'following';
const tabs = [
  { value: 'all' as const, label: 'Geral' },
  { value: 'following' as const, label: 'Quem você segue' },
];
const scope = ref<Scope>('all');
const ranking = useAsync((signal) => challengeApi.ranking(props.slug, scope.value, signal), {
  watch: [scope, () => props.slug],
});
defineExpose({ reload: ranking.reload });

// Ouro, prata e bronze para o pódio; os demais em cinza.
const medals: Record<number, string> = {
  1: 'bg-linear-to-br from-amber-300 to-amber-500 text-amber-950',
  2: 'bg-linear-to-br from-slate-200 to-slate-400 text-slate-900',
  3: 'bg-linear-to-br from-orange-300 to-orange-700 text-orange-950',
};
const medal = (rank: number) => medals[rank] ?? 'bg-hover text-ink';
</script>

<!-- Ranking de um desafio: geral ou entre quem eu sigo, com o meu voto destacado. -->
<template>
  <section class="flex flex-col gap-5">
    <header class="flex flex-wrap items-end justify-between gap-3">
      <h2 class="text-lg font-bold md:text-xl">Ranking</h2>
      <p v-if="ranking.data.value" class="text-sm text-muted">
        {{ plural(ranking.data.value.participants, 'pessoa votou', 'pessoas votaram') }}
      </p>
    </header>
    <AppTabs v-model="scope" :tabs="tabs" />
    <AsyncState
      :id="`panel-${scope}`"
      role="tabpanel"
      :aria-labelledby="`tab-${scope}`"
      :loading="ranking.loading.value && !ranking.data.value"
      :error="ranking.error.value"
      :empty="!ranking.data.value?.rows.length"
      :empty-text="
        scope === 'following'
          ? 'Ninguém que você segue votou ainda. Chame a galera!'
          : 'Ainda não há votos.'
      "
      @retry="ranking.reload"
    >
      <ol
        class="flex flex-col divide-y divide-line transition-opacity"
        :class="ranking.loading.value && 'opacity-60'"
      >
        <li
          v-for="row in ranking.data.value?.rows"
          :key="row.group_key"
          class="flex items-center gap-4 py-4"
          :class="{ '-mx-3 my-1 rounded-xl bg-brand/10 px-3': row.viewer_position }"
        >
          <span
            class="grid size-9 shrink-0 place-items-center rounded-full text-sm font-black tabular-nums"
            :class="medal(row.rank)"
          >
            {{ row.rank }}
          </span>
          <div class="flex shrink-0 -space-x-3">
            <RouterLink
              v-for="character in row.characters"
              :key="character.id"
              :to="characterRoute(character.id)"
              class="rounded-md focus-ring ring-2 ring-canvas"
              :title="character.name"
            >
              <CoverImage
                :src="character.image"
                :alt="character.name"
                class="aspect-2/3 w-11 rounded-md text-[10px]"
              />
            </RouterLink>
          </div>
          <div class="min-w-0 flex-1">
            <p class="line-clamp-2 font-semibold text-ink-strong">
              {{ groupName(row.characters) }}
            </p>
            <p class="truncate text-xs text-muted">{{ groupOrigin(row.characters) }}</p>
            <div class="mt-1.5 h-1.5 overflow-hidden rounded-full bg-hover" aria-hidden="true">
              <div
                class="h-full rounded-full bg-brand-strong"
                :style="{ width: `${row.share}%` }"
              />
            </div>
          </div>
          <div class="shrink-0 text-end text-xs text-muted tabular-nums">
            <p>
              <strong class="text-base text-ink-strong">{{ row.points }}</strong> pts
            </p>
            <p>{{ row.share }}% dos votos</p>
            <p v-if="row.viewer_position" class="font-semibold text-accent">
              Você: {{ row.viewer_position }}º
            </p>
          </div>
        </li>
      </ol>
    </AsyncState>
  </section>
</template>
