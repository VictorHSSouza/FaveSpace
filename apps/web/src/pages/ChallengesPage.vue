<script setup lang="ts">
import { computed, ref } from 'vue';
import { challengeApi } from '@/api';
import type { Challenge } from '@/api/types';
import { useAsync } from '@/composables/useAsync';
import { useSession } from '@/composables/useSession';
import { plural } from '@/lib/format';
import { groupKind, groupName } from '@/lib/challenges';
import { vReveal } from '@/lib/reveal';
import AsyncState from '@/components/ui/AsyncState.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import CoverImage from '@/components/ui/CoverImage.vue';
import PageHero from '@/components/ui/PageHero.vue';
import SkeletonGrid from '@/components/ui/SkeletonGrid.vue';
import ChallengeCard from '@/components/challenge/ChallengeCard.vue';
import ChallengeSpotlight from '@/components/challenge/ChallengeSpotlight.vue';
import SuggestChallengeDialog from '@/components/challenge/SuggestChallengeDialog.vue';

const { user, isVerified } = useSession();

// A API já ordena (destaques, abertos, mais novos) e manda quem lidera em cada um.
const all = useAsync(async (signal) => {
  const first = await challengeApi.list({}, signal);
  const rest = await Promise.all(
    Array.from({ length: Math.min(first.meta.last_page, 4) - 1 }, (_, n) =>
      challengeApi.list({ page: n + 2 }, signal),
    ),
  );
  return [...first.data, ...rest.flatMap((page) => page.data)];
});
const items = computed(() => all.data.value ?? []);
const spotlight = computed(() => items.value.find((item) => item.is_open && item.featured) ?? null);
const open = computed(() =>
  items.value.filter((item) => item.is_open && item.id !== spotlight.value?.id),
);
const closed = computed(() => items.value.filter((item) => !item.is_open));

// Filtros dos abertos: todos, os que ainda não votei e pelo tamanho do grupo.
type Filter = 'all' | 'pending' | `size-${number}`;
const filter = ref<Filter>('all');
const filters = computed(() => {
  const sizes = [...new Set(open.value.map((item) => item.group_size))].sort((a, b) => a - b);
  const pending = open.value.filter((item) => !item.viewer_participated).length;
  return [
    { value: 'all' as Filter, label: `Todos (${open.value.length})` },
    ...(pending ? [{ value: 'pending' as Filter, label: `Ainda não votei (${pending})` }] : []),
    ...(sizes.length > 1
      ? sizes.map((size) => ({ value: `size-${size}` as Filter, label: groupKind(size) }))
      : []),
  ];
});
const filtered = computed(() =>
  open.value.filter((item) =>
    filter.value === 'all'
      ? true
      : filter.value === 'pending'
        ? !item.viewer_participated
        : `size-${item.group_size}` === filter.value,
  ),
);

// Seus Tops: o 1º lugar de cada desafio em que votei.
const mine = useAsync((signal) =>
  user.value ? challengeApi.userEntries(user.value.id, signal) : Promise.resolve(null),
);
const tops = computed(() =>
  (mine.data.value?.data ?? [])
    .filter((entry) => entry.challenge && entry.picks[0])
    .map((entry) => ({ entry, challenge: entry.challenge!, first: entry.picks[0]! })),
);

/** "Venceu Zoro, com 61% · 2º Mihawk · 3º Kenshin". */
function result(challenge: Challenge) {
  const [first, ...others] = challenge.leaders ?? [];
  if (!first) return 'Ninguém votou.';
  return [
    `Venceu ${groupName(first.characters)}, com ${first.share}%`,
    ...others.map((leader, index) => `${index + 2}º ${groupName(leader.characters)}`),
  ].join(' · ');
}

const suggesting = ref(false);
const suggestTitle = computed(() =>
  isVerified.value ? undefined : 'Confirme seu e-mail para sugerir',
);
</script>

<template>
  <section class="flex flex-col divide-y divide-line page-x py-8 md:py-10">
    <PageHero
      eyebrow="Desafios"
      mascot="lime"
      title="Quem é o melhor? Você decide."
      subtitle="Monte seu Top de casais, vilões, trios e muito mais, e compare com quem você segue."
    >
      <template #actions>
        <BaseButton
          icon="plus"
          class="max-sm:w-full"
          :disabled="!isVerified"
          :title="suggestTitle"
          @click="suggesting = true"
        >
          Sugerir desafio
        </BaseButton>
      </template>
    </PageHero>

    <div class="flex flex-col gap-14 py-10">
      <AsyncState
        :loading="all.loading.value && !all.data.value"
        :error="all.error.value"
        :empty="!items.length"
        empty-text="Nenhum desafio por enquanto. Que tal sugerir o primeiro?"
        @retry="all.reload"
      >
        <template #loading><SkeletonGrid :count="6" /></template>
        <div class="flex flex-col gap-14">
          <ChallengeSpotlight v-if="spotlight" :challenge="spotlight" />

          <section v-if="open.length" class="flex flex-col gap-5" aria-labelledby="open-title">
            <header
              class="flex flex-col gap-4 md:flex-row md:items-end md:justify-between md:gap-8"
            >
              <div>
                <h2 id="open-title" class="text-lg font-bold md:text-xl">Abertos</h2>
                <p class="text-sm text-muted">
                  Vote enquanto estão abertos. Depois do seu voto, a capa mostra quem lidera.
                </p>
              </div>
              <div
                v-if="filters.length > 1"
                class="-mx-1 flex [scrollbar-width:none] gap-2 overflow-x-auto px-1 py-1"
                role="group"
                aria-label="Filtrar os abertos"
              >
                <button
                  v-for="option in filters"
                  :key="option.value"
                  type="button"
                  class="shrink-0 rounded-full border px-3 py-1.5 text-sm whitespace-nowrap focus-ring transition-colors"
                  :class="
                    filter === option.value
                      ? 'border-ink-strong bg-ink-strong text-canvas'
                      : 'border-line text-ink hover:bg-hover'
                  "
                  :aria-pressed="filter === option.value"
                  @click="filter = option.value"
                >
                  {{ option.label }}
                </button>
              </div>
            </header>
            <p v-if="!filtered.length" class="text-sm text-muted">
              Você já votou em todos os abertos.
            </p>
            <ul v-else class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
              <li v-for="(challenge, index) in filtered" :key="challenge.id" v-reveal="index">
                <ChallengeCard :challenge="challenge" />
              </li>
            </ul>
          </section>

          <section v-if="tops.length" class="flex flex-col gap-5" aria-labelledby="mine-title">
            <header>
              <h2 id="mine-title" class="text-lg font-bold md:text-xl">Seus Tops</h2>
              <p class="text-sm text-muted">
                Seu 1º lugar em cada desafio. Dá para mudar enquanto estiver aberto.
              </p>
            </header>
            <ul
              class="-mx-1 grid auto-cols-[78%] grid-flow-col gap-3 overflow-x-auto px-1 pb-1 sm:auto-cols-auto sm:grid-flow-row sm:grid-cols-2 sm:overflow-visible lg:grid-cols-4"
            >
              <li v-for="{ entry, challenge, first } in tops" :key="entry.id">
                <RouterLink
                  :to="{ name: 'challenge', params: { slug: challenge.slug } }"
                  class="flex h-full items-center gap-3 card p-3 focus-ring transition-colors hover:border-brand-strong"
                >
                  <span class="flex shrink-0">
                    <CoverImage
                      v-for="(character, index) in first.characters"
                      :key="character.id"
                      :src="character.image"
                      :alt="character.name"
                      class="h-15 w-11 rounded-md border-2 border-canvas text-xs"
                      :class="index > 0 && '-ms-5'"
                    />
                  </span>
                  <span class="flex min-w-0 flex-col">
                    <span class="truncate text-sm font-bold text-ink-strong">
                      {{ challenge.title }}
                    </span>
                    <span class="truncate text-xs text-muted">
                      1º {{ groupName(first.characters)
                      }}{{ challenge.is_open ? '' : ' · encerrado' }}
                    </span>
                  </span>
                </RouterLink>
              </li>
            </ul>
          </section>

          <section v-if="closed.length" class="flex flex-col gap-3" aria-labelledby="closed-title">
            <header class="pb-2">
              <h2 id="closed-title" class="text-lg font-bold md:text-xl">Encerrados</h2>
              <p class="text-sm text-muted">O resultado final de cada um.</p>
            </header>
            <ul class="flex flex-col divide-y divide-line">
              <li v-for="challenge in closed" :key="challenge.id">
                <RouterLink
                  :to="{ name: 'challenge', params: { slug: challenge.slug } }"
                  class="group flex items-center gap-4 py-4 focus-ring"
                >
                  <span v-if="challenge.leaders?.[0]" class="flex shrink-0">
                    <CoverImage
                      v-for="(character, index) in challenge.leaders[0].characters"
                      :key="character.id"
                      :src="character.image"
                      :alt="character.name"
                      class="h-15 w-11 rounded-md border-2 border-canvas text-xs"
                      :class="index > 0 && '-ms-5'"
                    />
                  </span>
                  <span class="flex min-w-0 flex-1 flex-col gap-0.5">
                    <span class="font-bold text-ink-strong group-hover:text-accent">
                      {{ challenge.title }}
                    </span>
                    <span class="text-xs text-muted">🏆 {{ result(challenge) }}</span>
                  </span>
                  <span class="shrink-0 text-sm text-muted tabular-nums max-sm:hidden">
                    {{ plural(challenge.entries_count ?? 0, 'votou', 'votaram') }}
                  </span>
                </RouterLink>
              </li>
            </ul>
          </section>
        </div>
      </AsyncState>

      <section
        class="flex flex-col gap-4 card p-6 sm:flex-row sm:items-center sm:justify-between md:px-7"
        aria-labelledby="suggest-title"
      >
        <div>
          <h2 id="suggest-title" class="text-lg font-bold text-ink-strong">
            Tem uma ideia de desafio?
          </h2>
          <p class="text-sm text-muted">
            Mande sua sugestão. A equipe revisa, e você recebe um aviso quando ela entrar.
          </p>
        </div>
        <BaseButton
          icon="plus"
          variant="outline"
          class="max-sm:w-full"
          :disabled="!isVerified"
          :title="suggestTitle"
          @click="suggesting = true"
        >
          Mandar uma sugestão
        </BaseButton>
      </section>
    </div>

    <SuggestChallengeDialog :open="suggesting" @close="suggesting = false" />
  </section>
</template>
