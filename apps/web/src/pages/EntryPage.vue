<script setup lang="ts">
import { computed, nextTick, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { catalogApi, libraryApi, privacyApi } from '@/api';
import type { LibraryEntry, SeasonEntry, Visibility } from '@/api/types';
import { useAction, useAsync } from '@/composables/useAsync';
import { useHiddenReviews } from '@/composables/useHiddenReviews';
import { useSession } from '@/composables/useSession';
import { useToast } from '@/composables/useToast';
import { useLibraryRemoval } from '@/composables/useLibraryRemoval';
import { useOwner } from '@/composables/useOwner';
import { characterRoute, rateLabel, reviewSocial } from '@/lib/library';
import { errorMessage } from '@/lib/http';
import { favoritesRoute } from '@/lib/favorites';
import {
  audiences,
  formatDate,
  formatScore,
  plural,
  seasonLabel,
  workTitle,
  yearRange,
} from '@/lib/format';
import { animeTypeLabel, groupSeasons, seasonsSummary } from '@/lib/seasons';
import ActionMenu from '@/components/ui/ActionMenu.vue';
import { hidesReview } from '@/lib/spoiler';
import AppIcon from '@/components/ui/AppIcon.vue';
import AppTabs from '@/components/ui/AppTabs.vue';
import AsyncState from '@/components/ui/AsyncState.vue';
import ChipList from '@/components/ui/ChipList.vue';
import FavoriteButton from '@/components/ui/FavoriteButton.vue';
import AudienceDialog from '@/components/ui/AudienceDialog.vue';
import CoverImage from '@/components/ui/CoverImage.vue';
import DescriptionBlock from '@/components/ui/DescriptionBlock.vue';
import PaginationBar from '@/components/ui/PaginationBar.vue';
import StatusPill from '@/components/ui/StatusPill.vue';
import OwnedMark from '@/components/ui/OwnedMark.vue';
import RecordStrip from '@/components/ui/RecordStrip.vue';
import EntryEditor from '@/components/anime/EntryEditor.vue';
import SeasonEditor from '@/components/anime/SeasonEditor.vue';
import RelatedFranchises from '@/components/anime/RelatedFranchises.vue';
import SeasonGroupList from '@/components/anime/SeasonGroupList.vue';
import SeasonItem from '@/components/anime/SeasonItem.vue';
import CharacterTile from '@/components/character/CharacterTile.vue';
import ReviewBlock from '@/components/ui/ReviewBlock.vue';
import SpoilerGuard from '@/components/ui/SpoilerGuard.vue';
import ReviewActions from '@/components/social/ReviewActions.vue';
import AddToCollectionDialog from '@/components/collection/AddToCollectionDialog.vue';
import ShareDialog from '@/components/share/ShareDialog.vue';

/** `userId` vem da rota dentro de um perfil (entrada de outra pessoa, só leitura). */
const props = defineProps<{ id: string; userId?: string }>();
const router = useRouter();
const route = useRoute();
const { isVerified, user } = useSession();
const collecting = ref(false);
const sharing = ref(false);
const { ownerId, isMe, name } = useOwner(() => props.userId);

const entry = useAsync((signal) => libraryApi.show(Number(props.id), signal), {
  watch: [() => props.id],
});
const franchise = useAsync(
  async (signal) =>
    entry.data.value ? catalogApi.franchise(entry.data.value.franchise_id, signal) : undefined,
  { watch: [() => entry.data.value?.franchise_id], immediate: false },
);
const statuses = useAsync((signal) => libraryApi.statuses(signal));

type Tab = 'overview' | 'seasons' | 'characters' | 'review';
// `?aba=temporadas`: volta da página de uma temporada direto para a lista delas.
const tab = ref<Tab>(route.query.aba === 'temporadas' ? 'seasons' : 'overview');
const tabs = computed(() => [
  { value: 'overview' as const, label: 'Visão geral' },
  { value: 'seasons' as const, label: 'Temporadas e extras' },
  { value: 'characters' as const, label: 'Personagens' },
  { value: 'review' as const, label: isMe.value ? 'Minha resenha' : `Resenha de ${name.value}` },
]);
const backRoute = computed(() =>
  isMe.value ? '/biblioteca' : { name: 'user-library', params: { id: ownerId.value } },
);

// Personagens só são buscados quando a aba é aberta.
const characterPage = ref(1);
const characters = useAsync(
  async (signal) =>
    entry.data.value
      ? catalogApi.characters(entry.data.value.franchise_id, characterPage.value, signal)
      : undefined,
  { watch: [characterPage], immediate: false },
);
// Histórico de resenhas: também só é buscado ao abrir a aba (e de novo depois de salvar).
const historyPage = ref(1);
const history = useAsync(
  (signal) => libraryApi.reviewHistory(Number(props.id), historyPage.value, signal),
  {
    watch: [historyPage],
    immediate: false,
  },
);
const pastReviews = computed(() =>
  (history.data.value?.data ?? []).filter((item) => item.id !== review.value?.id),
);

watch(tab, (value) => {
  if (value === 'characters' && !characters.data.value) void characters.reload();
  if (value === 'review' && !history.data.value) void history.reload();
});

const work = computed(() => {
  const data = entry.data.value;
  if (!data) return undefined;
  const details = franchise.data.value;
  const main = details?.studios?.find((studio) => studio.is_main) ?? details?.studios?.[0];
  const first = details?.seasons?.[0];
  return {
    title: workTitle(details ?? data.franchise),
    original:
      details?.title_japanese ||
      (details && details.title !== workTitle(details) ? details.title : ''),
    image: details?.image ?? data.franchise.image,
    description: details?.description,
    genres: details?.genres?.map((genre) => genre.name) ?? [],
    meta: [
      yearRange(details?.year_start, details?.year_end),
      details?.episodes_total ? plural(details.episodes_total, 'episódio', 'episódios') : '',
      main?.name ?? '',
    ].filter(Boolean),
    info: [
      { label: 'Formato', value: animeTypeLabel(first?.type) },
      { label: 'Episódios', value: details?.episodes_total },
      { label: 'Temporada', value: seasonLabel(first?.season, first?.season_year) },
      { label: 'Estúdio', value: main?.name },
    ].filter((item) => item.value !== undefined && item.value !== null && item.value !== ''),
  };
});
const review = computed(() => entry.data.value?.reviews?.find((item) => item.is_current));
// Resenha escondida: comentários e versões anteriores só aparecem depois que ela é aberta.
const revealed = ref(false);
const locked = computed(
  () =>
    !!review.value &&
    !revealed.value &&
    hidesReview(
      { ownerId: entry.data.value?.user_id, franchiseId: entry.data.value?.franchise_id },
      user.value,
    ),
);

// Temporadas, filmes e especiais da franquia, separados pelo tipo (a API manda pela estreia).
const seasonGroups = computed(() =>
  groupSeasons(entry.data.value?.seasons ?? [], (season) => season.anime),
);
const seasonsLine = computed(() => seasonsSummary(seasonGroups.value));
const franchiseCompleted = computed(() => entry.data.value?.status?.status === 'Completed');
// O <dialog> só abre quando `open` muda depois de montado: monta com a temporada e abre em seguida.
const editingSeason = ref<SeasonEntry | null>(null);
const seasonOpen = ref(false);
async function editSeason(season: SeasonEntry) {
  editingSeason.value = season;
  await nextTick();
  seasonOpen.value = true;
}
function onSeasonSaved(updated: SeasonEntry) {
  const data = entry.data.value;
  if (data?.seasons) {
    entry.data.value = {
      ...data,
      seasons: data.seasons.map((season) =>
        // A resposta da temporada não traz spin_off (só vem com a franquia inteira): mantém o anterior.
        season.id === updated.id
          ? { ...season, ...updated, anime: { ...season.anime, ...updated.anime } }
          : season,
      ),
    };
  }
  seasonOpen.value = false;
  toast.success('Avaliação salva.');
  // A nota da franquia pode ser a média das temporadas: busca de novo em segundo plano.
  void entry.reload();
}

const toast = useToast();
const hiddenReviews = useHiddenReviews();
const editing = ref(false);
function onSaved(updated: LibraryEntry) {
  entry.data.value = { ...entry.data.value!, ...updated };
  editing.value = false;
  if (history.data.value) void history.reload();
  toast.success('Avaliação salva.');
}

// "Privacidade", nos três pontinhos: salva na hora, junto com a resenha atual.
const privacy = useAsync(
  async (signal) => (isMe.value ? await privacyApi.get(signal) : undefined),
  { watch: [isMe] },
);
const choosingAudience = ref(false);
async function setAudience(value: Visibility) {
  const current = entry.data.value;
  if (!current || value === current.visibility) return;
  try {
    const { data } = await libraryApi.update(current.id, {
      visibility: value,
      review_visibility: value,
    });
    if (entry.data.value?.id === data.id) entry.data.value = { ...entry.data.value, ...data };
    toast.success(`Privacidade: ${audiences[value].label}.`);
  } catch (error) {
    toast.error(errorMessage(error));
  }
}

const favorite = useAction(async () => {
  const details = franchise.data.value;
  if (!details) return;
  const result = await catalogApi.favoriteFranchise(details.id, !!details.viewer_favorited);
  franchise.data.value = { ...details, viewer_favorited: result.viewer_favorited };
  if (result.viewer_favorited)
    toast.success('Adicionado aos favoritos.', {
      label: 'Ver',
      run: () => void router.push(favoritesRoute('animes')),
    });
  else toast.success('Removido dos favoritos.');
});

// Depois de confirmar, o aviso ainda oferece "Desfazer": a remoção só chega à API depois dele.
const { remove: removeEntry } = useLibraryRemoval();
async function remove() {
  if (!(await removeEntry(Number(props.id), work.value?.title ?? 'Anime'))) return;
  editing.value = false;
  void router.push({ name: 'library' });
}
</script>

<template>
  <section class="flex flex-col gap-10 page-x py-8 md:py-10">
    <nav class="-mb-5 flex min-w-0 items-center gap-3 text-sm text-muted" aria-label="Trilha">
      <RouterLink :to="backRoute" class="tap shrink-0 transition-colors hover:text-accent">
        ← {{ isMe ? 'Minha biblioteca' : `Biblioteca de ${name}` }}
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
      <template v-if="entry.data.value && work">
        <!-- Apresentação -->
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
                ✦ {{ isMe ? 'Minha biblioteca' : `Biblioteca de ${name}` }}
              </p>
              <h1 class="text-2xl font-bold text-ink-strong md:text-4xl">{{ work.title }}</h1>
              <p v-if="work.original" class="text-muted">{{ work.original }}</p>
            </div>
            <p v-if="work.meta.length" class="flex flex-wrap gap-3 text-sm text-muted">
              <template v-for="(item, index) in work.meta" :key="item">
                <span v-if="index" aria-hidden="true">·</span><span>{{ item }}</span>
              </template>
            </p>
            <ChipList :items="work.genres" />

            <!-- Registro pessoal em uma linha, como numa ficha: nota, tier e status. -->
            <RecordStrip
              :score="entry.data.value.score"
              :tier="entry.data.value.tier"
              :score-label="isMe ? 'Sua nota' : `Nota de ${name}`"
            >
              <div>
                <dt class="sr-only">Status</dt>
                <dd><StatusPill :status="entry.data.value.status?.status" /></dd>
              </div>
            </RecordStrip>
            <p
              v-if="isMe && entry.data.value.needs_review"
              class="-mt-2 text-sm text-amber-700 dark:text-amber-300"
            >
              Falta a resenha para concluir este anime.
            </p>
            <OwnedMark v-if="isMe">Na minha biblioteca</OwnedMark>
            <div class="flex flex-wrap items-center gap-3">
              <button
                v-if="isMe"
                type="button"
                class="inline-flex items-center gap-2 rounded-lg bg-brand px-5 py-3 text-sm font-semibold text-on-brand focus-ring transition-colors hover:bg-brand-hover disabled:opacity-60"
                :disabled="!isVerified"
                @click="editing = true"
              >
                <AppIcon name="pencil" class="size-4" /> {{ rateLabel(entry.data.value) }}
              </button>
              <FavoriteButton
                subject="anime"
                :active="!!franchise.data.value?.viewer_favorited"
                :disabled="!franchise.data.value || favorite.pending.value || !isVerified"
                @click="favorite.run"
              />
              <ActionMenu
                bordered
                class="[&>button]:border-line! [&>button]:p-3"
                :label="`Mais opções de ${work.title}`"
                :items="[
                  {
                    label: 'Adicionar a uma coleção',
                    icon: 'plus',
                    disabled: !isVerified,
                    run: () => (collecting = true),
                  },
                  ...(isMe
                    ? [
                        {
                          label: `Privacidade: ${audiences[entry.data.value.visibility].label}`,
                          icon: entry.data.value.visibility === 'private' ? 'lock' : 'eye',
                          disabled: !isVerified || !privacy.data.value,
                          run: () => (choosingAudience = true),
                        } as const,
                      ]
                    : []),
                  { label: 'Compartilhar', icon: 'share', run: () => (sharing = true) },
                  ...hiddenReviews.menuItems(entry.data.value.franchise_id, work.title),
                  ...(isMe
                    ? [
                        {
                          label: 'Remover da biblioteca',
                          icon: 'trash',
                          danger: true,
                          disabled: !isVerified,
                          run: remove,
                        } as const,
                      ]
                    : []),
                ]"
              />
              <AudienceDialog
                :open="choosingAudience"
                :item-name="work.title"
                :allowed="privacy.data.value?.allowed_visibilities ?? []"
                :current="entry.data.value.visibility"
                @close="choosingAudience = false"
                @pick="setAudience"
              />
              <ShareDialog
                :open="sharing"
                :attachment="{ type: 'franchise', id: entry.data.value.franchise_id }"
                :item-name="work.title"
                @close="sharing = false"
              />
              <AddToCollectionDialog
                v-if="entry.data.value"
                :open="collecting"
                kind="anime"
                :item-id="entry.data.value.franchise_id"
                :item-name="work?.title ?? 'Anime'"
                @close="collecting = false"
              />
            </div>
            <p
              v-if="favorite.error.value"
              class="text-sm text-red-600 dark:text-red-400"
              role="alert"
            >
              {{ favorite.error.value }}
            </p>
          </div>
        </div>

        <!-- Abas -->
        <div class="flex flex-col gap-8">
          <AppTabs v-model="tab" :tabs="tabs" />

          <div
            v-if="tab === 'overview'"
            id="panel-overview"
            role="tabpanel"
            aria-labelledby="tab-overview"
            class="flex flex-col gap-8"
          >
            <div class="flex flex-col gap-4">
              <h2 class="text-lg font-bold md:text-xl">Sinopse</h2>
              <p v-if="franchise.loading.value" class="h-24 animate-pulse rounded-lg bg-hover" />
              <DescriptionBlock
                v-else
                :description="work.description"
                empty="Sinopse indisponível."
              />
            </div>
            <p v-if="seasonsLine" class="text-sm text-muted">
              {{ seasonsLine }} ·
              <button
                type="button"
                class="tap font-medium text-accent underline-offset-4 hover:underline"
                @click="tab = 'seasons'"
              >
                Ver temporadas e extras
              </button>
            </p>
            <div
              v-if="work.info.length"
              class="flex flex-col gap-6 rounded-xl border border-line p-6"
            >
              <h2 class="text-lg font-bold">Informações do anime</h2>
              <dl class="grid grid-cols-2 gap-6 lg:grid-cols-4">
                <div v-for="item in work.info" :key="item.label" class="flex flex-col gap-2">
                  <dt class="text-xs text-muted">{{ item.label }}</dt>
                  <dd class="font-medium">{{ item.value }}</dd>
                </div>
              </dl>
            </div>
            <RelatedFranchises :franchises="franchise.data.value?.related_franchises ?? []" />
          </div>

          <div
            v-else-if="tab === 'seasons'"
            id="panel-seasons"
            role="tabpanel"
            aria-labelledby="tab-seasons"
          >
            <SeasonGroupList :groups="seasonGroups">
              <template #item="{ item }">
                <SeasonItem
                  :season="item"
                  :list-id="entry.data.value.id"
                  :user-id="isMe ? undefined : ownerId"
                  :editable="isMe"
                  :disabled="!isVerified"
                  @edit="editSeason(item)"
                />
              </template>
            </SeasonGroupList>
          </div>

          <div
            v-else-if="tab === 'characters'"
            id="panel-characters"
            role="tabpanel"
            aria-labelledby="tab-characters"
            class="flex flex-col gap-6"
          >
            <h2 class="text-lg font-bold md:text-xl">Personagens</h2>
            <AsyncState
              :loading="characters.loading.value"
              :error="characters.error.value"
              :empty="!characters.data.value?.data.length"
              empty-text="Nenhum personagem cadastrado para este anime."
              @retry="characters.reload"
            >
              <ul class="grid grid-cols-[repeat(auto-fill,minmax(min(100%,150px),1fr))] gap-4">
                <li v-for="character in characters.data.value?.data" :key="character.id">
                  <CharacterTile
                    :name="character.name"
                    :subtitle="character.name_kanji"
                    :image="character.image"
                    :to="characterRoute(character.id)"
                  />
                </li>
              </ul>
              <PaginationBar
                v-if="characters.data.value"
                class="mt-6"
                :page="characters.data.value.meta.current_page"
                :last-page="characters.data.value.meta.last_page"
                @change="characterPage = $event"
              />
            </AsyncState>
          </div>

          <div v-else id="panel-review" role="tabpanel" aria-labelledby="tab-review">
            <ReviewBlock
              v-if="review"
              v-model:revealed="revealed"
              :text="review.review"
              :spoiler="review.contains_spoilers"
              :owner-id="isMe ? user?.id : ownerId"
              :franchise-id="entry.data.value.franchise_id"
              :meta="`Escrita em ${formatDate(review.created_at, 'long')}${
                entry.data.value.score != null
                  ? ` · nota ${formatScore(entry.data.value.score)}`
                  : ''
              }`"
            >
              <template v-if="isMe && isVerified" #actions>
                <button
                  type="button"
                  class="tap underline-offset-4 transition-colors hover:text-ink hover:underline"
                  @click="editing = true"
                >
                  Editar
                </button>
              </template>
            </ReviewBlock>
            <ReviewActions
              v-if="review"
              class="mt-6"
              kind="franchise"
              :review-id="review.id"
              :social="reviewSocial(review)"
              :owner-id="isMe ? user?.id : ownerId"
              :franchise="{ id: entry.data.value.franchise_id, title: work.title }"
              :revealed="revealed"
            />
            <p v-else-if="!isMe" class="text-muted">
              {{ name }} ainda não escreveu sobre {{ work.title }}.
            </p>
            <button
              v-else
              type="button"
              class="w-full max-w-3xl rounded-xl border border-dashed border-line px-6 py-10 text-start text-muted transition-colors hover:border-brand-strong hover:text-ink disabled:pointer-events-none"
              :disabled="!isVerified"
              @click="editing = true"
            >
              Você ainda não escreveu nada sobre {{ work.title }}.
              <span class="font-medium text-accent">Escrever agora</span>
            </button>

            <!-- Versões anteriores: a API guarda cada edição da resenha -->
            <section v-if="pastReviews.length && !locked" class="mt-12 flex flex-col gap-6">
              <h3 class="text-sm text-muted">
                Versões anteriores
                <span class="tabular-nums">({{ pastReviews.length }})</span>
              </h3>
              <ol class="flex flex-col border-s border-line">
                <li
                  v-for="item in pastReviews"
                  :key="item.id"
                  class="relative flex flex-col gap-2 ps-6 pb-8 last:pb-0"
                >
                  <span
                    class="absolute -start-1 top-1.5 size-2 rounded-full bg-line"
                    aria-hidden="true"
                  />
                  <p class="text-xs text-muted">
                    Versão {{ item.version_number }} ·
                    {{ formatDate(item.created_at, 'long') }}
                  </p>
                  <SpoilerGuard
                    :spoiler="item.contains_spoilers"
                    :owner-id="isMe ? user?.id : ownerId"
                    :franchise-id="review ? null : entry.data.value.franchise_id"
                  >
                    <p
                      class="leading-relaxed whitespace-pre-line text-slate-600 dark:text-gray-400"
                    >
                      {{ item.review }}
                    </p>
                  </SpoilerGuard>
                </li>
              </ol>
              <PaginationBar
                v-if="history.data.value && history.data.value.meta.last_page > 1"
                :page="history.data.value.meta.current_page"
                :last-page="history.data.value.meta.last_page"
                @change="historyPage = $event"
              />
            </section>
            <p v-else-if="history.error.value" class="mt-8 text-sm text-muted">
              Não foi possível carregar o histórico.
              <button type="button" class="text-accent hover:underline" @click="history.reload">
                Tentar de novo
              </button>
            </p>
          </div>
        </div>

        <EntryEditor
          v-if="isMe"
          :open="editing"
          :title="work.title"
          :entry="entry.data.value"
          :statuses="statuses.data.value ?? []"
          :audiences="privacy.data.value?.allowed_visibilities ?? []"
          @close="editing = false"
          @saved="onSaved"
          @remove="remove"
        />
        <SeasonEditor
          v-if="isMe && editingSeason"
          :open="seasonOpen"
          :title="workTitle(editingSeason.anime)"
          :list-id="entry.data.value.id"
          :season="editingSeason"
          :statuses="statuses.data.value ?? []"
          :locked="franchiseCompleted"
          :audiences="privacy.data.value?.allowed_visibilities ?? []"
          :list-visibility="entry.data.value.visibility"
          @close="seasonOpen = false"
          @saved="onSeasonSaved"
        />
      </template>
    </AsyncState>
  </section>
</template>
