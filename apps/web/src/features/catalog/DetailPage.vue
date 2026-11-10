<script setup lang="ts">
import { computed, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { useQuery, useMutation } from '@tanstack/vue-query';
import { Star, Plus, Heart, ArrowUpRight, MessageCircle } from 'lucide-vue-next';
import { page, resource, send, message } from '../../lib/http';
import { queryClient } from '../../lib/query';
import { notify } from '../../lib/feedback';
import { safeUrl, score, date } from '../../lib/format';
import type { Anime, Franchise, ListEntry, Review } from '../../types/api';
import AsyncState from '../../components/ui/AsyncState.vue';
import PaginationBar from '../../components/ui/PaginationBar.vue';
import AvatarImage from '../../components/ui/AvatarImage.vue';
import ConfirmDialog from '../../components/ui/ConfirmDialog.vue';
import ListEditor from '../lists/ListEditor.vue';
import AnimeCard from './AnimeCard.vue';
const route = useRoute(),
  router = useRouter();
const id = computed(() => Number(route.params.id)),
  isFranchise = computed(() => !!route.meta.franchise);
const endpoint = computed(() =>
  isFranchise.value ? `/anime/franchises/${id.value}` : `/anime/${id.value}`,
);
const { data, isPending, error, refetch } = useQuery({
  queryKey: ['detail', endpoint],
  queryFn: ({ signal }) => resource<Anime | Franchise>(endpoint.value, signal),
});
const anime = computed(() => (!isFranchise.value ? (data.value as Anime | undefined) : undefined));
const franchise = computed(() =>
  isFranchise.value ? (data.value as Franchise | undefined) : undefined,
);
const franchiseId = computed(() => (isFranchise.value ? id.value : anime.value?.franchise_id));
const editor = ref(false),
  reviewPage = ref(1);
const mine = useQuery({
  queryKey: ['lists', 'for-franchise', franchiseId],
  queryFn: ({ signal }) =>
    page<ListEntry>('/anime/lists', { franchise_id: franchiseId.value }, signal),
  enabled: computed(() => !!franchiseId.value),
});
const reviews = useQuery({
  queryKey: ['franchise-reviews', franchiseId, reviewPage],
  queryFn: ({ signal }) =>
    page<Review>(
      `/anime/franchises/${franchiseId.value}/reviews`,
      { page: reviewPage.value },
      signal,
    ),
  enabled: computed(() => !!franchiseId.value),
});
const favorite = useMutation({
  mutationFn: () =>
    send(data.value?.viewer_favorited ? 'delete' : 'post', `${endpoint.value}/favorite`),
  onSuccess: async () => {
    await queryClient.invalidateQueries({ queryKey: ['detail'] });
    await queryClient.invalidateQueries({ queryKey: ['favorites'] });
    notify('Seus favoritos foram atualizados.');
  },
  onError: (error) => notify(message(error), true),
});
async function saved(entry: ListEntry) {
  editor.value = false;
  await router.push(`/listas/${entry.id}`);
}
</script>
<template>
  <RouterLink class="back-link" to="/explorar">← Voltar para explorar</RouterLink
  ><AsyncState :loading="isPending" :error="error" @retry="refetch"
    ><template v-if="data"
      ><section class="detail-hero panel">
        <div class="detail-cover">
          <img
            v-if="safeUrl(data.image)"
            :src="safeUrl(data.image)"
            :alt="`Capa de ${data.title}`"
          /><span v-else class="cover-placeholder">✦</span>
        </div>
        <div class="detail-copy">
          <span class="eyebrow">{{
            isFranchise ? 'UM UNIVERSO DE HISTÓRIAS' : 'SUA PRÓXIMA DESCOBERTA'
          }}</span>
          <h1>{{ data.title }}</h1>
          <p v-if="data.title_english && data.title_english !== data.title" class="subtitle">
            {{ data.title_english }}
          </p>
          <div class="detail-meta">
            <span class="inline-score"
              ><Star :size="17" />{{ score(franchise?.score_average ?? anime?.score)
              }}<span>/10</span></span
            ><span>{{
              isFranchise ? `${franchise?.seasons_count} títulos` : anime?.type || 'Anime'
            }}</span
            ><span>{{ franchise?.episodes_total ?? anime?.episodes ?? '—' }} episódios</span>
          </div>
          <div class="chips">
            <span v-for="genre in data.genres" :key="genre.id" class="tag">{{ genre.name }}</span>
          </div>
          <div class="actions">
            <RouterLink
              v-if="mine.data.value?.data[0]"
              class="button"
              :to="`/listas/${mine.data.value.data[0].id}`"
              >Abrir minha lista <ArrowUpRight :size="17" /></RouterLink
            ><button
              v-else
              class="button"
              :disabled="mine.isPending.value || !!mine.error.value"
              @click="editor = true"
            >
              <Plus :size="17" />Acompanhar franquia</button
            ><button
              class="button secondary"
              :disabled="favorite.isPending.value"
              :aria-pressed="!!data.viewer_favorited"
              @click="favorite.mutate()"
            >
              <Heart :size="17" :fill="data.viewer_favorited ? 'currentColor' : 'none'" />{{
                data.viewer_favorited ? 'Favoritado' : 'Favoritar'
              }}
            </button>
          </div>
          <p v-if="mine.error.value" class="alert error">
            Não conseguimos consultar sua lista.<button class="text-link" @click="mine.refetch()">
              Tentar novamente
            </button>
          </p>
        </div>
      </section>
      <section class="reading-section">
        <h2>Sobre esta história</h2>
        <p class="prose">{{ data.synopsis || 'A sinopse ainda não está disponível.' }}</p>
        <RouterLink
          v-if="!isFranchise && franchiseId"
          class="text-link"
          :to="`/franquias/${franchiseId}`"
          >Conhecer a franquia e suas temporadas →</RouterLink
        >
      </section>
      <section v-if="franchise?.seasons?.length">
        <div class="section-heading">
          <h2>Títulos desta franquia</h2>
          <span class="muted">{{ franchise.seasons.length }} histórias</span>
        </div>
        <div class="anime-grid">
          <AnimeCard v-for="season in franchise.seasons" :key="season.id" :anime="season" />
        </div>
      </section>
      <section class="reading-section">
        <div class="section-heading">
          <h2>Reviews da franquia</h2>
          <MessageCircle :size="19" />
        </div>
        <AsyncState
          :loading="reviews.isPending.value"
          :error="reviews.error.value"
          :empty="!reviews.data.value?.data.length"
          title="A primeira opinião pode ser a sua"
          description="Adicione a franquia à sua lista e compartilhe uma review pública."
          @retry="reviews.refetch()"
          ><article
            v-for="review in reviews.data.value?.data"
            :key="review.id"
            class="panel review-card"
          >
            <div v-if="review.user" class="feed-author">
              <RouterLink :to="`/perfil/${review.user.id}`"
                ><AvatarImage :name="review.user.name" /></RouterLink
              ><RouterLink :to="`/perfil/${review.user.id}`"
                ><strong>{{ review.user.name }}</strong></RouterLink
              ><span class="muted">{{ date(review.created_at) }}</span>
            </div>
            <p class="prose">{{ review.review }}</p>
            <RouterLink class="text-link" :to="`/reviews/franchise/${review.id}`"
              >{{ review.comments_count }} comentários · Abrir discussão →</RouterLink
            >
          </article>
          <PaginationBar
            v-if="reviews.data.value"
            :current="reviewPage"
            :last="reviews.data.value.meta.last_page"
            @change="reviewPage = $event"
        /></AsyncState>
      </section>
      <ConfirmDialog
        :open="editor"
        :actions="false"
        title="Uma nova história na sua lista"
        @close="editor = false"
        ><p class="muted">Acompanhe {{ data.title }} e os títulos da mesma franquia.</p>
        <ListEditor
          :franchise-id="franchiseId"
          @cancel="editor = false"
          @saved="saved" /></ConfirmDialog></template
  ></AsyncState>
</template>
