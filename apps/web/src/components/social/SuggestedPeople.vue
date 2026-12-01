<script setup lang="ts">
import { computed, reactive, ref } from 'vue';
import { profileApi } from '@/api';
import type { Profile, Suggestion } from '@/api/types';
import { useAsync } from '@/composables/useAsync';
import { dismissSuggestion, dismissedSuggestions, suggestionReason } from '@/lib/suggestions';
import IconButton from '@/components/ui/IconButton.vue';
import UserAvatar from '@/components/ui/UserAvatar.vue';
import FollowButton from './FollowButton.vue';

withDefaults(defineProps<{ title?: string }>(), { title: 'Sugestões para você' });

const suggestions = useAsync((signal) => profileApi.suggestions(signal));

// Dispensadas somem (e não voltam neste navegador); seguidas continuam com o novo estado.
const dismissed = ref(dismissedSuggestions());
type FollowState = Pick<Profile, 'viewer_follows' | 'viewer_follow_requested'>;
const changed = reactive(new Map<number, FollowState>());
const people = computed(() =>
  (suggestions.data.value ?? [])
    .filter((person) => !dismissed.value.has(person.id))
    .map((person): Suggestion => ({ ...person, ...changed.get(person.id) })),
);
function dismiss(id: number) {
  dismissSuggestion(id);
  dismissed.value = new Set(dismissed.value).add(id);
}
</script>

<!-- Cartões de "quem seguir", com o motivo da sugestão. Some quando não há ninguém. -->
<template>
  <section
    v-if="suggestions.loading.value || people.length"
    class="flex flex-col gap-4"
    :aria-busy="suggestions.loading.value"
  >
    <h2 class="text-xl font-bold">{{ title }}</h2>
    <ul
      v-if="suggestions.loading.value && !suggestions.data.value"
      class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4"
      aria-hidden="true"
    >
      <li v-for="n in 4" :key="n" class="h-52 animate-pulse rounded-xl bg-hover" />
    </ul>
    <ul v-else class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4">
      <li
        v-for="person in people"
        :key="person.id"
        class="group relative flex flex-col items-center gap-3 card p-4 pt-6 text-center"
      >
        <IconButton
          icon="close"
          :label="`Dispensar sugestão de ${person.name}`"
          class="absolute end-1 top-1 text-muted [&_svg]:size-4"
          @click="dismiss(person.id)"
        />
        <RouterLink
          :to="{ name: 'profile', params: { id: person.id } }"
          class="flex min-w-0 flex-col items-center gap-2 rounded-xl focus-ring"
        >
          <UserAvatar :name="person.name" :src="person.avatar" />
          <span class="w-full min-w-0">
            <span class="block truncate font-semibold text-ink-strong hover:text-accent">
              {{ person.name }}
            </span>
            <span v-if="person.username" class="block truncate text-xs text-muted">
              @{{ person.username }}
            </span>
          </span>
        </RouterLink>
        <p class="line-clamp-2 min-h-8 text-xs text-muted">
          {{ suggestionReason(person.reason) }}
        </p>
        <FollowButton
          :profile="person"
          size="sm"
          class="mt-auto w-full"
          @changed="changed.set(person.id, $event)"
        />
      </li>
    </ul>
  </section>
</template>
