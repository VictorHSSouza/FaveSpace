<script setup lang="ts">
import { ref, watch } from 'vue';
import { catalogApi } from '@/api';
import type { Franchise } from '@/api/types';
import { useAsync } from '@/composables/useAsync';
import { workTitle } from '@/lib/format';
import AppIcon from '@/components/ui/AppIcon.vue';
import CoverImage from '@/components/ui/CoverImage.vue';

withDefaults(defineProps<{ id: string; label?: string }>(), { label: 'Anime' });
/** Escolher um anime do catálogo: emite a franquia escolhida e limpa a busca. */
const emit = defineEmits<{ pick: [franchise: Franchise] }>();

const text = ref('');
const query = ref('');
let timer: ReturnType<typeof setTimeout> | undefined;
watch(text, (value) => {
  clearTimeout(timer);
  timer = setTimeout(() => (query.value = value.trim()), 300);
});
const results = useAsync(
  async (signal) => (query.value ? (await catalogApi.franchises(1, query.value, signal)).data : []),
  { watch: [query], immediate: false },
);
function pick(franchise: Franchise) {
  emit('pick', franchise);
  text.value = '';
  query.value = '';
}
</script>

<!-- Busca de animes no catálogo (mesmo jeito do seletor de personagens). -->
<template>
  <div class="relative flex flex-col gap-2">
    <label :for="id" class="text-sm text-muted">{{ label }}</label>
    <div class="relative">
      <AppIcon
        name="search"
        class="pointer-events-none absolute inset-y-0 start-0 my-auto size-4 text-muted"
      />
      <input
        :id="id"
        v-model="text"
        type="search"
        class="field-quiet ps-7"
        placeholder="Buscar anime pelo nome…"
        autocomplete="off"
      />
    </div>
    <ul
      v-if="query && (results.data.value?.length || !results.loading.value)"
      class="absolute inset-x-0 top-full z-10 mt-1 max-h-72 overflow-y-auto rounded-xl border border-line bg-canvas p-1 shadow-xl"
    >
      <li v-for="franchise in results.data.value" :key="franchise.id">
        <button
          type="button"
          class="flex w-full items-center gap-3 rounded-lg px-2 py-1.5 text-start focus-ring hover:bg-hover"
          @click="pick(franchise)"
        >
          <CoverImage
            :src="franchise.image"
            :alt="workTitle(franchise)"
            class="h-10 w-7 shrink-0 rounded text-xs"
          />
          <span class="min-w-0 truncate text-sm">{{ workTitle(franchise) }}</span>
        </button>
      </li>
      <li v-if="!results.data.value?.length" class="px-3 py-2 text-sm text-muted">
        Nenhum anime encontrado.
      </li>
    </ul>
  </div>
</template>
