<script setup lang="ts">
import type { Challenge } from '@/api/types';
import { plural } from '@/lib/format';
import { challengeFormat } from '@/lib/challenges';
import AppIcon from '@/components/ui/AppIcon.vue';

defineProps<{ challenge: Challenge }>();
</script>

<!-- Cartão de desafio: formato, título, descrição, participantes e se eu já votei. -->
<template>
  <article class="group relative flex h-full lift flex-col gap-3 card p-5">
    <div class="flex items-center justify-between gap-3 text-xs">
      <span class="font-bold tracking-widest text-accent uppercase">
        {{ challengeFormat(challenge) }}
      </span>
      <span
        v-if="challenge.viewer_participated"
        class="inline-flex items-center gap-1 rounded-full bg-brand/30 px-2 py-0.5 font-semibold text-ink"
      >
        <AppIcon name="check" class="size-3.5" /> Você votou
      </span>
      <span v-else-if="!challenge.is_open" class="rounded-full bg-hover px-2 py-0.5 text-muted">
        Encerrado
      </span>
    </div>
    <h3 class="text-xl font-bold text-ink-strong">
      <RouterLink
        :to="{ name: 'challenge', params: { slug: challenge.slug } }"
        class="transition-colors group-hover:text-accent after:absolute after:inset-0 after:rounded-[inherit] focus:outline-none"
      >
        {{ challenge.title }}
      </RouterLink>
    </h3>
    <p v-if="challenge.description" class="line-clamp-2 text-sm text-muted">
      {{ challenge.description }}
    </p>
    <p class="mt-auto flex items-center gap-1.5 pt-2 text-xs text-muted">
      <AppIcon name="user" class="size-4" />
      {{
        challenge.entries_count
          ? plural(challenge.entries_count, 'pessoa votou', 'pessoas votaram')
          : 'Seja a primeira pessoa a votar'
      }}
    </p>
    <span
      class="pointer-events-none absolute inset-0 rounded-[inherit] ring-brand-strong ring-inset group-focus-within:ring-2"
      aria-hidden="true"
    />
  </article>
</template>
