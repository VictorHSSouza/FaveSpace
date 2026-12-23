<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { useRouter } from 'vue-router';
import { catalogApi, libraryApi, privacyApi } from '@/api';
import type { Visibility } from '@/api/types';
import { useAction, useAsync } from '@/composables/useAsync';
import { useLibraryRemoval } from '@/composables/useLibraryRemoval';
import { useHiddenReviews } from '@/composables/useHiddenReviews';
import { useSession } from '@/composables/useSession';
import { useToast } from '@/composables/useToast';
import { ApiError } from '@/lib/http';
import { characterRoute, entryRoute, ownedEntryRoute } from '@/lib/library';
import { favoritesRoute } from '@/lib/favorites';
import { audiences, plural, seasonLabel, tenScale, workTitle, yearRange } from '@/lib/format';
import { animeTypeLabel, groupSeasons, seasonsSummary } from '@/lib/seasons';
import ActionMenu from '@/components/ui/ActionMenu.vue';
import AppIcon from '@/components/ui/AppIcon.vue';
import AppTabs from '@/components/ui/AppTabs.vue';
import AsyncState from '@/components/ui/AsyncState.vue';
import ChipList from '@/components/ui/ChipList.vue';
import FavoriteButton from '@/components/ui/FavoriteButton.vue';
import AudienceDialog from '@/components/ui/AudienceDialog.vue';
import CoverImage from '@/components/ui/CoverImage.vue';
import DescriptionBlock from '@/components/ui/DescriptionBlock.vue';
import PaginationBar from '@/components/ui/PaginationBar.vue';
import ScoreBadge from '@/components/ui/ScoreBadge.vue';
import CatalogSeasonItem from '@/components/anime/CatalogSeasonItem.vue';
import RelatedFranchises from '@/components/anime/RelatedFranchises.vue';
import SeasonGroupList from '@/components/anime/SeasonGroupList.vue';
import CharacterTile from '@/components/character/CharacterTile.vue';
import AddToCollectionDialog from '@/components/collection/AddToCollectionDialog.vue';
import ShareDialog from '@/components/share/ShareDialog.vue';

/**
 * Página de um anime no catálogo, para quem ainda não o tem na biblioteca: apresentação,
 * temporadas e extras e personagens, só leitura. Quem já tem vai para a própria entrada.
 */
const props = defineProps<{ id: string }>();
const router = useRouter();
const { isVerified } = useSession();
const toast = useToast();
const hiddenReviews = useHiddenReviews();
const { hidden } = useLibraryRemoval();
const collecting = ref(false);
const sending = ref(false);

const franchise = useAsync((signal) => catalogApi.franchise(Number(props.id), signal), {
  watch: [() => props.id],
});

// Já na biblioteca (e não removido agora há pouco): a página certa é a da entrada.
watch(
  () => franchise.data.value?.viewer_list_id,
  (listId) => {
    const target = ownedEntryRoute(listId, hidden);
    if (target) void router.replace(target);
  },
  { immediate: true },
);

type Tab = 'overview' | 'seasons' | 'characters';
const tab = ref<Tab>('overview');
const tabs = [
  { value: 'overview' as const, label: 'Visão geral' },
  { value: 'seasons' as const, label: 'Temporadas e extras' },
  { value: 'characters' as const, label: 'Personagens' },
];

const characterPage = ref(1);
const characters = useAsync(
  (signal) => catalogApi.characters(Number(props.id), characterPage.value, signal),
  { watch: [characterPage], immediate: false },
);
watch(tab, (value) => {
  if (value === 'characters' && !characters.data.value) void characters.reload();
});

const work = computed(() => {
  const details = franchise.data.value;
  if (!details) return undefined;
  const main = details.studios?.find((studio) => studio.is_main) ?? details.studios?.[0];
  const first = details.seasons?.[0];
  return {
    title: workTitle(details),
    original: details.title_japanese || (details.title !== workTitle(details) ? details.title : ''),
    image: details.image,
    description: details.description,
    score: tenScale(details.score_average),
    genres: details.genres?.map((genre) => genre.name) ?? [],
    meta: [
      yearRange(details.year_start, details.year_end),
      details.episodes_total ? plural(details.episodes_total, 'episódio', 'episódios') : '',
      main?.name ?? '',
    ].filter(Boolean),
    info: [
      { label: 'Formato', value: animeTypeLabel(first?.type) },
      { label: 'Episódios', value: details.episodes_total },
      { label: 'Temporada', value: seasonLabel(first?.season, first?.season_year) },
      { label: 'Estúdio', value: main?.name },
    ].filter((item) => item.value !== undefined && item.value !== null && item.value !== ''),
  };
});

const seasonGroups = computed(() =>
  groupSeasons(franchise.data.value?.seasons ?? [], (anime) => anime),
);
const seasonsLine = computed(() => seasonsSummary(seasonGroups.value));

// Quem vai ver o anime: começa na audiência padrão da conta.
const privacy = useAsync((signal) => privacyApi.get(signal));
const audience = ref<Visibility>();
const choosingAudience = ref(false);
function setAudience(value: Visibility) {
  audience.value = value;
  toast.info(`Ao adicionar, a privacidade será: ${audiences[value].label}.`);
}
watch(privacy.data, (saved) => (audience.value ??= saved?.default_visibility));

// Adicionar leva direto para a entrada nova, onde a pessoa avalia.
const add = useAction(async () => {
  const details = franchise.data.value;
  if (!details) return;
  try {
    const { data } = await libraryApi.add(details.id, audience.value);
    toast.success(`"${workTitle(details)}" foi adicionado à sua biblioteca.`);
    await router.push(entryRoute(data.id));
  } catch (error) {
    // Adicionado em outra aba: a API recusa e a página recarrega, levando à entrada.
    if (error instanceof ApiError && error.status === 422 && error.fields.franchise_id) {
      toast.info(`"${workTitle(details)}" já está na sua biblioteca.`);
      await franchise.reload();
      return;
    }
    throw error;
  }
});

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
</script>

<template>
  <section class="flex flex-col gap-10 page-x py-8 md:py-10">
    <nav class="-mb-5 flex min-w-0 items-center gap-3 text-sm text-muted" aria-label="Trilha">
      <RouterLink to="/explorar" class="tap shrink-0 transition-colors hover:text-accent">
        ← Explorar
      </RouterLink>
      <span aria-hidden="true">/</span>
      <span class="min-w-0 truncate text-ink-strong">{{ work?.title ?? '…' }}</span>
    </nav>

    <AsyncState
      page
      :loading="franchise.loading.value && !franchise.data.value"
      :error="franchise.error.value"
      @retry="franchise.reload"
    >
      <template v-if="franchise.data.value && work">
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
              <p class="text-xs font-semibold tracking-widest text-accent uppercase">✦ Catálogo</p>
              <h1 class="text-2xl font-bold text-ink-strong md:text-4xl">{{ work.title }}</h1>
              <p v-if="work.original" class="text-muted">{{ work.original }}</p>
            </div>
            <p v-if="work.meta.length" class="flex flex-wrap gap-3 text-sm text-muted">
              <template v-for="(item, index) in work.meta" :key="item">
                <span v-if="index" aria-hidden="true">·</span><span>{{ item }}</span>
              </template>
            </p>
            <ChipList :items="work.genres" />
            <p v-if="work.score != null" class="text-sm text-muted">
              <ScoreBadge :score="work.score" class="text-lg" /> média do catálogo
            </p>
            <div class="flex flex-wrap items-center gap-3">
              <button
                type="button"
                class="inline-flex items-center gap-2 rounded-lg bg-brand px-5 py-3 text-sm font-semibold text-on-brand focus-ring transition-colors hover:bg-brand-hover disabled:opacity-60"
                :disabled="!isVerified || add.pending.value"
                @click="add.run"
              >
                <AppIcon name="plus" class="size-4" /> Adicionar à biblioteca
              </button>
              <FavoriteButton
                subject="anime"
                :active="!!franchise.data.value.viewer_favorited"
                :disabled="favorite.pending.value || !isVerified"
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
                  ...(audience
                    ? [
                        {
                          label: `Privacidade: ${audiences[audience].label}`,
                          icon: audience === 'private' ? 'lock' : 'eye',
                          disabled: !isVerified || add.pending.value,
                          run: () => (choosingAudience = true),
                        } as const,
                      ]
                    : []),
                  { label: 'Compartilhar', icon: 'share', run: () => (sending = true) },
                  ...hiddenReviews.menuItems(franchise.data.value.id, work.title),
                ]"
              />
              <AudienceDialog
                :open="choosingAudience"
                :item-name="work.title"
                :allowed="privacy.data.value?.allowed_visibilities ?? []"
                :current="audience"
                @close="choosingAudience = false"
                @pick="setAudience"
              />
              <ShareDialog
                :open="sending"
                :attachment="{ type: 'franchise', id: franchise.data.value.id }"
                :item-name="work.title"
                @close="sending = false"
              />
              <AddToCollectionDialog
                :open="collecting"
                kind="anime"
                :item-id="franchise.data.value.id"
                :item-name="work.title"
                @close="collecting = false"
              />
            </div>
            <p
              v-if="add.error.value || favorite.error.value"
              class="text-sm text-red-600 dark:text-red-400"
              role="alert"
            >
              {{ add.error.value || favorite.error.value }}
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
              <DescriptionBlock :description="work.description" empty="Sinopse indisponível." />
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
            <RelatedFranchises :franchises="franchise.data.value.related_franchises ?? []" />
          </div>

          <div
            v-else-if="tab === 'seasons'"
            id="panel-seasons"
            role="tabpanel"
            aria-labelledby="tab-seasons"
          >
            <SeasonGroupList :groups="seasonGroups">
              <template #item="{ item }">
                <CatalogSeasonItem :anime="item" />
              </template>
            </SeasonGroupList>
          </div>

          <div
            v-else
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
        </div>
      </template>
    </AsyncState>
  </section>
</template>
