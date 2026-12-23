<script setup lang="ts">
import { computed, onScopeDispose, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { favoritesApi, privacyApi } from '@/api';
import type { CatalogFavorite, SavedReview, Visibility } from '@/api/types';
import { useAsync } from '@/composables/useAsync';
import { useFavoriteRemoval } from '@/composables/useFavoriteRemoval';
import { useSession } from '@/composables/useSession';
import { useToast } from '@/composables/useToast';
import { errorMessage } from '@/lib/http';
import {
  favoritesAudience,
  favoritesRoute,
  favoritesTabFromSlug,
  type FavoritesTab,
} from '@/lib/favorites';
import { audiences, originTitle, workTitle } from '@/lib/format';
import { animeRoute, characterRoute } from '@/lib/library';
import CoverCard from '@/components/anime/CoverCard.vue';
import CharacterTile from '@/components/character/CharacterTile.vue';
import SavedReviewCard from '@/components/social/SavedReviewCard.vue';
import ShareDialog from '@/components/share/ShareDialog.vue';
import ActionMenu from '@/components/ui/ActionMenu.vue';
import AudienceDialog from '@/components/ui/AudienceDialog.vue';
import AppIcon from '@/components/ui/AppIcon.vue';
import AppTabs from '@/components/ui/AppTabs.vue';
import AsyncState from '@/components/ui/AsyncState.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import PageHero from '@/components/ui/PageHero.vue';
import PaginationBar from '@/components/ui/PaginationBar.vue';
import SkeletonGrid from '@/components/ui/SkeletonGrid.vue';

/** Com `id`, os favoritos de outra pessoa (o link compartilhado); o meu próprio link abre os meus. */
const props = defineProps<{ id?: string }>();
const { user, isVerified } = useSession();
const toast = useToast();
const route = useRoute();
const router = useRouter();
const ownerId = computed(() =>
  props.id && Number(props.id) !== user.value?.id ? Number(props.id) : undefined,
);
const tab = computed<FavoritesTab>({
  get: () => {
    const current = favoritesTabFromSlug(route.query.aba);
    return ownerId.value && current === 'reviews' ? 'animes' : current;
  },
  set: (value) => void router.replace(favoritesRoute(value, ownerId.value)),
});
const page = computed(() => Math.max(1, Number(route.query.page) || 1));
function setPage(value: number) {
  void router.replace({ query: { ...route.query, page: value > 1 ? String(value) : undefined } });
}

const { hidden, removeWork, removeReview, onRemoved } = useFavoriteRemoval();
const mine = useAsync(
  async (signal) => (ownerId.value ? undefined : await favoritesApi.summary(signal)),
  { watch: [ownerId] },
);
const theirs = useAsync(
  async (signal) => (ownerId.value ? await favoritesApi.ofUser(ownerId.value, signal) : undefined),
  { watch: [ownerId] },
);
const owner = computed(() => (ownerId.value ? theirs.data.value?.owner : undefined));
const summary = computed(() => (ownerId.value ? theirs.data.value : mine.data.value));

// A aba vai junto com os dados: ao trocar, a lista da aba anterior não aparece no lugar da nova.
const list = useAsync(
  async (signal) => {
    const current = tab.value;
    if (current === 'reviews') {
      const result = await favoritesApi.reviews(page.value, signal);
      return { tab: current, meta: result.meta, reviews: result.data, works: [] };
    }
    const type = current === 'animes' ? 'franchise' : 'character';
    const result = ownerId.value
      ? await favoritesApi.catalogOfUser(ownerId.value, type, page.value, signal)
      : await favoritesApi.catalog(type, page.value, signal);
    return { tab: current, meta: result.meta, reviews: [], works: result.data };
  },
  { watch: [tab, page, ownerId] },
);
onScopeDispose(onRemoved(() => Promise.all([list.reload(), mine.reload()])));

const shown = computed(() => (list.data.value?.tab === tab.value ? list.data.value : undefined));
// Tirou o último item da última página: volta para a que ainda existe.
watch(shown, (value) => {
  if (value && page.value > value.meta.last_page) setPage(value.meta.last_page);
});
const works = computed<CatalogFavorite[]>(
  () => shown.value?.works.filter((item) => ownerId.value || !hidden[tab.value].has(item.id)) ?? [],
);
const reviews = computed<SavedReview[]>(
  () => shown.value?.reviews.filter((item) => !hidden.reviews.has(item.id)) ?? [],
);

const tabs = computed(() => {
  const data = summary.value;
  const count = (key: FavoritesTab, total?: number) =>
    total === undefined ? null : Math.max(0, total - (ownerId.value ? 0 : hidden[key].size));
  const works = [
    { value: 'animes' as const, label: 'Animes', count: count('animes', data?.animes_count) },
    {
      value: 'characters' as const,
      label: 'Personagens',
      count: count('characters', data?.characters_count),
    },
  ];
  // As resenhas salvas são sempre só do dono.
  return ownerId.value
    ? works
    : [
        ...works,
        {
          value: 'reviews' as const,
          label: 'Resenhas',
          count: count('reviews', data?.reviews_count),
        },
      ];
});

// Privacidade: quem vê a página dentro do site.
const choosing = ref(false);
const visibility = computed(() => mine.data.value?.visibility);
async function setAudience(value: Visibility) {
  if (value === visibility.value) return;
  try {
    await privacyApi.update({ favorites_visibility: value });
  } catch (error) {
    toast.error(errorMessage(error));
    return;
  }
  if (mine.data.value) mine.data.value = { ...mine.data.value, visibility: value };
  toast.success(
    value === 'private'
      ? 'Agora só você vê seus favoritos.'
      : `Privacidade: ${audiences[value].label}. As resenhas salvas continuam só com você.`,
  );
}

const sharing = ref(false);
const shareId = computed(() => ownerId.value ?? user.value?.id);

const empty: Record<FavoritesTab, { text: string; action: string; to: string }> = {
  animes: {
    text: 'Nenhum anime favorito ainda. Toque no coração da página de um anime para guardá-lo aqui.',
    action: 'Explorar animes',
    to: '/explorar',
  },
  characters: {
    text: 'Nenhum personagem favorito ainda. O coração fica na página de cada personagem.',
    action: 'Ver personagens',
    to: '/personagens',
  },
  reviews: {
    text: 'Nenhuma resenha salva ainda. Use “Salvar” em uma resenha para ler de novo depois.',
    action: 'Ver o feed',
    to: '/feed',
  },
};
</script>

<template>
  <section class="flex flex-col page-x py-8 md:py-10">
    <PageHero
      v-if="!ownerId"
      :eyebrow="favoritesAudience(visibility)"
      title="Favoritos"
      subtitle="Tudo o que você marcou com o coração, mais as resenhas que salvou. A lista se atualiza sozinha."
      :back="{ label: 'Minhas coleções', to: { name: 'collections' } }"
    >
      <template v-if="visibility" #actions>
        <BaseButton icon="share" variant="outline" @click="sharing = true">
          Compartilhar
        </BaseButton>
        <ActionMenu
          bordered
          :items="[
            {
              label: `Privacidade: ${audiences[visibility].label}`,
              icon: visibility === 'private' ? 'lock' : 'eye',
              disabled: !isVerified,
              run: () => (choosing = true),
            },
          ]"
        />
      </template>
    </PageHero>
    <PageHero
      v-else-if="owner"
      eyebrow="Favoritos"
      :title="`O que ${owner.name} mais ama.`"
      subtitle="Animes e personagens marcados com o coração."
      :back="{ label: owner.name, to: { name: 'profile', params: { id: owner.id } } }"
    >
      <template #actions>
        <BaseButton icon="share" variant="outline" @click="sharing = true">Compartilhar</BaseButton>
      </template>
    </PageHero>
    <AsyncState
      v-else
      page
      :loading="theirs.loading.value"
      :error="theirs.error.value"
      not-found-text="Esta pessoa não deixou os favoritos visíveis para você, ou o link está incompleto."
      @retry="theirs.reload"
    />

    <AudienceDialog
      :open="choosing"
      item-name="Favoritos"
      :allowed="mine.data.value?.allowed_visibilities ?? []"
      :current="visibility"
      hint="Quem pode ver no site. As resenhas salvas continuam só com você."
      @close="choosing = false"
      @pick="setAudience"
    />
    <ShareDialog
      v-if="shareId"
      :open="sharing"
      :attachment="{ type: 'favorites', id: shareId }"
      :item-name="`Favoritos de ${owner?.name ?? user?.name}`"
      :warning="
        visibility === 'private'
          ? 'Seus favoritos estão em “Só eu”. Para outra pessoa conseguir abrir, mude em Privacidade, nos três pontinhos.'
          : undefined
      "
      @close="sharing = false"
    />

    <AppTabs v-if="!ownerId || owner" v-model="tab" :tabs="tabs" />
    <div
      v-if="!ownerId || owner"
      :id="`panel-${tab}`"
      role="tabpanel"
      :aria-labelledby="`tab-${tab}`"
      class="flex flex-col gap-8 pt-8"
    >
      <AsyncState
        :loading="list.loading.value && !shown"
        :error="list.error.value"
        :empty="!works.length && !reviews.length"
        mascot="violet"
        @retry="list.reload"
      >
        <template #loading><SkeletonGrid :count="8" /></template>
        <template #empty>
          <p>{{ owner ? 'Nada marcado por aqui ainda.' : empty[tab].text }}</p>
          <BaseButton v-if="!owner" variant="outline" :to="empty[tab].to" class="mt-5">
            {{ empty[tab].action }}
          </BaseButton>
        </template>

        <ul v-if="tab === 'reviews'" class="grid gap-4 xl:grid-cols-2">
          <li v-for="item in reviews" :key="item.id">
            <SavedReviewCard :item="item" @remove="removeReview(item)" />
          </li>
        </ul>
        <ul v-else class="cover-grid">
          <li v-for="{ target, ...item } in works" :key="item.id" class="relative">
            <CoverCard
              v-if="tab === 'animes'"
              :to="animeRoute(target.id)"
              :title="workTitle(target)"
              :image="target.image"
              :score="target.viewer_score"
            />
            <CharacterTile
              v-else
              :to="characterRoute(target.id)"
              :name="target.title"
              :subtitle="originTitle(target)"
              :image="target.image"
              :score="target.viewer_score"
            />
            <button
              v-if="!ownerId"
              type="button"
              class="absolute end-2 top-2 z-20 grid size-11 place-items-center rounded-full bg-black/75 text-red-500 focus-ring transition-colors hover:bg-black"
              :aria-label="`Tirar ${workTitle(target)} dos favoritos`"
              title="Tirar dos favoritos"
              @click="
                removeWork(
                  tab === 'animes' ? 'animes' : 'characters',
                  { target, ...item },
                  workTitle(target),
                )
              "
            >
              <AppIcon name="heart" class="size-5" solid />
            </button>
          </li>
        </ul>
      </AsyncState>
      <PaginationBar
        v-if="shown"
        :page="shown.meta.current_page"
        :last-page="shown.meta.last_page"
        @change="setPage"
      />
    </div>
  </section>
</template>
