<script setup lang="ts">
import { useListActions } from './useListActions';
import WorkHeader from '../../components/work/WorkHeader.vue';
import PersonalExperience from '../../components/work/PersonalExperience.vue';
import ReviewExcerpt from '../../components/work/ReviewExcerpt.vue';
import WorkContent from '../catalog/WorkContent.vue';
import { workView, workTitle } from '../catalog/presentation';
import { useCatalogDetailQuery } from '../catalog/queries';
import { libraryRows } from './library';
import ButtonLink from '../../components/ui/ButtonLink.vue';
import StatusMessage from '../../components/ui/StatusMessage.vue';
import { useListQuery } from './queries';

import AppButton from '../../components/ui/AppButton.vue';

import { computed, ref } from 'vue';
import { useRoute } from 'vue-router';
import { Bookmark, Star } from 'lucide-vue-next';
import type { SeasonEntry } from './types';

import { score, statusLabel, visibilityLabels } from '../../lib/format';
import { currentUser, canWrite } from '../auth/session';

import CoverImage from '../../components/ui/CoverImage.vue';
import AsyncState from '../../components/ui/AsyncState.vue';
import FieldErrors from '../../components/ui/FieldErrors.vue';
import ConfirmDialog from '../../components/ui/ConfirmDialog.vue';
import ListEditor from './ListEditor.vue';
import HistoryPanel from './HistoryPanel.vue';
const route = useRoute(),
  id = Number(route.params.id);
const list = useListQuery(id);
const catalog = useCatalogDetailQuery(
  false,
  computed(() => list.data.value?.franchise_id),
);
const work = computed(() =>
  list.data.value
    ? workView(catalog.data.value || list.data.value.franchise, 'franchise')
    : undefined,
);
const row = computed(() => (list.data.value ? libraryRows([list.data.value])[0] : undefined));
const owner = computed(() => list.data.value?.user_id === currentUser.value?.id);
const edit = ref(false),
  season = ref<SeasonEntry>(),
  historySeason = ref<SeasonEntry>(),
  historyOpen = ref(false),
  deleting = ref(false);
const { busy, error, favorite, remove } = useListActions(id, list);
</script>
<template>
  <nav aria-label="Caminho" class="mb-10 text-sm text-muted">
    <RouterLink to="/minha-lista" class="transition-colors hover:text-accent"
      >← Minha biblioteca</RouterLink
    >
  </nav>
  <AsyncState :loading="list.isPending.value" :error="list.error.value" @retry="list.refetch()"
    ><template v-if="list.data.value"
      ><section v-if="work" class="flex flex-col gap-8">
        <WorkHeader :work="work" label="✦ Minha biblioteca"
          ><ButtonLink :to="`/franquias/${list.data.value.franchise_id}`" variant="ghost"
            >Ver no catálogo</ButtonLink
          ><AppButton
            v-if="list.data.value.visibility !== 'private'"
            :disabled="busy || !canWrite()"
            @click="favorite"
            variant="ghost"
            ><Bookmark />{{
              list.data.value.viewer_favorited ? 'Lista favoritada' : 'Favoritar lista'
            }}<span v-if="list.data.value.favorites_count != null">
              · {{ list.data.value.favorites_count }}</span
            ></AppButton
          ></WorkHeader
        >
        <PersonalExperience
          :title="
            owner
              ? 'Minha experiência'
              : `Avaliação de ${list.data.value.user?.name || 'outro usuário'}`
          "
          :tier="list.data.value.tier"
          :score="list.data.value.score"
          :status="list.data.value.status?.status"
          :progress="list.data.value.progress"
          :total="row?.total"
          ><span class="inline-flex items-center gap-1.5 text-xs text-muted [&>svg]:size-3.5">{{
            visibilityLabels[list.data.value.visibility]
          }}</span
          ><span
            v-if="list.data.value.favorite && owner"
            class="inline-flex items-center gap-1.5 text-xs text-muted [&>svg]:size-3.5"
            ><Star />Destaque pessoal</span
          ><AppButton v-if="owner" :disabled="!canWrite()" @click="edit = true" variant="primary"
            >Atualizar lista</AppButton
          ><ButtonLink v-else :to="`/perfil/${list.data.value.user_id}`" variant="ghost"
            >Ver perfil do autor</ButtonLink
          ></PersonalExperience
        >
        <FieldErrors :error="error" />
        <StatusMessage v-if="list.data.value.needs_review && owner">
          Esta franquia concluída ainda precisa de uma review.
        </StatusMessage>
        <WorkContent :work="work" :review-label="owner ? 'Minha resenha' : 'Resenha'"
          ><template #review><ReviewExcerpt :review="row?.currentReview" /></template
        ></WorkContent>
        <AppButton
          class="text-xs"
          @click="
            historyOpen = !historyOpen;
            historySeason = undefined;
          "
          variant="ghost"
        >
          {{ historyOpen && !historySeason ? 'Fechar histórico' : 'Histórico da franquia' }}
        </AppButton>
      </section>
      <h2 class="mt-8 mb-5 text-xl font-semibold">Temporadas</h2>
      <article
        v-for="entry in list.data.value.seasons"
        :key="entry.id"
        class="border-b border-line py-5 hover:bg-subtle"
      >
        <div class="flex items-start justify-between gap-3 [&>div]:min-w-0">
          <RouterLink class="flex min-w-0 items-center gap-3" :to="`/animes/${entry.anime_id}`"
            ><CoverImage
              :src="entry.anime.image || entry.anime.images?.[0]?.url"
              :title="workTitle(entry.anime)"
            />
            <div>
              <h3 class="text-base font-semibold wrap-anywhere">{{ workTitle(entry.anime) }}</h3>
              <p class="text-xs text-muted">
                {{ statusLabel(entry.status?.status) }} · {{ entry.progress ?? 0 }} episódios ·
                {{ score(entry.score) }} / 10
              </p>
            </div></RouterLink
          ><AppButton
            v-if="owner"
            class="text-xs"
            :disabled="!canWrite()"
            @click="season = entry"
            variant="ghost"
          >
            Editar
          </AppButton>
        </div>
        <div
          v-for="review in entry.reviews?.filter((item) => item.is_current)"
          :key="review.id"
          style="margin-top: 12px"
        >
          <p class="text-xs wrap-anywhere whitespace-pre-wrap">{{ review.review }}</p>
          <ButtonLink
            class="justify-start border-0 p-0 text-xs"
            :to="`/reviews/anime/${review.id}`"
            variant="ghost"
            >Ver review</ButtonLink
          >
        </div>
        <AppButton
          class="text-xs"
          @click="
            historySeason = entry;
            historyOpen = true;
          "
          variant="ghost"
        >
          Histórico da temporada
        </AppButton>
      </article>
      <HistoryPanel
        v-if="historyOpen"
        :key="historySeason?.id || 'franchise'"
        :list-id="id"
        :season-id="historySeason?.id"
        :owner="owner"
        :completed="list.data.value.status?.status === 'Completed'"
      />
      <div v-if="owner" class="py-6">
        <AppButton
          class="text-xs"
          :disabled="busy || !canWrite()"
          @click="deleting = true"
          variant="ghost"
        >
          Remover franquia da minha lista
        </AppButton>
      </div>
      <ConfirmDialog
        v-if="edit || season"
        :title="season ? 'Atualizar temporada' : 'Atualizar lista'"
        @close="
          edit = false;
          season = undefined;
        "
        ><ListEditor
          :entry="list.data.value"
          :season="season"
          @cancel="
            edit = false;
            season = undefined;
          "
          @saved="
            edit = false;
            season = undefined;
          " /></ConfirmDialog
      ><ConfirmDialog
        v-if="deleting"
        title="Remover da lista?"
        :busy="busy"
        @close="deleting = false"
        ><p>Isso remove a entrada, temporadas e conteúdo vinculado.</p>
        <FieldErrors :error="error" />
        <div class="mt-5 flex flex-wrap items-center gap-3">
          <AppButton @click="deleting = false">Cancelar</AppButton
          ><AppButton :disabled="busy" @click="remove" variant="danger">Remover</AppButton>
        </div></ConfirmDialog
      ></template
    ></AsyncState
  >
</template>
