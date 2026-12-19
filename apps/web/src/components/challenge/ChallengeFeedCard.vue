<script setup lang="ts">
import { computed } from 'vue';
import type { ChallengeFeedItem } from '@/api/types';
import { formatDate, timeAgo } from '@/lib/format';
import { groupName, groupOrigin } from '@/lib/challenges';
import BaseButton from '@/components/ui/BaseButton.vue';
import CoverImage from '@/components/ui/CoverImage.vue';
import UserAvatar from '@/components/ui/UserAvatar.vue';

const props = defineProps<{ item: ChallengeFeedItem }>();
const profileRoute = computed(() => ({ name: 'profile', params: { id: props.item.user.id } }));
const challengeRoute = computed(() => ({
  name: 'challenge',
  params: { slug: props.item.challenge.slug },
}));
// No feed cabem as três primeiras posições; o 1º lugar ganha destaque.
const shown = computed(() => props.item.picks.slice(0, 3));
</script>

<!-- "Marina montou o Top de Melhor casal": as primeiras posições e o convite para votar. -->
<template>
  <article class="flex gap-4 border-b border-line py-6 last:border-b-0">
    <RouterLink :to="profileRoute" class="h-fit rounded-3xl focus-ring">
      <UserAvatar :name="item.user.name" :src="item.user.avatar" size="sm" />
    </RouterLink>

    <div class="flex min-w-0 flex-1 flex-col gap-4">
      <header class="flex flex-wrap items-baseline gap-x-1.5 text-sm">
        <RouterLink :to="profileRoute" class="font-bold text-ink-strong hover:underline">
          {{ item.user.name }}
        </RouterLink>
        <span class="text-muted">montou o Top de</span>
        <RouterLink :to="challengeRoute" class="font-semibold text-ink-strong hover:text-accent">
          {{ item.challenge.title }}
        </RouterLink>
        <time
          :datetime="item.updated_at"
          :title="formatDate(item.updated_at, 'long')"
          class="text-muted before:me-1.5 before:content-['·']"
        >
          {{ timeAgo(item.updated_at) }}
        </time>
      </header>

      <ol class="flex flex-col gap-2">
        <li
          v-for="pick in shown"
          :key="pick.position"
          class="flex items-center gap-3 rounded-xl p-2"
          :class="pick.position === 1 ? 'border-2 border-brand-strong/50 bg-brand/5' : ''"
        >
          <span
            class="grid size-8 shrink-0 place-items-center rounded-full text-sm font-black"
            :class="pick.position === 1 ? 'bg-brand text-on-brand' : 'bg-hover'"
          >
            {{ pick.position }}º
          </span>
          <div class="flex shrink-0 -space-x-2">
            <CoverImage
              v-for="character in pick.characters"
              :key="character.id"
              :src="character.image"
              :alt="character.name"
              class="aspect-2/3 rounded-md text-[10px] ring-2 ring-canvas"
              :class="pick.position === 1 ? 'w-12' : 'w-9'"
            />
          </div>
          <div class="min-w-0">
            <p class="truncate text-sm font-semibold">{{ groupName(pick.characters) }}</p>
            <p class="truncate text-xs text-muted">{{ groupOrigin(pick.characters) }}</p>
          </div>
        </li>
      </ol>
      <p v-if="item.picks.length > shown.length" class="-mt-2 text-xs text-muted">
        e mais {{ item.picks.length - shown.length }}
      </p>
      <p v-if="item.caption" class="border-s-2 border-brand-strong ps-4 font-serif">
        {{ item.caption }}
      </p>
      <BaseButton :to="challengeRoute" icon="trophy" size="sm" variant="outline" class="self-start">
        Monte o seu
      </BaseButton>
    </div>
  </article>
</template>
