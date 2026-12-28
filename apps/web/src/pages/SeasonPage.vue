<script setup lang="ts">
import { computed, nextTick, ref } from 'vue';
import { catalogApi, libraryApi, privacyApi } from '@/api';
import type { SeasonEntry } from '@/api/types';
import { useAsync } from '@/composables/useAsync';
import { useOwner } from '@/composables/useOwner';
import { useSession } from '@/composables/useSession';
import { useToast } from '@/composables/useToast';
import { completionLabel } from '@/lib/completion';
import { plural, seasonLabel, workTitle } from '@/lib/format';
import { entryRoute, seasonRoute } from '@/lib/library';
import { animeTypeLabel, groupSeasons, hasPremiered, premiereLabel } from '@/lib/seasons';
import AsyncState from '@/components/ui/AsyncState.vue';
import ChipList from '@/components/ui/ChipList.vue';
import CoverImage from '@/components/ui/CoverImage.vue';
import DescriptionBlock from '@/components/ui/DescriptionBlock.vue';
import RecordStrip from '@/components/ui/RecordStrip.vue';
import StatusPill from '@/components/ui/StatusPill.vue';
import SeasonEditor from '@/components/anime/SeasonEditor.vue';
import SeasonReview from '@/components/anime/SeasonReview.vue';

/**
 * Uma temporada, filme ou especial de uma entrada da biblioteca: ficha do catálogo, o registro
 * de quem é dono (nota, status, datas) e a resenha com as versões anteriores.
 * `userId` vem da rota dentro de um perfil (só leitura).
 */
const props = defineProps<{ id: string; seasonId: string; userId?: string }>();
const { isVerified, user } = useSession();
const { ownerId, isMe, name } = useOwner(() => props.userId);
const toast = useToast();

const entry = useAsync((signal) => libraryApi.show(Number(props.id), signal), {
  watch: [() => props.id],
});
const statuses = useAsync((signal) => libraryApi.statuses(signal));
// Na ordem da aba "Temporadas e extras" (temporadas, spin-offs, filmes, extras), para
// "Anterior" e "Próxima" seguirem o que a pessoa viu na lista.
const seasons = computed(() =>
  groupSeasons(entry.data.value?.seasons ?? [], (item) => item.anime).flatMap(
    (group) => group.items,
  ),
);
const index = computed(() => seasons.value.findIndex((item) => item.id === Number(props.seasonId)));
const season = computed<SeasonEntry | undefined>(() => seasons.value[index.value]);
// Sinopse, gêneros e estúdio vêm do catálogo (a entrada traz só o essencial de cada temporada).
const details = useAsync(
  async (signal) => (season.value ? catalogApi.anime(season.value.anime_id, signal) : undefined),
  { watch: [() => season.value?.anime_id] },
);
const privacy = useAsync(
  async (signal) => (isMe.value ? await privacyApi.get(signal) : undefined),
  { watch: [isMe] },
);
const missing = computed(() => !!entry.data.value && !season.value);

const entryTitle = computed(() => (entry.data.value ? workTitle(entry.data.value.franchise) : '…'));
const entryLink = computed(() => ({
  ...(entryRoute(Number(props.id), ownerId.value) as object),
  query: { aba: 'temporadas' },
}));
const backRoute = computed(() =>
  isMe.value ? '/biblioteca' : { name: 'user-library', params: { id: ownerId.value } },
);

const work = computed(() => {
  const current = season.value;
  if (!current) return undefined;
  const anime = { ...current.anime, ...details.data.value };
  const main = anime.studios?.find((studio) => studio.is_main) ?? anime.studios?.[0];
  return {
    title: workTitle(anime),
    original: anime.title_japanese || (anime.title !== workTitle(anime) ? anime.title : ''),
    image: anime.image,
    description: anime.description,
    genres: anime.genres?.map((genre) => genre.name) ?? [],
    meta: [
      animeTypeLabel(anime.type),
      seasonLabel(anime.season, anime.season_year),
      anime.episodes ? plural(anime.episodes, 'episódio', 'episódios') : '',
      main?.name ?? '',
    ].filter(Boolean),
    premiered: hasPremiered(anime),
    premiere: premiereLabel(anime),
  };
});
const progress = computed(() => {
  const current = season.value;
  if (current?.progress == null) return '';
  const total = current.anime.episodes;
  return total
    ? `${current.progress}/${total} episódios`
    : plural(current.progress, 'episódio', 'episódios');
});
const hasReview = computed(() => !!season.value?.reviews?.some((item) => item.is_current));

const neighbor = (offset: number) => {
  const item = seasons.value[index.value + offset];
  return item && index.value >= 0
    ? { title: workTitle(item.anime), to: seasonRoute(Number(props.id), item.id, ownerId.value) }
    : undefined;
};
const previous = computed(() => neighbor(-1));
const next = computed(() => neighbor(1));

// O <dialog> só abre quando `open` muda depois de montado.
const editorMounted = ref(false);
const editorOpen = ref(false);
async function edit() {
  editorMounted.value = true;
  await nextTick();
  editorOpen.value = true;
}
function onSaved(updated: SeasonEntry) {
  const data = entry.data.value;
  if (data?.seasons) {
    entry.data.value = {
      ...data,
      seasons: data.seasons.map((item) =>
        item.id === updated.id
          ? { ...item, ...updated, anime: { ...item.anime, ...updated.anime } }
          : item,
      ),
    };
  }
  editorOpen.value = false;
  toast.success('Avaliação salva.');
  // A nota da franquia pode ser a média das temporadas: busca de novo em segundo plano.
  void entry.reload();
}
</script>

<template>
  <section class="flex flex-col gap-10 page-x py-8 md:py-10">
    <nav class="-mb-5 flex min-w-0 items-center gap-3 text-sm text-muted" aria-label="Trilha">
      <RouterLink :to="backRoute" class="tap shrink-0 transition-colors hover:text-accent">
        ← {{ isMe ? 'Minha biblioteca' : `Biblioteca de ${name}` }}
      </RouterLink>
      <span aria-hidden="true">/</span>
      <RouterLink :to="entryLink" class="min-w-0 truncate transition-colors hover:text-accent">
        {{ entryTitle }}
      </RouterLink>
      <span aria-hidden="true">/</span>
      <span class="min-w-0 truncate text-ink-strong">{{ work?.title ?? '…' }}</span>
    </nav>

    <AsyncState
      page
      :loading="entry.loading.value && !entry.data.value"
      :error="entry.error.value"
      @retry="entry.reload"
    >
      <p v-if="missing" class="text-muted">Esta temporada não faz parte da entrada.</p>
      <template v-else-if="season && work">
        <div class="flex flex-col items-start gap-8 sm:flex-row">
          <CoverImage
            large
            :src="work.image"
            :alt="work.title"
            class="cover-pop text-5xl sm:w-[30%]"
          />
          <div class="flex min-w-0 flex-1 flex-col gap-5">
            <div class="flex flex-col gap-2">
              <p class="text-xs font-semibold tracking-widest text-accent uppercase">
                ✦ {{ entryTitle }}
              </p>
              <h1 class="text-2xl font-bold text-ink-strong md:text-4xl">{{ work.title }}</h1>
              <p v-if="work.original" class="text-muted">{{ work.original }}</p>
            </div>
            <p v-if="work.meta.length" class="flex flex-wrap gap-3 text-sm text-muted">
              <template v-for="(item, position) in work.meta" :key="item">
                <span v-if="position" aria-hidden="true">·</span><span>{{ item }}</span>
              </template>
            </p>
            <ChipList :items="work.genres" />

            <RecordStrip
              :score="season.score"
              :tier="season.tier"
              :score-label="isMe ? 'Sua nota' : `Nota de ${name}`"
            >
              <div>
                <dt class="sr-only">Status</dt>
                <dd><StatusPill :status="season.status?.status" /></dd>
              </div>
            </RecordStrip>
            <p class="flex flex-wrap gap-x-4 gap-y-1 text-sm text-muted">
              <span v-if="progress" class="tabular-nums">{{ progress }}</span>
              <span v-if="season.completed_at">
                {{ completionLabel(season) }}
              </span>
              <span v-if="!work.premiered">{{ work.premiere }}</span>
            </p>
            <div v-if="isMe && work.premiered" class="flex flex-wrap items-center gap-3">
              <button
                type="button"
                class="rounded-lg bg-brand px-5 py-3 text-sm font-semibold text-on-brand focus-ring transition-colors hover:bg-brand-hover disabled:opacity-60"
                :disabled="!isVerified || !statuses.data.value"
                @click="edit"
              >
                Avaliar
              </button>
            </div>
          </div>
        </div>

        <div class="flex flex-col gap-4">
          <h2 class="text-lg font-bold md:text-xl">Sinopse</h2>
          <p
            v-if="details.loading.value && !details.data.value"
            class="h-24 animate-pulse rounded-lg bg-hover"
          />
          <DescriptionBlock v-else :description="work.description" empty="Sinopse indisponível." />
        </div>

        <div class="flex flex-col gap-6">
          <h2 class="text-lg font-bold md:text-xl">
            {{ isMe ? 'Minha resenha' : `Resenha de ${name}` }}
          </h2>
          <SeasonReview
            v-if="hasReview"
            :key="season.id"
            :season="season"
            :list-id="Number(id)"
            :owner-id="isMe ? user?.id : ownerId"
            :franchise="{ id: entry.data.value!.franchise_id, title: entryTitle }"
          />
          <p v-else class="text-muted">
            {{ isMe ? 'Você ainda não escreveu uma resenha desta temporada.' : 'Sem resenha.' }}
          </p>
        </div>

        <nav
          v-if="previous || next"
          class="grid gap-4 border-t border-line pt-8 sm:grid-cols-2"
          aria-label="Outras temporadas"
        >
          <RouterLink
            v-if="previous"
            :to="previous.to"
            class="flex lift flex-col gap-1 card border p-4 focus-ring"
          >
            <span class="text-xs text-muted">← Anterior</span>
            <span class="font-semibold text-ink-strong">{{ previous.title }}</span>
          </RouterLink>
          <span v-else aria-hidden="true" />
          <RouterLink
            v-if="next"
            :to="next.to"
            class="flex lift flex-col items-end gap-1 card border p-4 text-end focus-ring"
          >
            <span class="text-xs text-muted">Próxima →</span>
            <span class="font-semibold text-ink-strong">{{ next.title }}</span>
          </RouterLink>
        </nav>

        <SeasonEditor
          v-if="isMe && editorMounted"
          :open="editorOpen"
          :title="work.title"
          :list-id="Number(id)"
          :season="season"
          :statuses="statuses.data.value ?? []"
          :locked="entry.data.value?.status?.status === 'Completed'"
          :audiences="privacy.data.value?.allowed_visibilities ?? []"
          :list-visibility="entry.data.value?.visibility ?? 'private'"
          @close="editorOpen = false"
          @saved="onSaved"
        />
      </template>
    </AsyncState>
  </section>
</template>
