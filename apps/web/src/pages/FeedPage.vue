<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { feedApi } from '@/api';
import type { ChallengeFeedItem, FeedCard, FeedTab, ReviewFeedItem } from '@/api/types';
import { useToast } from '@/composables/useToast';
import { useMediaQuery } from '@/composables/useMediaQuery';
import { appendCards, feedReason, recallFeed, rememberFeed } from '@/lib/feed';
import { ApiError, errorMessage, isCancelled } from '@/lib/http';
import { vReveal } from '@/lib/reveal';
import AppTabs from '@/components/ui/AppTabs.vue';
import AsyncState from '@/components/ui/AsyncState.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import PageHero from '@/components/ui/PageHero.vue';
import FeedCardView from '@/components/social/FeedCard.vue';
import FeedGroupCard from '@/components/social/FeedGroupCard.vue';
import SuggestedPeople from '@/components/social/SuggestedPeople.vue';
import ChallengeFeedCard from '@/components/challenge/ChallengeFeedCard.vue';
import FeedSidebar from '@/components/social/FeedSidebar.vue';

const tabs: { value: FeedTab; label: string }[] = [
  { value: 'for_you', label: 'Para você' },
  { value: 'following', label: 'Seguindo' },
];
const route = useRoute();
const router = useRouter();
const toast = useToast();
// "Para você" é a padrão; "Seguindo" fica na URL para voltar à mesma aba.
const tab = computed<FeedTab>({
  get: () => (route.query.aba === 'seguindo' ? 'following' : 'for_you'),
  set: (value) => void router.replace({ query: value === 'following' ? { aba: 'seguindo' } : {} }),
});

const cards = ref<FeedCard[]>([]);
const cursor = ref<string | null>(null);
const loading = ref(false);
const loaded = ref(false);
const error = ref('');
let controller: AbortController | undefined;

async function load(reset: boolean) {
  if (!reset && (loading.value || !cursor.value)) return;
  controller?.abort();
  const current = (controller = new AbortController());
  loading.value = true;
  error.value = '';
  try {
    const page = await feedApi.cards(tab.value, reset ? null : cursor.value, current.signal);
    if (current !== controller) return;
    cards.value = reset ? page.data : appendCards(cards.value, page.data);
    cursor.value = page.meta.next_cursor;
    loaded.value = true;
  } catch (reason) {
    if (isCancelled(reason)) return;
    // A ordem de "Para você" vale por 15 minutos: depois disso o feed recomeça do topo.
    if (!reset && reason instanceof ApiError && reason.status === 422) {
      toast.info('O feed foi atualizado. Mostrando as novidades.');
      void load(true);
      return;
    }
    error.value = errorMessage(reason);
  } finally {
    if (current === controller) loading.value = false;
  }
}

// Ao voltar de uma resenha, os cartões já carregados voltam e a rolagem fica no mesmo ponto.
const recalled = recallFeed(tab.value);
if (recalled) {
  cards.value = recalled.cards;
  cursor.value = recalled.cursor;
  loaded.value = true;
}
watch(
  tab,
  () => {
    cards.value = [];
    cursor.value = null;
    loaded.value = false;
    void load(true);
  },
  { immediate: !recalled },
);

// Rolagem contínua: carrega a próxima página quando o fim da lista se aproxima. O botão
// "Carregar mais" faz o mesmo para teclado, leitor de tela e quando o observador não existe.
const sentinel = ref<HTMLElement>();
let observer: IntersectionObserver | undefined;
watch(sentinel, (element) => {
  observer?.disconnect();
  if (!element || typeof IntersectionObserver === 'undefined') return;
  observer = new IntersectionObserver(
    (entries) => {
      if (entries.some((entry) => entry.isIntersecting) && !error.value) void load(false);
    },
    { rootMargin: '600px 0px' },
  );
  observer.observe(element);
});
onBeforeUnmount(() => {
  if (loaded.value && !error.value)
    rememberFeed({ tab: tab.value, cards: cards.value, cursor: cursor.value });
  observer?.disconnect();
  controller?.abort();
});

const single = (card: FeedCard) => card.items[0];
const isReview = (card: FeedCard): boolean => single(card).entry.type !== 'challenge_entry';
const reviewEntry = (card: FeedCard) => single(card).entry as ReviewFeedItem;
const challengeEntry = (card: FeedCard) => single(card).entry as ChallengeFeedItem;
const emptyText = computed(() =>
  tab.value === 'following'
    ? 'Nada por aqui ainda. Quando as pessoas que você segue avaliarem, concluírem ou escreverem sobre um anime, aparece aqui.'
    : 'Ainda não há resenhas públicas para mostrar. Siga algumas pessoas para ver o que elas andam assistindo.',
);

// Só no computador largo: assim o celular não busca o que não vai mostrar.
const wide = useMediaQuery('(min-width: 1280px)');
</script>

<template>
  <section class="flex flex-col divide-y divide-line page-x py-8 md:py-10">
    <PageHero
      eyebrow="Feed"
      title="O que a sua turma anda vendo."
      subtitle="Notas, conclusões e resenhas de quem você segue e da comunidade."
    />

    <!-- A partir de 1280 px, uma coluna à direita que acompanha a rolagem; o feed mantém a largura. -->
    <div class="pt-4 xl:grid xl:grid-cols-[minmax(0,1fr)_20rem] xl:items-start xl:gap-12">
      <div class="flex min-w-0 flex-col gap-6">
        <AppTabs v-model="tab" :tabs="tabs" />

        <div :id="`panel-${tab}`" role="tabpanel" :aria-labelledby="`tab-${tab}`">
          <AsyncState
            :loading="loading && !loaded"
            :error="cards.length ? '' : error"
            :empty="loaded && !cards.length"
            mascot="violet"
            @retry="load(true)"
          >
            <template #loading>
              <div class="flex flex-col gap-6 py-6" aria-hidden="true">
                <div v-for="n in 4" :key="n" class="h-32 animate-pulse rounded-xl bg-hover" />
              </div>
            </template>
            <template #empty>
              <div class="flex flex-col gap-10">
                <p>{{ emptyText }}</p>
                <SuggestedPeople
                  title="Pessoas para seguir"
                  class="text-start text-base text-ink"
                />
              </div>
            </template>

            <div class="flex flex-col">
              <template v-for="(card, index) in cards" :key="card.key">
                <FeedGroupCard
                  v-if="card.type === 'group'"
                  v-reveal="index % 20"
                  :card="card"
                  :reason="feedReason(card.reason)"
                />
                <FeedCardView
                  v-else-if="isReview(card)"
                  v-reveal="index % 20"
                  :item="reviewEntry(card)"
                  :kinds="single(card).kinds"
                  :at="card.occurred_at"
                  :reason="feedReason(card.reason)"
                />
                <ChallengeFeedCard v-else v-reveal="index % 20" :item="challengeEntry(card)" />
              </template>
            </div>
          </AsyncState>

          <div
            v-if="loaded && cards.length"
            ref="sentinel"
            class="flex flex-col items-center gap-3 py-6"
          >
            <p v-if="error" class="text-sm text-red-600 dark:text-red-400" role="alert">
              {{ error }}
            </p>
            <BaseButton v-if="cursor" variant="outline" :loading="loading" @click="load(false)">
              {{ error ? 'Tentar de novo' : 'Carregar mais' }}
            </BaseButton>
            <p v-else class="text-sm text-muted">Você chegou ao fim do feed.</p>
          </div>
        </div>
      </div>
      <aside
        v-if="wide"
        aria-label="Para você"
        class="sticky top-24 -mx-2 max-h-[calc(100dvh-7rem)] [scrollbar-width:thin] overflow-x-hidden overflow-y-auto px-2 pt-14"
      >
        <FeedSidebar :hide-people="loaded && !cards.length" />
      </aside>
    </div>
  </section>
</template>
