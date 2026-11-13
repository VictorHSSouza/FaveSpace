<script setup lang="ts">
import { computed, ref } from 'vue';
import { useQuery } from '@tanstack/vue-query';
import { useRoute, useRouter } from 'vue-router';
import type { Anime, Franchise } from '../../types/api';
import { resource, send } from '../../lib/http';
import { useAction } from '../../lib/action';
import { changed } from '../../lib/query';
import { canWrite } from '../auth/session';
import AsyncState from '../../components/ui/AsyncState.vue';
import CoverImage from '../../components/ui/CoverImage.vue';
import FieldErrors from '../../components/ui/FieldErrors.vue';
import ConfirmDialog from '../../components/ui/ConfirmDialog.vue';
import ListEditor from '../lists/ListEditor.vue';
const route = useRoute(),
  router = useRouter(),
  id = Number(route.params.id),
  isAnime = route.path.startsWith('/animes/');
const endpoint = `/anime/${isAnime ? '' : 'franchises/'}${id}`;
const detail = useQuery({
  queryKey: ['catalog-detail', isAnime, id],
  queryFn: ({ signal }) => resource<Anime | Franchise>(endpoint, signal),
});
const franchiseId = computed(() =>
  detail.data.value && 'franchise_id' in detail.data.value ? detail.data.value.franchise_id : id,
);
const editing = ref(false);
const { busy, error, run } = useAction();
async function favorite() {
  await run(async () => {
    await send(detail.data.value?.viewer_favorited ? 'delete' : 'post', endpoint + '/favorite');
    await changed('catalog-detail', 'catalog', 'favorites');
  });
}
</script>
<template>
  <header class="page-heading">
    <h1>{{ isAnime ? 'Anime' : 'Franquia' }}</h1>
  </header>
  <AsyncState
    :loading="detail.isPending.value"
    :error="detail.error.value"
    @retry="detail.refetch()"
    ><section v-if="detail.data.value" class="content-pad stack">
      <div class="person detail-title">
        <CoverImage
          :src="
            detail.data.value.image ||
            ('images' in detail.data.value ? detail.data.value.images?.[0]?.url : null)
          "
          :title="detail.data.value.title"
        />
        <h2>{{ detail.data.value.title }}</h2>
      </div>
      <div class="actions">
        <button class="button primary" :disabled="!canWrite()" @click="editing = true">
          Adicionar à minha lista</button
        ><button :disabled="busy || !canWrite()" @click="favorite">
          {{ detail.data.value.viewer_favorited ? 'Remover favorito' : 'Favoritar'
          }}<span v-if="detail.data.value.favorites_count != null">
            · {{ detail.data.value.favorites_count }}</span
          >
        </button>
      </div>
      <FieldErrors :error="error" />
      <p class="body-text">{{ detail.data.value.synopsis || 'Sinopse não disponível.' }}</p>
      <RouterLink v-if="isAnime" class="text-button" :to="`/franquias/${franchiseId}`"
        >Ver franquia e temporadas</RouterLink
      ><template v-if="'seasons' in detail.data.value && detail.data.value.seasons?.length"
        ><h3>Temporadas</h3>
        <RouterLink
          v-for="season in detail.data.value.seasons"
          :key="season.id"
          class="person"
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
.detail-title :deep(.cover) {
  width: 86px;
  height: 118px;
}
.detail-title h2 {
  font-size: 22px;
}
</style>
