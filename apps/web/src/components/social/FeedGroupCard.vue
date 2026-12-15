<script setup lang="ts">
import { computed, ref } from 'vue';
import type { FeedCard } from '@/api/types';
import { feedAction, feedGroupNoun, feedSubject } from '@/lib/feed';
import { formatDate, timeAgo } from '@/lib/format';
import BaseButton from '@/components/ui/BaseButton.vue';
import CoverImage from '@/components/ui/CoverImage.vue';
import ScoreBadge from '@/components/ui/ScoreBadge.vue';
import UserAvatar from '@/components/ui/UserAvatar.vue';

const props = defineProps<{ card: FeedCard; reason?: string | null }>();

const open = ref(false);
const profileRoute = computed(() => ({ name: 'profile', params: { id: props.card.user.id } }));
const items = computed(() =>
  props.card.items.map((item) => ({ ...item, subject: feedSubject(item.entry) })),
);
// Até 6 capas na tela larga; no celular, 4.
const covers = computed(() => items.value.slice(0, 6));
const hidden = computed(() => props.card.items_total - props.card.items.length);
</script>

<!-- "Ana avaliou e concluiu 5 animes": várias atualizações próximas da mesma pessoa num cartão. -->
<template>
  <article class="flex gap-4 border-b border-line py-6 last:border-b-0">
    <RouterLink :to="profileRoute" class="h-fit rounded-3xl focus-ring">
      <UserAvatar :name="card.user.name" :src="card.user.avatar" size="sm" />
    </RouterLink>

    <div class="flex min-w-0 flex-1 flex-col gap-4">
      <header class="flex flex-wrap items-baseline gap-x-1.5 text-sm">
        <RouterLink :to="profileRoute" class="tap font-bold text-ink-strong hover:underline">
          {{ card.user.name }}
        </RouterLink>
        <span class="text-muted">{{ feedAction(card.kinds) }}</span>
        <span class="font-semibold text-ink-strong">{{ feedGroupNoun(card) }}</span>
        <time
          :datetime="card.occurred_at"
          :title="formatDate(card.occurred_at, 'long')"
          class="text-muted before:me-1.5 before:content-['·']"
        >
          {{ timeAgo(card.occurred_at) }}
        </time>
        <span v-if="reason" class="text-xs text-muted before:me-1.5 before:content-['·']">
          {{ reason }}
        </span>
      </header>

      <ul v-if="!open" class="flex gap-3" aria-label="Capas">
        <li
          v-for="(item, index) in covers"
          :key="`${item.entry.type}-${item.entry.id}`"
          class="w-16 sm:w-20"
          :class="index >= 4 && 'hidden md:block'"
        >
          <RouterLink :to="item.subject.to" class="flex flex-col gap-1.5 focus-ring">
            <CoverImage
              :src="item.subject.image"
              :alt="item.subject.title"
              class="aspect-2/3 w-full rounded-lg border border-line text-sm"
            />
            <ScoreBadge v-if="item.score != null" :score="item.score" class="self-start text-xs" />
          </RouterLink>
        </li>
      </ul>

      <ul
        v-else
        :id="`feed-group-${card.key}`"
        class="flex max-w-3xl flex-col divide-y divide-line"
      >
        <li
          v-for="item in items"
          :key="`${item.entry.type}-${item.entry.id}`"
          class="flex items-center gap-3 py-2.5"
        >
          <RouterLink :to="item.subject.to" class="shrink-0 focus-ring" tabindex="-1">
            <CoverImage
              :src="item.subject.image"
              :alt="item.subject.title"
              class="aspect-2/3 w-10 rounded border border-line text-xs"
            />
          </RouterLink>
          <div class="flex min-w-0 flex-1 flex-col text-sm">
            <RouterLink
              :to="item.subject.to"
              class="truncate font-semibold text-ink-strong hover:text-accent"
            >
              {{ item.subject.title }}
            </RouterLink>
            <span class="text-muted">{{ feedAction(item.kinds) }}</span>
          </div>
          <ScoreBadge v-if="item.score != null" :score="item.score" />
        </li>
        <li v-if="hidden > 0" class="py-2.5 text-sm text-muted">E mais {{ hidden }} no perfil.</li>
      </ul>

      <BaseButton
        size="sm"
        variant="ghost"
        class="self-start"
        :aria-expanded="open"
        :aria-controls="`feed-group-${card.key}`"
        @click="open = !open"
      >
        {{ open ? 'Mostrar só as capas' : 'Ver tudo' }}
      </BaseButton>
    </div>
  </article>
</template>
