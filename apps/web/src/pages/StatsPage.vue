<script setup lang="ts">
import { computed } from 'vue';
import { profileApi } from '@/api';
import { useAsync } from '@/composables/useAsync';
import { useSession } from '@/composables/useSession';
import { formatScore, plural } from '@/lib/format';
import { genreBars, genreScoreBars, histogramBars, modeScore, statusBars } from '@/lib/stats';
import AsyncState from '@/components/ui/AsyncState.vue';
import BarList from '@/components/ui/BarList.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import ColumnChart from '@/components/ui/ColumnChart.vue';
import PageHero from '@/components/ui/PageHero.vue';
import SectionHeader from '@/components/ui/SectionHeader.vue';

/** Sem `id` são as minhas estatísticas; com `id`, as de outra pessoa (só o que ela deixa ver). */
const props = defineProps<{ id?: string }>();
const session = useSession();

const userId = computed(() => (props.id ? Number(props.id) : session.user.value?.id));
const isMe = computed(() => !props.id || Number(props.id) === session.user.value?.id);

const profile = useAsync(
  (signal) => profileApi.show(isMe.value ? undefined : userId.value, signal),
  { watch: [userId] },
);
const stats = useAsync(
  (signal) =>
    userId.value ? profileApi.stats(userId.value, signal) : Promise.reject(new Error('Sem sessão')),
  { watch: [userId] },
);
const canView = computed(() => isMe.value || !!profile.data.value?.can_view_content);

const data = computed(() => stats.data.value);
const histogram = computed(() => (data.value ? histogramBars(data.value) : []));
const mode = computed(() => (data.value ? modeScore(data.value) : null));
const genres = computed(() => (data.value ? genreBars(data.value) : []));
const genreScores = computed(() => (data.value ? genreScoreBars(data.value) : []));
const statuses = computed(() => (data.value ? statusBars(data.value) : []));

const tiles = computed(() => {
  const value = data.value;
  if (!value) return [];
  return [
    { label: value.total === 1 ? 'anime' : 'animes', value: String(value.total) },
    {
      label: 'nota média',
      value: formatScore(value.average_score),
      hint: value.scored_count ? `de ${plural(value.scored_count, 'nota', 'notas')}` : undefined,
    },
    { label: 'gênero mais comum', value: value.top_genre ?? '—' },
    {
      label: value.perfect_count === 1 ? 'nota 10' : 'notas 10',
      value: String(value.perfect_count),
    },
  ];
});

const owner = computed(() => (isMe.value ? 'Suas' : `De ${profile.data.value?.name ?? '…'}`));
const back = computed(() =>
  isMe.value ? { name: 'profile' } : { name: 'profile', params: { id: userId.value } },
);
</script>

<template>
  <section class="flex flex-col gap-12 page-x py-12 md:py-16">
    <div class="flex flex-col gap-4">
      <PageHero
        :eyebrow="owner"
        title="Estatísticas"
        subtitle="Tudo o que está na biblioteca de animes, desde o começo."
      />
      <BaseButton class="self-start" variant="outline" size="sm" :to="back">
        ← Voltar ao perfil
      </BaseButton>
    </div>

    <p v-if="profile.data.value && !canView" class="text-muted">
      Este perfil é privado. Siga {{ profile.data.value.name }} para ver as estatísticas.
    </p>

    <AsyncState
      v-else
      :loading="stats.loading.value && !data"
      :error="stats.error.value"
      :empty="data?.total === 0"
      :empty-text="
        isMe ? 'Adicione animes à biblioteca para ver suas estatísticas.' : 'Nenhum anime à vista.'
      "
      @retry="stats.reload"
    >
      <template v-if="data">
        <dl
          class="grid grid-cols-2 gap-px overflow-hidden rounded-xl border border-line bg-line md:grid-cols-4"
        >
          <div v-for="tile in tiles" :key="tile.label" class="flex flex-col gap-1 bg-canvas p-5">
            <dt class="order-2 text-sm text-muted">
              {{ tile.label }}
              <span v-if="tile.hint" class="block text-xs">{{ tile.hint }}</span>
            </dt>
            <dd class="order-1 truncate text-3xl font-bold text-ink-strong tabular-nums">
              {{ tile.value }}
            </dd>
          </div>
        </dl>

        <div class="grid gap-12 lg:grid-cols-2">
          <section class="flex flex-col gap-6">
            <SectionHeader title="Distribuição das notas" />
            <p v-if="!data.scored_count" class="text-muted">Nenhum anime com nota ainda.</p>
            <template v-else>
              <ColumnChart
                :bars="histogram"
                label="Animes por nota"
                :highlight="mode === null ? null : String(mode)"
              />
              <p class="text-sm text-muted">
                A nota mais frequente é <strong class="text-ink-strong">{{ mode }}</strong>.
              </p>
            </template>
          </section>

          <section class="flex flex-col gap-6">
            <SectionHeader title="Status" />
            <BarList :bars="statuses" label="Animes por status" />
          </section>

          <section class="flex flex-col gap-6">
            <SectionHeader title="Gêneros mais assistidos" />
            <p v-if="!genres.length" class="text-muted">Nenhum gênero cadastrado.</p>
            <BarList v-else :bars="genres" label="Animes por gênero" />
          </section>

          <section class="flex flex-col gap-6">
            <SectionHeader title="Nota média por gênero" />
            <p v-if="!genreScores.length" class="text-muted">Nenhum gênero com nota ainda.</p>
            <BarList
              v-else
              :bars="genreScores"
              label="Nota média por gênero"
              :format="(value) => formatScore(value)"
            />
          </section>
        </div>
      </template>
    </AsyncState>
  </section>
</template>
