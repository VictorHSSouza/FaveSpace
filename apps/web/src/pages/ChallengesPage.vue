<script setup lang="ts">
import { computed, ref } from 'vue';
import { challengeApi } from '@/api';
import type { Challenge } from '@/api/types';
import { useAsync } from '@/composables/useAsync';
import { useSession } from '@/composables/useSession';
import { vReveal } from '@/lib/reveal';
import AsyncState from '@/components/ui/AsyncState.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import PageHero from '@/components/ui/PageHero.vue';
import SkeletonGrid from '@/components/ui/SkeletonGrid.vue';
import ChallengeCard from '@/components/challenge/ChallengeCard.vue';
import SuggestChallengeDialog from '@/components/challenge/SuggestChallengeDialog.vue';

const { isVerified } = useSession();

// A API já ordena (destaques, abertos, mais novos); aqui só separo em prateleiras.
const all = useAsync(async (signal) => {
  const first = await challengeApi.list({}, signal);
  const rest = await Promise.all(
    Array.from({ length: Math.min(first.meta.last_page, 4) - 1 }, (_, n) =>
      challengeApi.list({ page: n + 2 }, signal),
    ),
  );
  return [...first.data, ...rest.flatMap((page) => page.data)];
});
const shelves = computed(() => {
  const items = all.data.value ?? [];
  const open = items.filter((item) => item.is_open);
  const sections: { title: string; hint: string; items: Challenge[] }[] = [
    {
      title: 'Em destaque',
      hint: 'Os desafios da vez.',
      items: open.filter((item) => item.featured && !item.viewer_participated),
    },
    {
      title: 'Abertos',
      hint: 'Monte seu Top e veja o que a comunidade acha.',
      items: open.filter((item) => !item.featured && !item.viewer_participated),
    },
    {
      title: 'Seus Tops',
      hint: 'Dá para mudar enquanto o desafio estiver aberto.',
      items: items.filter((item) => item.viewer_participated),
    },
    {
      title: 'Encerrados',
      hint: 'O resultado final de cada um.',
      items: items.filter((item) => !item.is_open && !item.viewer_participated),
    },
  ];
  return sections.filter((section) => section.items.length);
});

const suggesting = ref(false);
</script>

<template>
  <section class="flex flex-col divide-y divide-line page-x py-8 md:py-10">
    <PageHero
      eyebrow="Desafios"
      title="Quem é o melhor? Você decide."
      subtitle="Monte seu Top 5 de casais, vilões, trios e muito mais, e compare com quem você segue."
    >
      <template #actions>
        <BaseButton
          icon="plus"
          variant="outline"
          :disabled="!isVerified"
          :title="isVerified ? undefined : 'Confirme seu e-mail para sugerir'"
          @click="suggesting = true"
        >
          Sugerir desafio
        </BaseButton>
      </template>
    </PageHero>

    <div class="flex flex-col gap-14 py-10">
      <AsyncState
        :loading="all.loading.value && !all.data.value"
        :error="all.error.value"
        :empty="!shelves.length"
        empty-text="Nenhum desafio por enquanto. Que tal sugerir o primeiro?"
        @retry="all.reload"
      >
        <template #loading><SkeletonGrid :count="6" /></template>
        <div class="flex flex-col gap-14">
          <section v-for="shelf in shelves" :key="shelf.title" class="flex flex-col gap-5">
            <header>
              <h2 class="text-lg font-bold md:text-xl">{{ shelf.title }}</h2>
              <p class="text-sm text-muted">{{ shelf.hint }}</p>
            </header>
            <ul class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
              <li v-for="(challenge, index) in shelf.items" :key="challenge.id" v-reveal="index">
                <ChallengeCard :challenge="challenge" />
              </li>
            </ul>
          </section>
        </div>
      </AsyncState>
    </div>

    <SuggestChallengeDialog :open="suggesting" @close="suggesting = false" />
  </section>
</template>
