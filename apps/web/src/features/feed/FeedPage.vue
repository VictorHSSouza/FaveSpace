<script setup lang="ts">
import { computed, ref } from 'vue';
import { useQuery } from '@tanstack/vue-query';
import { ArrowUpRight, Sparkles, Star, Compass, MessageCircle } from 'lucide-vue-next';
import { currentUser } from '../auth/session';
import { page } from '../../lib/http';
import { date, score, statusLabel, safeUrl } from '../../lib/format';
import type { FeedItem, Anime } from '../../types/api';
import AsyncState from '../../components/ui/AsyncState.vue';
import PaginationBar from '../../components/ui/PaginationBar.vue';
import AvatarImage from '../../components/ui/AvatarImage.vue';
const number = ref(1);
const key = computed(() => ['feed', currentUser.value?.id, number.value]);
const feed = useQuery({
  queryKey: key,
  queryFn: ({ signal }) => page<FeedItem>('/feed', { page: number.value }, signal),
});
const picks = useQuery({
  queryKey: ['catalog', 'picks'],
  queryFn: ({ signal }) => page<Anime>('/anime/search', { sort: 'score', order: 'desc' }, signal),
  staleTime: 300_000,
});
</script>
<template>
  <div class="welcome-line">
    <span>UM BOM DIA COMEÇA COM UMA BOA HISTÓRIA</span
    ><span class="live-label"><i /> Cada favorito, uma conexão</span>
  </div>
  <div class="page-heading">
    <div>
      <h1>
        Que bom ter você aqui, <em>{{ currentUser?.name.split(' ')[0] }}.</em>
      </h1>
      <p class="subtitle">Suas histórias, suas pessoas. Tudo no seu espaço.</p>
    </div>
  </div>
  <section class="hero">
    <div class="hero-copy">
      <span class="eyebrow"><Sparkles :size="15" />HISTÓRIAS QUE CONECTAM</span>
      <h2>Todo favorito<br />é o começo de<br /><em>uma conexão.</em></h2>
      <p>O próximo anime que vai marcar você pode estar a uma descoberta de distância.</p>
      <RouterLink class="button light" to="/explorar"
        >Explorar animes <ArrowUpRight :size="18"
      /></RouterLink>
    </div>
    <div class="hero-art" aria-hidden="true">
      <div class="planet" />
      <div class="planet-ring" />
      <span class="hero-star one">✦</span><span class="hero-star two">✧</span
      ><span class="hero-star three">✦</span
      ><span class="hero-art-label">ENCONTRE O SEU UNIVERSO.</span>
    </div>
    <span class="hero-number">01 / INFINITAS HISTÓRIAS</span>
  </section>
  <div class="feed-layout">
    <section>
      <div class="section-heading">
        <h2>No seu universo <span class="small-tag">FEED</span></h2>
        <span class="muted">Quem você acompanha</span>
      </div>
      <AsyncState
        :loading="feed.isPending.value"
        :error="feed.error.value"
        :empty="!feed.data.value?.data.length"
        title="As conexões começam por você"
        description="Explore os animes, leia as reviews da comunidade e siga pessoas com gostos em comum."
        @retry="feed.refetch()"
        ><template #action
          ><RouterLink class="button secondary" to="/explorar"
            ><Compass :size="17" />Descobrir histórias e pessoas</RouterLink
          ></template
        >
        <article v-for="item in feed.data.value?.data" :key="item.id" class="feed-card panel">
          <div class="feed-author">
            <RouterLink :to="`/perfil/${item.user.id}`"
              ><AvatarImage :name="item.user.name" :src="item.user.avatar"
            /></RouterLink>
            <div>
              <RouterLink :to="`/perfil/${item.user.id}`"
                ><strong>{{ item.user.name }}</strong></RouterLink
              >
              <p>
                atualizou sua lista <span>· {{ date(item.updated_at) }}</span>
              </p>
            </div>
            <span class="status-chip">{{ statusLabel(item.status?.status) }}</span>
          </div>
          <div class="feed-story">
            <RouterLink :to="`/franquias/${item.franchise.id}`"
              ><img
                v-if="safeUrl(item.franchise.image)"
                :src="safeUrl(item.franchise.image)"
                alt=""
                loading="lazy"
            /></RouterLink>
            <div>
              <RouterLink :to="`/franquias/${item.franchise.id}`"
                ><h3>{{ item.franchise.title }}</h3></RouterLink
              ><span v-if="item.score != null" class="inline-score"
                ><Star :size="14" />{{ score(item.score) }}<span>/ 10</span></span
              >
              <p v-if="item.review" class="review-excerpt">{{ item.review }}</p>
              <p v-else class="muted">Mais um capítulo nessa história.</p>
            </div>
          </div>
          <div class="feed-actions">
            <RouterLink v-if="item.review_id" :to="`/reviews/${item.review_kind}/${item.review_id}`"
              ><MessageCircle :size="17" />Abrir discussão</RouterLink
            ><RouterLink :to="`/listas/${item.id}`"
              >Ver lista <ArrowUpRight :size="16"
            /></RouterLink>
          </div>
        </article>
        <PaginationBar
          v-if="feed.data.value"
          :current="number"
          :last="feed.data.value.meta.last_page"
          @change="number = $event"
      /></AsyncState>
    </section>
    <aside class="discovery-panel">
      <div class="section-heading">
        <h2>Para a sua órbita</h2>
        <Sparkles :size="16" />
      </div>
      <p class="muted">Histórias bem avaliadas para descobrir.</p>
      <AsyncState
        :loading="picks.isPending.value"
        :error="picks.error.value"
        :empty="!picks.data.value?.data.length"
        @retry="picks.refetch()"
        ><RouterLink
          v-for="(anime, index) in picks.data.value?.data.slice(0, 5)"
          :key="anime.id"
          :to="`/animes/${anime.id}`"
          class="discovery-item"
          ><span class="rank">0{{ index + 1 }}</span
          ><img v-if="safeUrl(anime.image)" :src="safeUrl(anime.image)" alt="" loading="lazy" />
          <div>
            <h3>{{ anime.title }}</h3>
            <span
              ><Star :size="11" />{{ score(anime.score) }}
              <span class="muted">· {{ anime.type || 'Anime' }}</span></span
            >
          </div></RouterLink
        ></AsyncState
      ><RouterLink to="/explorar" class="discovery-all"
        >Explorar o catálogo <ArrowUpRight :size="16"
      /></RouterLink>
      <div class="little-manifesto">
        Cada história favorita<br />diz um pouco de <em>você.</em><span>✦</span>
      </div>
    </aside>
  </div>
</template>
