<script setup lang="ts">
import { ref } from 'vue';
import { feedApi } from '@/api';
import { useAsync } from '@/composables/useAsync';
import { vReveal } from '@/lib/reveal';
import AsyncState from '@/components/ui/AsyncState.vue';
import PageHero from '@/components/ui/PageHero.vue';
import PaginationBar from '@/components/ui/PaginationBar.vue';
import FeedCard from '@/components/social/FeedCard.vue';
import ChallengeFeedCard from '@/components/challenge/ChallengeFeedCard.vue';

const page = ref(1);
const feed = useAsync((signal) => feedApi.list(page.value, signal), { watch: [page] });
</script>

<template>
  <section class="flex flex-col divide-y divide-line page-x py-12 md:py-16">
    <PageHero
      eyebrow="Feed"
      title="O que a sua turma anda vendo."
      subtitle="Notas, resenhas e personagens de quem você segue."
    />

    <div class="flex max-w-3xl flex-col gap-6 pt-4">
      <AsyncState
        :loading="feed.loading.value && !feed.data.value"
        :error="feed.error.value"
        :empty="!feed.data.value?.data.length"
        @retry="feed.reload"
      >
        <template #loading>
          <div class="flex flex-col gap-6 py-6" aria-hidden="true">
            <div v-for="n in 4" :key="n" class="h-32 animate-pulse rounded-xl bg-hover" />
          </div>
        </template>
        <template #empty>
          Nada por aqui ainda. Quando as pessoas que você segue avaliarem ou escreverem sobre um
          anime, aparece aqui.
        </template>
        <div
          class="flex flex-col transition-opacity"
          :class="feed.loading.value && 'pointer-events-none opacity-60'"
        >
          <template v-for="(item, index) in feed.data.value?.data" :key="`${item.type}-${item.id}`">
            <ChallengeFeedCard
              v-if="item.type === 'challenge_entry'"
              v-reveal="index"
              :item="item"
            />
            <FeedCard v-else v-reveal="index" :item="item" />
          </template>
        </div>
      </AsyncState>

      <PaginationBar
        v-if="feed.data.value"
        :page="feed.data.value.meta.current_page"
        :last-page="feed.data.value.meta.last_page"
        @change="page = $event"
      />
    </div>
  </section>
</template>
