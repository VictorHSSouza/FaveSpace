<script setup lang="ts">
import { computed, reactive } from 'vue';
import { catalogApi, challengeApi, profileApi } from '@/api';
import type { PremiereItem, Profile } from '@/api/types';
import { useAsync } from '@/composables/useAsync';
import { plural, premiereDay, workTitle } from '@/lib/format';
import { animeRoute } from '@/lib/library';
import { dismissedSuggestions, suggestionReason } from '@/lib/suggestions';
import AppIcon from '@/components/ui/AppIcon.vue';
import CoverImage from '@/components/ui/CoverImage.vue';
import UserAvatar from '@/components/ui/UserAvatar.vue';
import FollowButton from './FollowButton.vue';

// Coluna do feed no computador: cada bloco some sozinho quando não tem o que mostrar.
// `hidePeople`: o feed vazio já sugere pessoas no meio da página.
const props = defineProps<{ hidePeople?: boolean }>();
const suggestions = useAsync((signal) => profileApi.suggestions(signal));
const challenges = useAsync((signal) => challengeApi.list({ status: 'active' }, signal));
const premieres = useAsync((signal) => catalogApi.premieres(signal));

type FollowState = Pick<Profile, 'viewer_follows' | 'viewer_follow_requested'>;
const changed = reactive(new Map<number, FollowState>());
const dismissed = dismissedSuggestions();
const people = computed(() =>
  (props.hidePeople ? [] : (suggestions.data.value ?? []))
    .filter((person) => !dismissed.has(person.id))
    .slice(0, 3)
    .map((person) => ({ ...person, ...changed.get(person.id) })),
);
const open = computed(() =>
  (challenges.data.value?.data ?? []).filter((challenge) => challenge.is_open).slice(0, 3),
);
const premiereLink = (item: PremiereItem) =>
  item.franchise_id
    ? animeRoute(item.franchise_id)
    : { name: 'explore', query: { q: workTitle(item), aba: 'animes' } };
</script>

<!-- Pessoas para seguir, desafios abertos e estreias da semana, ao lado do feed. -->
<template>
  <div class="flex flex-col gap-8">
    <section v-if="people.length" aria-labelledby="side-people" class="flex flex-col gap-3">
      <h2 id="side-people" class="text-sm font-bold tracking-widest text-accent uppercase">
        Pessoas para seguir
      </h2>
      <ul class="flex flex-col gap-3">
        <li v-for="person in people" :key="person.id" class="flex items-center gap-3">
          <RouterLink
            :to="{ name: 'profile', params: { id: person.id } }"
            class="group flex min-w-0 flex-1 items-center gap-3 rounded-lg focus-ring"
          >
            <UserAvatar :name="person.name" :src="person.avatar" size="sm" />
            <span class="flex min-w-0 flex-col">
              <span class="truncate text-sm font-semibold text-ink-strong group-hover:text-accent">
                {{ person.name }}
              </span>
              <span class="truncate text-xs text-muted">
                {{ suggestionReason(person.reason) || `@${person.username}` }}
              </span>
            </span>
          </RouterLink>
          <FollowButton :profile="person" size="sm" @changed="changed.set(person.id, $event)" />
        </li>
      </ul>
    </section>

    <section v-if="open.length" aria-labelledby="side-challenges" class="flex flex-col gap-3">
      <h2 id="side-challenges" class="text-sm font-bold tracking-widest text-accent uppercase">
        Desafios abertos
      </h2>
      <ul class="flex flex-col">
        <li v-for="challenge in open" :key="challenge.id">
          <RouterLink
            :to="{ name: 'challenge', params: { slug: challenge.slug } }"
            class="group -mx-2 flex items-center gap-3 rounded-lg p-2 focus-ring hover:bg-hover"
          >
            <span
              class="grid size-9 shrink-0 place-items-center rounded-full bg-brand/20 text-accent"
            >
              <AppIcon name="trophy" class="size-4" />
            </span>
            <span class="flex min-w-0 flex-col">
              <span class="truncate text-sm font-semibold text-ink-strong group-hover:text-accent">
                {{ challenge.title }}
              </span>
              <span class="truncate text-xs text-muted">
                {{
                  challenge.viewer_participated
                    ? 'Você votou'
                    : challenge.entries_count
                      ? plural(challenge.entries_count, 'pessoa votou', 'pessoas votaram')
                      : 'Seja a primeira pessoa a votar'
                }}
              </span>
            </span>
          </RouterLink>
        </li>
      </ul>
      <RouterLink
        :to="{ name: 'challenges' }"
        class="self-start text-sm font-semibold text-accent hover:underline"
      >
        Ver todos os desafios
      </RouterLink>
    </section>

    <section
      v-if="premieres.data.value?.items.length"
      aria-labelledby="side-premieres"
      class="flex flex-col gap-3"
    >
      <h2 id="side-premieres" class="text-sm font-bold tracking-widest text-accent uppercase">
        {{ premieres.data.value.mode === 'week' ? 'Estreias da semana' : 'Próximas estreias' }}
      </h2>
      <ul class="flex flex-col">
        <li v-for="item in premieres.data.value.items" :key="item.id">
          <RouterLink
            :to="premiereLink(item)"
            class="group -mx-2 flex items-center gap-3 rounded-lg p-2 focus-ring hover:bg-hover"
          >
            <CoverImage
              :src="item.image"
              :alt="workTitle(item)"
              class="h-12 w-8 shrink-0 rounded-md text-[10px]"
            />
            <span class="flex min-w-0 flex-col">
              <span
                class="line-clamp-2 text-sm font-semibold text-ink-strong group-hover:text-accent"
              >
                {{ workTitle(item) }}
              </span>
              <span class="text-xs text-muted first-letter:uppercase">
                {{ premiereDay(item.start_date) }}
              </span>
            </span>
          </RouterLink>
        </li>
      </ul>
    </section>
  </div>
</template>
