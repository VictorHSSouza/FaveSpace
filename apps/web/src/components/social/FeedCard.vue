<script setup lang="ts">
import { computed, ref } from 'vue';
import { useRouter } from 'vue-router';
import type { FeedKind, ReviewFeedItem } from '@/api/types';
import { feedAction, reviewRoute } from '@/lib/feed';
import { useSession } from '@/composables/useSession';
import { hidesReview } from '@/lib/spoiler';
import { formatDate, timeAgo, workTitle } from '@/lib/format';
import { characterRoute, entryRoute } from '@/lib/library';
import { seasonPhrase } from '@/lib/seasons';
import CoverImage from '@/components/ui/CoverImage.vue';
import ReviewBlock from '@/components/ui/ReviewBlock.vue';
import ScoreBadge from '@/components/ui/ScoreBadge.vue';
import StatusPill from '@/components/ui/StatusPill.vue';
import UserAvatar from '@/components/ui/UserAvatar.vue';
import ReviewActions from './ReviewActions.vue';

const props = defineProps<{
  item: ReviewFeedItem;
  /** No feed novo: o que aconteceu (nota, conclusão, resenha) e quando. */
  kinds?: FeedKind[];
  at?: string;
  /** Motivo discreto do cartão em "Para você". */
  reason?: string | null;
  /** Tela da resenha: texto inteiro e comentários abertos. */
  full?: boolean;
}>();
const router = useRouter();
const when = computed(() => props.at ?? props.item.updated_at);

/** O que aconteceu, em uma frase, e para onde o assunto leva. */
const subject = computed(() => {
  const item = props.item;
  if (item.type === 'character_review_update')
    return {
      action: props.kinds ? feedAction(props.kinds) : 'escreveu sobre',
      title: item.character.name,
      image: item.character.image,
      to: characterRoute(item.character.id, item.user.id),
    };
  if (item.type === 'season_review_update') {
    const kind = seasonPhrase(item.anime.type);
    return {
      action: `${props.kinds ? feedAction(props.kinds) : 'escreveu sobre'}${kind ? ` ${kind}` : ''}`,
      title: workTitle(item.anime),
      image: item.anime.image ?? item.franchise.image,
      to: entryRoute(item.franchise_list_id, item.user.id),
      franchise: workTitle(item.franchise),
    };
  }
  return {
    action: props.kinds
      ? feedAction(props.kinds)
      : item.review
        ? 'escreveu sobre'
        : item.score != null
          ? 'avaliou'
          : 'adicionou',
    title: workTitle(item.franchise),
    image: item.franchise.image,
    to: entryRoute(item.id, item.user.id),
  };
});
/** Anime da resenha, para quem esconde as resenhas dele; personagem não tem. */
const franchise = computed(() =>
  props.item.type === 'character_review_update'
    ? undefined
    : { id: props.item.franchise.id, title: workTitle(props.item.franchise) },
);
const { user } = useSession();
const revealed = ref(false);
/** No feed, a resenha escondida encolhe o cartão; na tela dela, só o texto dá lugar ao aviso. */
const collapsed = computed(
  () =>
    !props.full &&
    !revealed.value &&
    !!props.item.review &&
    hidesReview({ ownerId: props.item.user.id, franchiseId: franchise.value?.id }, user.value),
);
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
const reviewTo = computed(() =>
  props.item.review_id ? reviewRoute(reviewKind.value, props.item.review_id) : undefined,
);
/** No feed, clicar no texto abre a resenha; botões e links dentro dele seguem normais. */
function openReview(event: MouseEvent) {
  if (props.full || !reviewTo.value) return;
  if ((event.target as HTMLElement).closest('a, button')) return;
  if (window.getSelection()?.toString()) return;
  void router.push(reviewTo.value);
}
const profileRoute = computed(() => ({ name: 'profile', params: { id: props.item.user.id } }));
</script>

<template>
  <article class="flex gap-4 border-b border-line py-6 last:border-b-0">
    <RouterLink :to="profileRoute" class="h-fit rounded-3xl focus-ring">
      <UserAvatar :name="item.user.name" :src="item.user.avatar" size="sm" />
    </RouterLink>

    <div class="flex min-w-0 flex-1 flex-col gap-4">
      <header class="flex flex-wrap items-baseline gap-x-1.5 text-sm">
        <RouterLink :to="profileRoute" class="tap font-bold text-ink-strong hover:underline">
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
          :datetime="when"
          :title="formatDate(when, 'long')"
          class="text-muted before:me-1.5 before:content-['·']"
        >
          {{ timeAgo(when) }}
        </time>
        <span v-if="reason" class="text-xs text-muted before:me-1.5 before:content-['·']">
          {{ reason }}
        </span>
      </header>

      <div v-if="collapsed" class="-mt-3 flex items-center justify-between gap-3 text-sm">
        <p class="flex flex-wrap items-center gap-x-3 gap-y-1 text-muted">
          <ScoreBadge v-if="item.score != null" :score="item.score" />
          <StatusPill
            v-if="item.type !== 'character_review_update' && item.status"
            :status="item.status.status"
          />
          <span>
            Resenha escondida ·
            <button
              type="button"
              class="relative tap rounded-sm font-semibold text-accent underline-offset-4 focus-ring hover:underline"
              aria-label="Ler esta resenha"
              @click="revealed = true"
            >
              Ler
            </button>
          </span>
        </p>
        <ReviewActions
          v-if="item.review_id"
          menu-only
          :kind="reviewKind"
          :review-id="item.review_id"
          :social="social"
          :owner-id="item.user.id"
          :franchise="franchise"
        />
      </div>
      <div v-else class="flex gap-4">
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
            v-model:revealed="revealed"
            :text="item.review"
            :spoiler="item.review_contains_spoilers"
            :owner-id="item.user.id"
            :franchise-id="franchise?.id"
            class="max-w-3xl"
            :class="!full && reviewTo && 'cursor-pointer [&_p]:line-clamp-6'"
            @click="openReview"
          />
          <ReviewActions
            v-if="item.review && item.review_id"
            class="max-w-3xl"
            :kind="reviewKind"
            :review-id="item.review_id"
            :social="social"
            :owner-id="item.user.id"
            :franchise="franchise"
            :revealed="revealed"
            :open="full"
            :comments-to="full ? undefined : reviewTo"
          />
        </div>
      </div>
    </div>
  </article>
</template>
