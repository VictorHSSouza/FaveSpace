<script setup lang="ts">
import type { FeedItem } from './types';
import { feedReviewText, legacyReviewId } from './feed';
import { date, score, statusLabel } from '../../lib/format';
import { workTitle } from '../catalog/presentation';
import AvatarImage from '../../components/ui/AvatarImage.vue';
import CharacterCard from '../characters/CharacterCard.vue';
import CoverImage from '../../components/ui/CoverImage.vue';
import ButtonLink from '../../components/ui/ButtonLink.vue';
import ReviewActions from '../reviews/ReviewActions.vue';
defineProps<{ item: FeedItem }>();
</script>
<template>
  <article class="feed-post flex gap-4 border-b border-line py-6">
    <RouterLink :to="`/perfil/${item.user.id}`"
      ><AvatarImage :name="item.user.name" :src="item.user.avatar"
    /></RouterLink>
    <div class="min-w-0 flex-1">
      <div
        class="flex flex-wrap items-baseline gap-x-2 [&_strong]:text-sm [&>span]:text-xs [&>span]:text-muted"
      >
        <RouterLink :to="`/perfil/${item.user.id}`"
          ><strong>{{ item.user.name }}</strong></RouterLink
        ><span
          >{{ item.user.username ? '@' + item.user.username + ' · ' : ''
          }}{{ date(item.updated_at) }}</span
        >
      </div>
      <p class="text-xs text-muted">
        {{
          item.type === 'character_review_update'
            ? 'Publicou uma resenha de personagem'
            : 'Atualizou sua lista'
        }}
      </p>
      <p
        v-if="feedReviewText(item)"
        class="mt-3 text-base leading-relaxed wrap-anywhere whitespace-pre-wrap"
      >
        {{ feedReviewText(item) }}
      </p>
      <CharacterCard
        v-if="item.type === 'character_review_update'"
        class="mt-4"
        :character="item.character"
        :score="item.score"
        compact
      />
      <RouterLink
        v-else
        class="mt-4 flex min-w-0 items-center gap-3 rounded-lg border border-line bg-subtle p-3 [&_small]:mt-1 [&_small]:block [&_small]:text-xs [&_small]:text-muted [&_strong]:block [&_strong]:text-sm [&_strong]:wrap-anywhere [&>div]:min-w-0"
        :to="`/listas/${item.id}`"
        ><CoverImage :src="item.franchise.image" :title="workTitle(item.franchise)" />
        <div>
          <strong>{{ workTitle(item.franchise) }}</strong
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
        :kind="
          item.current_review.kind ||
          (item.type === 'character_review_update' ? 'character' : 'franchise')
        "
      /><ButtonLink
        v-else-if="legacyReviewId(item)"
        class="justify-start border-0 p-0 text-xs"
        :to="`/reviews/${item.type === 'character_review_update' ? 'character' : 'franchise'}/${legacyReviewId(item)}`"
        variant="ghost"
        >Abrir review e comentários</ButtonLink
      >
    </div>
  </article>
</template>
