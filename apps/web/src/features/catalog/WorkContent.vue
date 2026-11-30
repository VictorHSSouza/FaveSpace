<script setup lang="ts">
import { computed, ref, useId } from 'vue';
import type { WorkView } from '../../types/work';
import type { Anime } from './types';
import { workTitle } from './presentation';
import { useCharactersQuery } from './queries';
import AppTabs from '../../components/ui/AppTabs.vue';
import AsyncState from '../../components/ui/AsyncState.vue';
import PaginationBar from '../../components/ui/PaginationBar.vue';
import CoverImage from '../../components/ui/CoverImage.vue';
import AvatarImage from '../../components/ui/AvatarImage.vue';
const props = defineProps<{ work: WorkView; seasons?: Anime[]; reviewLabel?: string }>();
const tab = ref('overview'),
  currentPage = ref(1),
  uid = useId();
const tabs = computed(() => [
  { id: 'overview', label: 'Visão geral' },
  { id: 'characters', label: 'Personagens' },
  { id: 'review', label: props.reviewLabel || 'Minha avaliação' },
]);
const characters = useCharactersQuery(
  props.work.kind === 'anime' ? 'anime' : 'franchise',
  props.work.id,
  computed(() => tab.value === 'characters'),
  currentPage,
);
</script>
<template>
  <section class="mt-10 min-w-0">
    <AppTabs label="Detalhes da obra">
      <button
        v-for="item in tabs"
        :id="`${uid}-${item.id}`"
        :key="item.id"
        role="tab"
        :tabindex="tab === item.id ? 0 : -1"
        :aria-selected="tab === item.id"
        :aria-controls="`${uid}-panel`"
        @click="tab = item.id"
      >
        {{ item.label }}
      </button>
    </AppTabs>
    <div :id="`${uid}-panel`" role="tabpanel" :aria-labelledby="`${uid}-${tab}`" class="py-8">
      <div v-if="tab === 'overview'" class="flex flex-col gap-8">
        <section>
          <h2 class="mb-4 text-xl font-semibold">Sinopse</h2>
          <p class="max-w-4xl leading-relaxed wrap-anywhere whitespace-pre-wrap text-muted">
            {{ work.synopsis || 'Sinopse não disponível.' }}
          </p>
        </section>
        <section v-if="work.information?.length" class="rounded-xl border border-line p-5 sm:p-6">
          <h2 class="mb-6 text-xl font-semibold">Informações da obra</h2>
          <dl class="grid gap-6 sm:grid-cols-2 xl:grid-cols-3">
            <div v-for="item in work.information" :key="item.label" class="min-w-0">
              <dt class="mb-2 text-xs text-muted">{{ item.label }}</dt>
              <dd class="text-sm font-medium wrap-anywhere">{{ item.value }}</dd>
            </div>
          </dl>
        </section>
        <section v-if="seasons?.length">
          <h2 class="mb-5 text-xl font-semibold">Temporadas</h2>
          <div class="grid gap-4 sm:grid-cols-2">
            <RouterLink
              v-for="season in seasons"
              :key="season.id"
              :to="`/animes/${season.id}`"
              class="flex min-w-0 items-center gap-4 rounded-lg border border-line p-3 hover:bg-subtle"
              ><CoverImage
                class="h-20 w-14 shrink-0"
                :src="season.image || season.images?.[0]?.url"
                :title="workTitle(season)"
              /><span class="min-w-0 text-sm font-medium wrap-anywhere"
                >{{ workTitle(season)
                }}<span
                  v-if="season.episodes != null"
                  class="mt-1 block text-xs font-normal text-muted"
                  >{{ season.episodes }} episódios</span
                ></span
              ></RouterLink
            >
          </div>
        </section>
      </div>
      <AsyncState
        v-else-if="tab === 'characters'"
        :loading="characters.isPending.value"
        :error="characters.error.value"
        :empty="!characters.data.value?.data.length"
        empty-title="Nenhum personagem disponível"
        @retry="characters.refetch()"
      >
        <ul class="grid gap-6 sm:grid-cols-2 xl:grid-cols-3">
          <li
            v-for="character in characters.data.value?.data"
            :key="character.id"
            class="flex min-w-0 items-center gap-4"
          >
            <AvatarImage :src="character.image" :name="character.name" />
            <div class="min-w-0">
              <h3 class="text-sm font-medium wrap-anywhere">{{ character.name }}</h3>
              <p v-if="character.name_kanji" class="mt-1 text-xs text-muted">
                {{ character.name_kanji }}
              </p>
            </div>
          </li>
        </ul>
        <PaginationBar :meta="characters.data.value?.meta" @change="currentPage = $event" />
      </AsyncState>
      <slot v-else name="review" />
    </div>
  </section>
</template>
