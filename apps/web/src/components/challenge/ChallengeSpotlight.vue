<script setup lang="ts">
import { computed } from 'vue';
import type { Challenge } from '@/api/types';
import { plural } from '@/lib/format';
import { challengeFormat, groupName, timeLeft } from '@/lib/challenges';
import AppIcon from '@/components/ui/AppIcon.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import CoverImage from '@/components/ui/CoverImage.vue';

const props = defineProps<{ challenge: Challenge }>();

// Pódio na ordem visual 2º, 1º, 3º; o 1º fica maior.
const podium = computed(() => {
  const leaders = props.challenge.leaders ?? [];
  return [1, 0, 2]
    .map((index) => ({ leader: leaders[index], rank: index + 1 }))
    .filter((item) => !!item.leader);
});
const left = computed(() => timeLeft(props.challenge.ends_at));
const group = computed(() => props.challenge.group_size > 1);
// Tamanho das capas: um personagem fica grande; em grupo, as capas encolhem e se sobrepõem.
const cover = (rank: number) =>
  !group.value
    ? rank === 1
      ? 'h-36 w-26 text-xl'
      : 'h-28 w-20 text-base'
    : rank === 1
      ? 'h-16 w-11 text-xs sm:h-28 sm:w-20 sm:text-base'
      : 'h-16 w-11 text-xs sm:h-20 sm:w-14 sm:text-sm';
const overlap = (rank: number) => (rank === 1 ? '-ms-3 sm:-ms-5' : '-ms-3 sm:-ms-4');
const route = computed(() => ({ name: 'challenge', params: { slug: props.challenge.slug } }));
</script>

<!-- O desafio da semana: chamada para votar e, para quem já pode ver, o pódio de agora. -->
<template>
  <section
    class="grid items-center gap-8 card p-6 md:p-8 lg:grid-cols-[minmax(0,1fr)_auto] lg:gap-10"
    aria-labelledby="spotlight-title"
  >
    <div class="flex flex-col gap-3">
      <p class="text-xs font-bold tracking-widest text-accent uppercase">
        ★ Desafio da semana · {{ challengeFormat(challenge) }}
      </p>
      <h2 id="spotlight-title" class="text-2xl font-bold text-balance text-ink-strong md:text-3xl">
        {{ challenge.title }}
      </h2>
      <p v-if="challenge.description" class="text-sm text-muted">{{ challenge.description }}</p>
      <p class="flex flex-wrap items-center gap-x-3 gap-y-2 pt-2 text-sm text-muted">
        <span
          v-if="left"
          class="rounded-full bg-amber-500/15 px-2 py-0.5 text-xs text-amber-700 dark:text-amber-300"
        >
          {{ left }}
        </span>
        <span>
          {{
            challenge.entries_count
              ? plural(challenge.entries_count, 'pessoa votou', 'pessoas votaram')
              : 'Ninguém votou ainda'
          }}<template v-if="challenge.following_votes">
            · {{ challenge.following_votes }} de quem você segue
          </template>
        </span>
      </p>
      <div class="pt-3">
        <BaseButton :to="route" class="max-sm:w-full">
          {{ challenge.viewer_participated ? 'Ver ranking' : 'Montar meu Top' }}
        </BaseButton>
      </div>
    </div>

    <!-- Um personagem: pódio com 2º, 1º e 3º. Duplas e trios: as capas do grupo lado a lado; no celular, uma linha por lugar. -->
    <ol
      v-if="podium.length"
      class="flex justify-center gap-3 md:gap-4"
      :class="group ? 'items-end max-sm:flex-col max-sm:items-stretch' : 'items-end'"
      aria-label="Quem lidera agora"
    >
      <li
        v-for="{ leader, rank } in podium"
        :key="leader!.group_key"
        class="flex flex-col items-center gap-2 text-center"
        :class="[
          rank === 1 ? 'order-2' : rank === 2 ? 'order-1' : 'order-3',
          group
            ? 'max-sm:flex-row max-sm:gap-3 max-sm:text-start sm:max-w-52'
            : rank === 1
              ? 'w-28'
              : 'w-24',
          group &&
            (rank === 1 ? 'max-sm:order-1' : rank === 2 ? 'max-sm:order-2' : 'max-sm:order-3'),
        ]"
      >
        <div class="relative flex shrink-0">
          <CoverImage
            v-for="(character, index) in leader!.characters"
            :key="character.id"
            :src="character.image"
            :alt="character.name"
            class="rounded-lg border-2 border-canvas"
            :class="[cover(rank), index > 0 && overlap(rank)]"
          />
          <span
            class="absolute -start-2.5 -top-2.5 grid size-7 place-items-center rounded-full text-xs font-bold"
            :class="rank === 1 ? 'bg-brand-strong text-black' : 'bg-ink-strong text-canvas'"
          >
            {{ rank }}
          </span>
        </div>
        <span
          class="flex min-w-0 flex-col gap-1"
          :class="group ? 'sm:items-center' : 'items-center'"
        >
          <span class="line-clamp-2 text-sm font-bold text-ink-strong">
            {{ groupName(leader!.characters) }}
          </span>
          <span class="text-xs text-muted">{{ leader!.share }}%</span>
        </span>
      </li>
    </ol>
    <p
      v-else-if="challenge.leaders === null"
      class="flex items-center justify-center gap-2 rounded-xl border-2 border-dashed border-line p-6 text-sm text-muted lg:w-80"
    >
      <AppIcon name="lock" class="size-4" /> Vote para ver quem lidera
    </p>
  </section>
</template>
