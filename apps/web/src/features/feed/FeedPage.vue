<script setup lang="ts">
import { computed } from 'vue';
import { useInfiniteQuery } from '@tanstack/vue-query';
import { ListVideo } from 'lucide-vue-next';
import type { FeedItem } from '../../types/api';
import { page } from '../../lib/http';
import { uniqueFeed, feedReviewText, legacyReviewId } from './feed';
import { currentUser, canWrite } from '../auth/session';
import { date, score, statusLabel } from '../../lib/format';
import AvatarImage from '../../components/ui/AvatarImage.vue';
import CoverImage from '../../components/ui/CoverImage.vue';
import AsyncState from '../../components/ui/AsyncState.vue';
import ReviewActions from '../reviews/ReviewActions.vue';
const feed = useInfiniteQuery({
  queryKey: ['feed'],
  initialPageParam: 1,
  queryFn: ({ pageParam, signal }) => page<FeedItem>('/feed', { page: pageParam }, signal),
  getNextPageParam: (last) =>
    last.meta.current_page < last.meta.last_page ? last.meta.current_page + 1 : undefined,
});
const items = computed(() => uniqueFeed(feed.data.value?.pages ?? []));
</script>
<template>
  <header class="page-heading">
    <div>
      <h1>Início</h1>
      <p>Pessoas que você segue</p>
    </div>
    <button class="text-button small" :disabled="feed.isFetching.value" @click="feed.refetch()">
      Atualizar
    </button>
  </header>
  <div class="feed-composer">
    <AvatarImage :name="currentUser?.name || 'Seu perfil'" :src="currentUser?.avatar" />
    <div>
      <RouterLink class="composer-link" to="/minha-lista?editar=1"
        >Atualizar nota, status ou review</RouterLink
      >
      <div class="composer-bottom">
        <span class="badge"><ListVideo />Da sua lista</span
        ><RouterLink class="button primary" to="/minha-lista?editar=1">{{
          canWrite() ? 'Atualizar' : 'Ver lista'
        }}</RouterLink>
      </div>
    </div>
  </div>
  <div class="feed-label"><strong>Seguindo</strong><span>Atividade recente</span></div>
  <AsyncState
    :loading="feed.isPending.value"
    :error="feed.error.value"
    :empty="!items.length"
    empty-title="Nenhuma atividade por aqui"
    @retry="feed.refetch()"
    ><template #empty
      ><p>As atualizações de listas das pessoas que você segue aparecem aqui.</p>
      <RouterLink to="/explorar">Explorar catálogo</RouterLink></template
    >
    <article v-for="item in items" :key="item.id" class="feed-post">
      <RouterLink :to="`/perfil/${item.user.id}`"
        ><AvatarImage :name="item.user.name" :src="item.user.avatar"
      /></RouterLink>
      <div class="post-body">
        <div class="post-heading">
          <RouterLink :to="`/perfil/${item.user.id}`"
            ><strong>{{ item.user.name }}</strong></RouterLink
          ><span
            >{{ item.user.username ? '@' + item.user.username + ' · ' : ''
            }}{{ date(item.updated_at) }}</span
          >
        </div>
        <p class="muted small">Atualizou sua lista</p>
        <p v-if="feedReviewText(item)" class="body-text post-review">
          {{ feedReviewText(item) }}
        </p>
        <RouterLink class="work-reference" :to="`/listas/${item.id}`"
          ><CoverImage :src="item.franchise.image" :title="item.franchise.title" />
          <div>
            <strong>{{ item.franchise.title }}</strong
            ><small
              >{{ statusLabel(item.status?.status) }} · {{ score(item.score) }} / 10<span
                v-if="item.progress != null"
              >
                · {{ item.progress }} episódios</span
              ></small
            >
          </div></RouterLink
        ><ReviewActions
          v-if="item.current_review"
          :review="item.current_review"
          :kind="item.current_review.kind || 'franchise'"
        /><RouterLink
          v-else-if="legacyReviewId(item)"
          class="text-button small"
          :to="`/reviews/franchise/${legacyReviewId(item)}`"
          >Abrir review e comentários</RouterLink
        >
      </div>
    </article>
    <button
      v-if="feed.hasNextPage.value"
      class="load-more"
      :disabled="feed.isFetchingNextPage.value"
      @click="feed.fetchNextPage()"
    >
      {{ feed.isFetchingNextPage.value ? 'Carregando…' : 'Carregar mais' }}
    </button></AsyncState
  >
</template>
<style scoped>
.feed-composer {
  display: flex;
  gap: 12px;
  padding: 20px;
  border-bottom: 1px solid var(--line);
}
.feed-composer > div {
  flex: 1;
  min-width: 0;
}
.composer-link {
  display: block;
  color: var(--muted);
  padding: 6px 0 18px;
}
.composer-bottom {
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 10px;
}
.feed-label {
  display: flex;
  justify-content: space-between;
  gap: 12px;
  padding: 13px 20px;
  border-bottom: 1px solid var(--line);
  font-size: 12px;
}
.feed-label span {
  color: var(--muted);
}
.feed-post {
  display: flex;
  gap: 11px;
  padding: 22px 20px 16px;
  border-bottom: 1px solid var(--line);
}
.post-body {
  min-width: 0;
  flex: 1;
}
.post-heading {
  display: flex;
  align-items: baseline;
  flex-wrap: wrap;
  gap: 0 6px;
}
.post-heading strong {
  font-weight: 650;
  font-size: 14px;
}
.post-heading > span {
  font-size: 12px;
  color: var(--muted);
}
.post-review {
  margin-top: 10px;
  font-size: 15px;
  line-height: 1.65;
}
.feed-post .work-reference {
  margin-bottom: 5px;
}
@media (max-width: 490px) {
  .feed-composer,
  .feed-post {
    padding-left: 15px;
    padding-right: 15px;
  }
  .composer-link {
    font-size: 14px;
  }
}
</style>
