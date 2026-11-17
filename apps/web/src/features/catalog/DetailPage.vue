<script setup lang="ts">
import { useCatalogFavorite } from './useCatalogFavorite';
import PageHeading from '../../components/ui/PageHeading.vue';
import ButtonLink from '../../components/ui/ButtonLink.vue';
import { useCatalogDetailQuery } from './queries';

import AppButton from '../../components/ui/AppButton.vue';

import { computed, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';

import { canWrite } from '../auth/session';
import AsyncState from '../../components/ui/AsyncState.vue';
import CoverImage from '../../components/ui/CoverImage.vue';
import FieldErrors from '../../components/ui/FieldErrors.vue';
import ConfirmDialog from '../../components/ui/ConfirmDialog.vue';
import ListEditor from '../lists/ListEditor.vue';
import { score } from '../../lib/format';
const route = useRoute(),
  router = useRouter(),
  id = Number(route.params.id),
  isAnime = route.path.startsWith('/animes/');
const detail = useCatalogDetailQuery(isAnime, id);
const franchiseId = computed(() =>
  detail.data.value && 'franchise_id' in detail.data.value ? detail.data.value.franchise_id : id,
);
const editing = ref(false);
const { busy, error, favorite } = useCatalogFavorite(isAnime, id, detail);
</script>
<template>
  <PageHeading>
    <h1>{{ isAnime ? 'Anime' : 'Franquia' }}</h1>
  </PageHeading>
  <AsyncState
    :loading="detail.isPending.value"
    :error="detail.error.value"
    @retry="detail.refetch()"
    ><section v-if="detail.data.value" class="content-pad stack">
      <div class="detail-title">
        <CoverImage
          :src="
            detail.data.value.image ||
            ('images' in detail.data.value ? detail.data.value.images?.[0]?.url : null)
          "
          :title="detail.data.value.title"
        />
        <div class="detail-information">
          <p class="muted small">{{ isAnime ? 'ANIME' : 'FRANQUIA' }}</p>
          <h2>{{ detail.data.value.title }}</h2>
          <p
            v-if="
              'title_english' in detail.data.value &&
              detail.data.value.title_english &&
              detail.data.value.title_english !== detail.data.value.title
            "
            class="muted"
          >
            {{ detail.data.value.title_english }}
          </p>
          <div class="actions detail-meta">
            <strong
              v-if="
                ('score' in detail.data.value
                  ? detail.data.value.score
                  : 'score_average' in detail.data.value
                    ? detail.data.value.score_average
                    : null) != null
              "
              class="accent"
              >★
              {{
                score(
                  'score' in detail.data.value
                    ? detail.data.value.score
                    : 'score_average' in detail.data.value
                      ? detail.data.value.score_average
                      : null,
                )
              }}
              / 10</strong
            ><span v-if="'episodes' in detail.data.value && detail.data.value.episodes != null"
              >{{ detail.data.value.episodes }}
              {{ detail.data.value.episodes === 1 ? 'episódio' : 'episódios' }}</span
            ><span
              v-if="'seasons_count' in detail.data.value && detail.data.value.seasons_count != null"
              >{{ detail.data.value.seasons_count }}
              {{ detail.data.value.seasons_count === 1 ? 'temporada' : 'temporadas' }}</span
            >
          </div>
          <div v-if="'genres' in detail.data.value" class="actions">
            <span v-for="genre in detail.data.value.genres" :key="genre.id" class="genre-tag">{{
              genre.name
            }}</span>
          </div>
          <div class="actions detail-actions">
            <AppButton :disabled="!canWrite()" @click="editing = true" variant="primary">
              Adicionar à minha lista</AppButton
            ><AppButton :disabled="busy || !canWrite()" @click="favorite">
              {{ detail.data.value.viewer_favorited ? 'Remover favorito' : 'Favoritar'
              }}<span v-if="detail.data.value.favorites_count != null">
                · {{ detail.data.value.favorites_count }}</span
              >
            </AppButton>
          </div>
          <ButtonLink class="small justify-start border-0 p-0" to="/minha-lista" variant="ghost"
            >Editar uma entrada da minha lista</ButtonLink
          >
        </div>
      </div>
      <FieldErrors :error="error" />
      <h3 class="detail-section">Sinopse</h3>
      <p class="body-text">{{ detail.data.value.synopsis || 'Sinopse não disponível.' }}</p>
      <ButtonLink
        v-if="isAnime"
        class="justify-start border-0 p-0"
        :to="`/franquias/${franchiseId}`"
        variant="ghost"
        >Ver franquia e temporadas</ButtonLink
      ><template v-if="'seasons' in detail.data.value && detail.data.value.seasons?.length"
        ><h3 class="detail-section">Temporadas</h3>
        <RouterLink
          v-for="season in detail.data.value.seasons"
          :key="season.id"
          class="person season-reference"
          :to="`/animes/${season.id}`"
          ><CoverImage
            :src="season.image || season.images?.[0]?.url"
            :title="season.title"
          /><span>{{ season.title }}</span></RouterLink
        ></template
      ><ConfirmDialog v-if="editing" title="Adicionar franquia à lista" @close="editing = false"
        ><ListEditor
          :franchise-id="franchiseId"
          @cancel="editing = false"
          @saved="
            (entry) => {
              editing = false;
              router.push(`/listas/${entry.id}`);
            }
          "
      /></ConfirmDialog></section
  ></AsyncState>
</template>
<style scoped>
.detail-title {
  display: grid;
  grid-template-columns: 160px minmax(0, 1fr);
  gap: 24px;
  align-items: start;
}
.detail-title :deep(.cover) {
  width: 160px;
  height: 225px;
  border-radius: 10px;
}
.detail-title h2 {
  font-size: 27px;
  line-height: 1.2;
  letter-spacing: -0.7px;
  overflow-wrap: anywhere;
  margin: 7px 0;
}
.detail-information {
  min-width: 0;
}
.detail-meta {
  font-size: 12px;
  margin: 14px 0;
  color: var(--muted);
}
.detail-actions {
  margin: 19px 0 8px;
}
.genre-tag {
  font-size: 11px;
  border: 1px solid var(--line);
  border-radius: 5px;
  padding: 3px 7px;
  color: var(--muted);
}
.detail-section {
  border-top: 1px solid var(--line);
  padding-top: 22px;
}
.season-reference {
  padding-bottom: 14px;
  border-bottom: 1px solid var(--line);
}
@media (max-width: 550px) {
  .detail-title {
    grid-template-columns: 95px minmax(0, 1fr);
    gap: 16px;
  }
  .detail-title :deep(.cover) {
    width: 95px;
    height: 137px;
  }
  .detail-title h2 {
    font-size: 22px;
  }
}
</style>
