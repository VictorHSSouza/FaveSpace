<script setup lang="ts">
import { computed } from 'vue';
import type { Challenge } from '@/api/types';
import { plural } from '@/lib/format';
import { challengeFormat, groupName } from '@/lib/challenges';
import AppIcon from '@/components/ui/AppIcon.vue';
import CoverImage from '@/components/ui/CoverImage.vue';

const props = defineProps<{ challenge: Challenge }>();

// O 1º lugar, quando eu já posso ver o ranking (votei ou o desafio acabou).
const leader = computed(() => props.challenge.leaders?.[0] ?? null);
const leaderLabel = computed(() =>
  leader.value
    ? `${props.challenge.is_open ? 'Lidera' : 'Venceu'}: ${groupName(leader.value.characters)}`
    : '',
);
</script>

<!-- Cartão de desafio: formato, título, descrição, participantes, se eu já votei e quem lidera. -->
<template>
  <article class="group relative flex h-full lift flex-col gap-3 card p-5">
    <div class="flex items-start justify-between gap-4">
      <div class="flex min-w-0 flex-col gap-3">
        <p class="text-xs font-bold tracking-widest text-accent uppercase">
          {{ challengeFormat(challenge) }}
        </p>
        <h3 class="text-xl font-bold text-ink-strong">
          <RouterLink
            :to="{ name: 'challenge', params: { slug: challenge.slug } }"
            class="transition-colors group-hover:text-accent after:absolute after:inset-0 after:rounded-[inherit] focus:outline-none"
          >
            {{ challenge.title }}
          </RouterLink>
        </h3>
      </div>
      <div v-if="leader" class="flex shrink-0" :title="leaderLabel">
        <span class="sr-only">{{ leaderLabel }}</span>
        <CoverImage
          v-for="(character, index) in leader.characters"
          :key="character.id"
          :src="character.image"
          :alt="character.name"
          class="h-16 w-11 rounded-md border-2 border-canvas text-xs"
          :class="index > 0 && '-ms-5'"
        />
      </div>
    </div>
    <p v-if="challenge.description" class="line-clamp-2 text-sm text-muted">
      {{ challenge.description }}
    </p>
    <div class="mt-auto flex items-center justify-between gap-3 pt-2 text-xs text-muted">
      <span class="flex items-center gap-1.5">
        <AppIcon name="user" class="size-4" />
        {{
          challenge.entries_count
            ? plural(challenge.entries_count, 'pessoa votou', 'pessoas votaram')
            : 'Seja a primeira pessoa a votar'
        }}
      </span>
      <span
        v-if="challenge.viewer_participated"
        class="inline-flex shrink-0 items-center gap-1 rounded-full bg-brand/30 px-2 py-0.5 font-semibold text-ink"
      >
        <AppIcon name="check" class="size-3.5" /> Você votou
      </span>
      <span v-else-if="!challenge.is_open" class="shrink-0 rounded-full bg-hover px-2 py-0.5">
        Encerrado
      </span>
    </div>
    <span
      class="pointer-events-none absolute inset-0 rounded-[inherit] ring-brand-strong ring-inset group-focus-within:ring-2"
      aria-hidden="true"
    />
  </article>
</template>
