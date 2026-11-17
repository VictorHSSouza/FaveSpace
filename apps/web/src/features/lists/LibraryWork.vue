<script setup lang="ts">
import { computed } from 'vue';
import { MessageSquare, Star } from 'lucide-vue-next';
import type { ListEntry } from './types';
import type { Review } from '../reviews/types';
import { visibilityLabels } from '../../lib/format';
import CoverImage from '../../components/ui/CoverImage.vue';
import LibraryProgress from './LibraryProgress.vue';
import { libraryTitle } from './library';
const props = withDefaults(
  defineProps<{
    entry: ListEntry;
    currentReview?: Review;
    mobile?: boolean;
    showCover?: boolean;
    total?: number;
  }>(),
  { showCover: true },
);
const title = computed(() => libraryTitle(props.entry.franchise));
const originalTitle = computed(() => {
  const original = props.entry.franchise.title.trim();
  return original && original.toLowerCase() !== title.value.trim().toLowerCase()
    ? original
    : undefined;
});
</script>
<template>
  <div class="relative flex min-w-0 items-center gap-2.5 @[661px]/library:gap-3.5">
    <RouterLink
      v-if="!mobile"
      class="absolute inset-0 z-10 rounded-lg focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-accent"
      :to="`/listas/${entry.id}`"
      :aria-label="`Ver lista de ${title}`"
    />
    <CoverImage
      v-if="showCover"
      class="h-[68px] w-12 shrink-0 rounded-lg @[661px]/library:h-[78px] @[661px]/library:w-14"
      :src="entry.franchise.image"
      :title="title"
    />
    <div class="min-w-0">
      <component
        :is="mobile ? 'h2' : 'span'"
        class="block text-sm font-semibold leading-[1.45] wrap-anywhere group-hover:underline group-hover:underline-offset-4 @[661px]/library:text-[15px]"
      >
        {{ title }}
        <Star
          v-if="entry.favorite"
          class="ml-1.5 inline size-3 fill-current text-accent"
          aria-label="Destaque pessoal"
        />
      </component>
      <p
        v-if="originalTitle"
        class="mt-0.5 text-xs font-normal leading-normal text-muted wrap-anywhere"
      >
        {{ originalTitle }}
      </p>
      <LibraryProgress
        class="mt-[5px] block text-[10px] leading-normal text-muted @[661px]/library:text-[11px]"
        :title="title"
        :progress="entry.progress"
        :total="total"
      />
      <p
        class="mt-[5px] text-[10px] leading-normal text-muted wrap-anywhere @[661px]/library:text-[11px]"
      >
        <span v-if="entry.seasons?.length"
          >{{ entry.seasons.length }} {{ entry.seasons.length === 1 ? 'temporada' : 'temporadas'
          }}<span aria-hidden="true"> · </span></span
        >{{ visibilityLabels[entry.visibility] }}
      </p>
      <RouterLink
        v-if="currentReview"
        class="relative z-20 mt-[5px] inline-flex items-center gap-1 text-[11px] text-muted hover:text-accent"
        :to="`/reviews/franchise/${currentReview.id}`"
        ><MessageSquare class="size-3" />Ver review</RouterLink
      >
    </div>
  </div>
</template>
