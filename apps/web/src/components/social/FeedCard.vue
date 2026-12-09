<script setup lang="ts">
import { computed } from 'vue';
import type { ReviewFeedItem } from '@/api/types';
import { formatDate, timeAgo, workTitle } from '@/lib/format';
import { characterRoute, entryRoute } from '@/lib/library';
import { seasonPhrase } from '@/lib/seasons';
import CoverImage from '@/components/ui/CoverImage.vue';
import ReviewBlock from '@/components/ui/ReviewBlock.vue';
import ScoreBadge from '@/components/ui/ScoreBadge.vue';
import StatusPill from '@/components/ui/StatusPill.vue';
import UserAvatar from '@/components/ui/UserAvatar.vue';
import ReviewActions from './ReviewActions.vue';

const props = defineProps<{ item: ReviewFeedItem }>();

/** O que aconteceu, em uma frase, e para onde o assunto leva. */
const subject = computed(() => {
  const item = props.item;
  if (item.type === 'character_review_update')
    return {
      action: 'escreveu sobre',
      title: item.character.name,
      image: item.character.image,
      to: characterRoute(item.character.id, item.user.id),
    };
  if (item.type === 'season_review_update') {
    const kind = seasonPhrase(item.anime.type);
    return {
      action: kind ? `escreveu sobre ${kind}` : 'escreveu sobre',
      title: workTitle(item.anime),
      image: item.anime.image ?? item.franchise.image,
      to: entryRoute(item.franchise_list_id, item.user.id),
      franchise: workTitle(item.franchise),
    };
  }
  return {
    action: item.review ? 'escreveu sobre' : item.score != null ? 'avaliou' : 'adicionou',
    title: workTitle(item.franchise),
    image: item.franchise.image,
    to: entryRoute(item.id, item.user.id),
  };
});
const social = computed(() => ({
  likes: props.item.review_likes_count ?? 0,
  comments: props.item.review_comments_count ?? 0,
  liked: !!props.item.review_viewer_liked,
  saved: !!props.item.review_viewer_saved,
}));
const reviewKind = computed(() =>
  props.item.type === 'character_review_update'
    ? 'character'
    : props.item.type === 'season_review_update'
      ? 'anime'
      : 'franchise',
);
const profileRoute = computed(() => ({ name: 'profile', params: { id: props.item.user.id } }));
</script>

<template>
  <article class="flex gap-4 border-b border-line py-6 last:border-b-0">
    <RouterLink :to="profileRoute" class="h-fit rounded-3xl focus-ring">
      <UserAvatar :name="item.user.name" size="sm" />
    </RouterLink>

    <div class="flex min-w-0 flex-1 flex-col gap-4">
      <header class="flex flex-wrap items-baseline gap-x-1.5 text-sm">
        <RouterLink :to="profileRoute" class="font-bold text-ink-strong hover:underline">
          {{ item.user.name }}
        </RouterLink>
        <span class="text-muted">{{ subject.action }}</span>
        <RouterLink :to="subject.to" class="font-semibold text-ink-strong hover:text-accent">
          {{ subject.title }}
        </RouterLink>
        <span
          v-if="'franchise' in subject && subject.franchise !== subject.title"
          class="text-muted"
        >
          de {{ subject.franchise }}
        </span>
        <time
          :datetime="item.updated_at"
          :title="formatDate(item.updated_at, 'long')"
          class="text-muted before:me-1.5 before:content-['·']"
        >
          {{ timeAgo(item.updated_at) }}
        </time>
      </header>

      <div class="flex gap-4">
        <RouterLink :to="subject.to" class="shrink-0 focus-ring" tabindex="-1">
          <CoverImage
            :src="subject.image"
            :alt="subject.title"
            class="aspect-2/3 w-16 rounded-lg border border-line text-sm sm:w-20"
          />
        </RouterLink>
        <div class="flex min-w-0 flex-1 flex-col gap-3">
          <div class="flex flex-wrap items-center gap-4 text-sm">
            <ScoreBadge v-if="item.score != null" :score="item.score" />
            <StatusPill
              v-if="item.type !== 'character_review_update' && item.status"
              :status="item.status.status"
            />
          </div>
          <ReviewBlock
            v-if="item.review"
            :text="item.review"
            :spoiler="item.review_contains_spoilers"
            :owner-id="item.user.id"
            class="[&_p]:line-clamp-6"
          />
          <ReviewActions
            v-if="item.review && item.review_id"
            :kind="reviewKind"
            :review-id="item.review_id"
            :social="social"
            :owner-id="item.user.id"
          />
        </div>
      </div>
    </div>
  </article>
</template>
