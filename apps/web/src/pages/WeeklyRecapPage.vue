<script setup lang="ts">
import { computed } from 'vue';
import { recapApi } from '@/api';
import { useAsync } from '@/composables/useAsync';
import { ApiError } from '@/lib/http';
import { plural } from '@/lib/format';
import { entryRoute } from '@/lib/library';
import { shiftWeek, timeText, weekRange, weekStart } from '@/lib/recap';
import AppIcon from '@/components/ui/AppIcon.vue';
import AsyncState from '@/components/ui/AsyncState.vue';
import PageHero from '@/components/ui/PageHero.vue';
import CoverCard from '@/components/anime/CoverCard.vue';
import { icons, type IconName } from '@/components/ui/icons';

/** `date`: a segunda-feira que abre a semana, como vem no aviso. */
const props = defineProps<{ date: string }>();
// Semana que a API não conta (antes de 2000, por exemplo): a página diz que não há nada, sem erro.
const week = useAsync(
  (signal) =>
    recapApi.week(props.date, signal).catch((reason: unknown) => {
      if (reason instanceof ApiError && reason.status === 404) return null;
      throw reason;
    }),
  { watch: [() => props.date] },
);

const data = computed(() => week.data.value);
// O domingo é a segunda seguinte menos um dia; a semana em curso é a última que abre.
const range = computed(() => {
  const [year, month, day] = props.date.split('-').map(Number);
  const sunday = new Date(year!, month! - 1, day! + 6);
  const end = [
    sunday.getFullYear(),
    String(sunday.getMonth() + 1).padStart(2, '0'),
    String(sunday.getDate()).padStart(2, '0'),
  ].join('-');
  return weekRange(props.date, end);
});
const previous = computed(() => shiftWeek(props.date, -1));
const next = computed(() => {
  const following = shiftWeek(props.date, 1);
  return following <= weekStart() ? following : null;
});
const numbers = computed(() => {
  const value = data.value;
  if (!value) return [];
  return [
    {
      label: value.completed_count === 1 ? 'anime concluído' : 'animes concluídos',
      count: value.completed_count,
    },
    { label: value.episodes === 1 ? 'episódio' : 'episódios', count: value.episodes },
    { label: value.reviews_count === 1 ? 'resenha' : 'resenhas', count: value.reviews_count },
    {
      label: value.new_followers === 1 ? 'seguidor novo' : 'seguidores novos',
      count: value.new_followers,
    },
  ].filter(({ count }) => count > 0);
});
const empty = computed(
  () =>
    !week.loading.value &&
    !week.error.value &&
    (!data.value || (!numbers.value.length && !data.value.achievements.length)),
);
const title = (item: { title: string; title_english: string | null }) =>
  item.title_english || item.title;
const iconOf = (name: string): IconName => (name in icons ? (name as IconName) : 'trophy');
</script>

<!-- Resumo de uma semana: os números, o que a pessoa concluiu e as conquistas. -->
<template>
  <section class="flex flex-col page-x py-8 md:py-10">
    <PageHero
      eyebrow="Atividade"
      title="Resumo da semana"
      :subtitle="range"
      :back="{ label: 'Atividade', to: { name: 'activity-settings' } }"
    >
      <template #actions>
        <nav class="flex items-center gap-2" aria-label="Outras semanas">
          <RouterLink
            :to="{ name: 'weekly-recap', params: { date: previous } }"
            class="grid size-10 place-items-center rounded-full border-2 border-line focus-ring hover:bg-hover"
            aria-label="Semana anterior"
          >
            <AppIcon name="chevronLeft" class="size-5" />
          </RouterLink>
          <RouterLink
            v-if="next"
            :to="{ name: 'weekly-recap', params: { date: next } }"
            class="grid size-10 place-items-center rounded-full border-2 border-line focus-ring hover:bg-hover"
            aria-label="Semana seguinte"
          >
            <AppIcon name="chevronRight" class="size-5" />
          </RouterLink>
          <span
            v-else
            class="grid size-10 place-items-center rounded-full border-2 border-line text-muted opacity-40"
            aria-hidden="true"
          >
            <AppIcon name="chevronRight" class="size-5" />
          </span>
        </nav>
      </template>
    </PageHero>

    <AsyncState
      :loading="week.loading.value"
      :error="week.error.value"
      :empty="empty"
      @retry="week.reload"
    >
      <template #loading>
        <div class="h-28 animate-pulse rounded-xl bg-hover" />
      </template>
      <template #empty>
        Nada para contar de {{ range }}. O que você concluir na
        <RouterLink to="/biblioteca" class="tap font-semibold text-accent hover:underline">
          sua biblioteca
        </RouterLink>
        aparece aqui.
      </template>

      <div v-if="data" class="flex flex-col divide-y divide-line">
        <div class="flex flex-col gap-4 pb-8">
          <dl
            v-if="numbers.length"
            class="grid grid-cols-2 gap-px overflow-hidden rounded-xl border-2 border-line bg-line md:grid-cols-4"
          >
            <div
              v-for="item in numbers"
              :key="item.label"
              class="flex flex-col gap-1 bg-canvas p-5"
            >
              <dt class="order-2 text-sm text-muted">{{ item.label }}</dt>
              <dd class="text-3xl font-black text-ink-strong">{{ item.count }}</dd>
            </div>
          </dl>
          <p v-if="data.hours" class="text-sm text-muted">
            Cerca de {{ timeText(data.hours) }} de anime (estimativa com 24 minutos por episódio).
          </p>
        </div>

        <div v-if="data.completed.length" class="flex flex-col gap-6 py-8">
          <h2 class="text-lg font-bold md:text-xl">Você concluiu</h2>
          <ul class="grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-6">
            <li v-for="anime in data.completed" :key="anime.id">
              <CoverCard
                :to="entryRoute(anime.id)"
                :title="title(anime)"
                :image="anime.image"
                :score="anime.score"
              />
            </li>
          </ul>
          <p v-if="data.completed_count > data.completed.length" class="text-sm text-muted">
            E mais {{ plural(data.completed_count - data.completed.length, 'anime', 'animes') }}.
          </p>
        </div>

        <div v-if="data.achievements.length" class="flex flex-col gap-4 py-8">
          <h2 class="text-lg font-bold md:text-xl">Conquistas</h2>
          <ul class="flex flex-col gap-3">
            <li
              v-for="achievement in data.achievements"
              :key="achievement.key"
              class="flex items-center gap-3 font-semibold"
            >
              <span
                class="grid size-10 shrink-0 place-items-center rounded-full bg-brand text-on-brand"
              >
                <AppIcon :name="iconOf(achievement.icon)" class="size-5" />
              </span>
              {{ achievement.name }}
            </li>
          </ul>
        </div>
      </div>
    </AsyncState>
  </section>
</template>
