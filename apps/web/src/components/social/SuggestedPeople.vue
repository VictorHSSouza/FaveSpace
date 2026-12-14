<script setup lang="ts">
import { computed, reactive, ref } from 'vue';
import { profileApi } from '@/api';
import type { Profile, Suggestion } from '@/api/types';
import { useAsync } from '@/composables/useAsync';
import { dismissSuggestion, dismissedSuggestions, suggestionReason } from '@/lib/suggestions';
import IconButton from '@/components/ui/IconButton.vue';
import { plural, workTitle } from '@/lib/format';
import CoverImage from '@/components/ui/CoverImage.vue';
import FollowButton from './FollowButton.vue';
import UserRow from './UserRow.vue';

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

<!-- Lista de "quem seguir", com o motivo da sugestão. Some quando não há ninguém. -->
<template>
  <section
    v-if="suggestions.loading.value || people.length"
    class="flex flex-col gap-2"
    :aria-busy="suggestions.loading.value"
  >
    <h2 class="text-xl font-bold">{{ title }}</h2>
    <ul v-if="suggestions.loading.value && !suggestions.data.value" aria-hidden="true">
      <li v-for="n in 4" :key="n" class="flex items-center gap-4 border-b border-line py-4">
        <span class="size-16 shrink-0 animate-pulse rounded-full bg-hover" />
        <span class="h-10 flex-1 animate-pulse rounded-lg bg-hover" />
      </li>
    </ul>
    <ul v-else class="flex flex-col">
      <UserRow
        v-for="person in people"
        :key="person.id"
        :person="person"
        :meta="suggestionReason(person.reason)"
        avatar-size="card"
      >
        <template #details>
          <span
            v-if="person.compatibility?.common_count"
            class="mt-1 w-fit rounded-full bg-brand/15 px-2.5 py-0.5 text-xs font-semibold text-ink-strong tabular-nums"
          >
            <template v-if="person.compatibility.percent !== null">
              {{ person.compatibility.percent }}% compatíveis ·
            </template>
            {{ plural(person.compatibility.common_count, 'anime', 'animes') }} em comum
          </span>
        </template>
        <!-- Capas das entradas mais bem avaliadas que eu posso ver (perfil fechado: nenhuma). -->
        <template #aside>
          <ul
            v-if="person.favorites?.length"
            class="hidden shrink-0 gap-1.5 sm:flex"
            aria-label="Favoritos"
          >
            <li
              v-for="favorite in person.favorites"
              :key="favorite.id"
              class="aspect-[2/3] w-11 overflow-hidden rounded-md"
              :title="workTitle(favorite)"
            >
              <RouterLink
                :to="{ name: 'anime', params: { id: favorite.id } }"
                class="block size-full focus-ring"
              >
                <CoverImage :src="favorite.image" :alt="workTitle(favorite)" />
              </RouterLink>
            </li>
          </ul>
        </template>
        <FollowButton :profile="person" size="sm" @changed="changed.set(person.id, $event)" />
        <IconButton
          icon="close"
          :label="`Dispensar sugestão de ${person.name}`"
          class="text-muted [&_svg]:size-4"
          @click="dismiss(person.id)"
        />
      </UserRow>
    </ul>
  </section>
</template>
