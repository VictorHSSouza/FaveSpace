<script setup lang="ts">
import { computed } from 'vue';
import type { SavedReview } from '@/api/types';
import { savedReviewKind } from '@/lib/favorites';
import { reviewRoute } from '@/lib/feed';
import { plural, timeAgo, workTitle } from '@/lib/format';
import AppIcon from '@/components/ui/AppIcon.vue';
import CoverImage from '@/components/ui/CoverImage.vue';
import ScoreBadge from '@/components/ui/ScoreBadge.vue';
import SpoilerGuard from '@/components/ui/SpoilerGuard.vue';

const props = defineProps<{ item: SavedReview }>();
defineEmits<{ remove: [] }>();
const review = computed(() => props.item.target);
const title = computed(() => workTitle(review.value.subject));
const to = computed(() => reviewRoute(savedReviewKind(props.item.type), review.value.id));
</script>

<!-- Resenha salva: a obra, quem escreveu e um trecho. O título abre a resenha inteira. -->
<template>
  <article class="flex h-full gap-4 card p-4">
    <RouterLink :to="to" class="shrink-0 self-start rounded-md focus-ring" tabindex="-1">
      <CoverImage
        :src="review.subject.image"
        :alt="title"
        class="aspect-2/3 w-20 rounded-md text-xs sm:w-24"
      />
    </RouterLink>
    <div class="flex min-w-0 flex-1 flex-col gap-2">
      <div class="flex flex-col gap-1">
        <h2 class="leading-snug font-bold">
          <RouterLink :to="to" class="tap rounded-sm focus-ring hover:text-accent">
            {{ title }}
          </RouterLink>
        </h2>
        <p class="text-xs text-muted">
          por
          <RouterLink
            :to="{ name: 'profile', params: { id: review.user.id } }"
            class="relative tap rounded-sm font-semibold text-ink focus-ring hover:underline"
            >{{ review.user.name }}</RouterLink
          >
          · {{ timeAgo(review.created_at) }}
          <template v-if="!review.is_current">· versão antiga</template>
          <template v-if="review.score != null">
            · <ScoreBadge :score="review.score" class="text-ink!" />
          </template>
        </p>
      </div>
      <SpoilerGuard
        :spoiler="review.contains_spoilers"
        :owner-id="review.user.id"
        :franchise-id="review.franchise_id"
      >
        <p
          class="line-clamp-4 border-s-2 border-brand-strong ps-3 font-serif break-words text-ink-strong"
        >
          {{ review.text }}
        </p>
      </SpoilerGuard>
      <div class="mt-auto flex flex-wrap items-center gap-x-4 gap-y-1 pt-1 text-sm text-muted">
        <span class="inline-flex items-center gap-1.5">
          <AppIcon name="heart" class="size-5" />
          <span aria-hidden="true" class="tabular-nums">{{ review.likes_count }}</span>
          <span class="sr-only">{{ plural(review.likes_count, 'curtida', 'curtidas') }}</span>
        </span>
        <span class="inline-flex items-center gap-1.5">
          <AppIcon name="chat" class="size-5" />
          <span aria-hidden="true" class="tabular-nums">{{ review.comments_count }}</span>
          <span class="sr-only">
            {{ plural(review.comments_count, 'comentário', 'comentários') }}
          </span>
        </span>
        <button
          type="button"
          class="ms-auto inline-flex min-h-11 items-center gap-1.5 rounded-lg px-2 text-accent focus-ring transition-colors hover:bg-hover"
          :aria-label="`Tirar dos salvos a resenha de ${review.user.name} sobre ${title}`"
          title="Tirar dos salvos"
          @click="$emit('remove')"
        >
          <AppIcon name="bookmark" class="size-5" solid />
          Salva
        </button>
      </div>
    </div>
  </article>
</template>
