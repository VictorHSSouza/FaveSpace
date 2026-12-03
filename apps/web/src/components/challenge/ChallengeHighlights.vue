<script setup lang="ts">
import { computed, ref } from 'vue';
import { challengeApi } from '@/api';
import { useAsync } from '@/composables/useAsync';
import { groupName, groupOrigin } from '@/lib/challenges';
import BaseButton from '@/components/ui/BaseButton.vue';
import CoverImage from '@/components/ui/CoverImage.vue';
import SectionHeader from '@/components/ui/SectionHeader.vue';

const props = defineProps<{ userId: number; isMe: boolean; name: string }>();

const entries = useAsync((signal) => challengeApi.userEntries(props.userId, signal), {
  watch: [() => props.userId],
});
// O 1º lugar de cada desafio: "Mais forte → Goku".
const items = computed(() =>
  (entries.data.value?.data ?? [])
    .filter((entry) => entry.challenge && entry.picks[0])
    .map((entry) => ({ entry, challenge: entry.challenge!, first: entry.picks[0]! })),
);
const expanded = ref(false);
const visible = computed(() => (expanded.value ? items.value : items.value.slice(0, 8)));
</script>

<!-- "Minhas representações": o 1º lugar de cada desafio em que a pessoa votou. -->
<template>
  <section v-if="items.length || (isMe && entries.data.value)" class="flex flex-col gap-6">
    <SectionHeader
      :title="isMe ? 'Minhas representações' : `Representações de ${name.split(' ')[0]}`"
      to="/desafios"
      link-label="Ver desafios"
    />
    <p v-if="!items.length" class="text-muted">
      Você ainda não votou em nenhum desafio.
      <RouterLink to="/desafios" class="font-semibold text-accent hover:underline">
        Monte seu primeiro Top.
      </RouterLink>
    </p>
    <ul v-else class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4">
      <li v-for="{ entry, challenge, first } in visible" :key="entry.id">
        <RouterLink
          :to="{ name: 'challenge', params: { slug: challenge.slug } }"
          class="group flex h-full lift flex-col gap-3 card p-3 focus-ring"
        >
          <p class="truncate text-xs font-bold tracking-widest text-accent uppercase">
            {{ challenge.title }}
          </p>
          <div class="flex gap-1.5">
            <CoverImage
              v-for="character in first.characters"
              :key="character.id"
              :src="character.image"
              :alt="character.name"
              class="aspect-2/3 min-w-0 flex-1 rounded-md text-xs"
            />
          </div>
          <div class="min-w-0">
            <p class="line-clamp-2 leading-snug font-semibold group-hover:text-accent">
              {{ groupName(first.characters) }}
            </p>
            <p class="truncate text-xs text-muted">{{ groupOrigin(first.characters) }}</p>
          </div>
        </RouterLink>
      </li>
    </ul>
    <BaseButton
      v-if="items.length > 8"
      variant="ghost"
      size="sm"
      class="self-start"
      @click="expanded = !expanded"
    >
      {{ expanded ? 'Mostrar menos' : `Ver todas (${items.length})` }}
    </BaseButton>
  </section>
</template>
