<script setup lang="ts">
import { ref, watch } from 'vue';
import { characterApi } from '@/api';
import type { Character } from '@/api/types';
import { useAsync } from '@/composables/useAsync';
import AppIcon from '@/components/ui/AppIcon.vue';
import CoverImage from '@/components/ui/CoverImage.vue';

withDefaults(defineProps<{ id: string; error?: string; label?: string }>(), {
  label: 'Personagem',
});
/** Personagem escolhido (nome e imagem para mostrar; o formulário usa o `id`). */
const model = defineModel<Pick<Character, 'id' | 'name' | 'name_kanji' | 'image'> | null>({
  required: true,
});

const text = ref('');
const query = ref('');
let timer: ReturnType<typeof setTimeout> | undefined;
watch(text, (value) => {
  clearTimeout(timer);
  timer = setTimeout(() => (query.value = value.trim()), 300);
});
const results = useAsync(
  async (signal) => (query.value ? (await characterApi.catalog(1, query.value, signal)).data : []),
  { watch: [query], immediate: false },
);

function pick(character: Character) {
  model.value = character;
  text.value = '';
  query.value = '';
}
</script>

<!-- Busca no catálogo e escolha de um personagem; depois de escolhido vira um "chip". -->
<template>
  <div class="flex flex-col gap-2">
    <label :for="id" class="text-sm text-muted">{{ label }}</label>
    <div v-if="model" class="flex items-center gap-3 border-b border-line py-2">
      <CoverImage :src="model.image" :alt="model.name" class="h-12 w-8 rounded text-xs" />
      <div class="min-w-0 flex-1">
        <p class="truncate font-semibold text-ink-strong">{{ model.name }}</p>
        <p v-if="model.name_kanji" class="truncate text-xs text-muted">{{ model.name_kanji }}</p>
      </div>
      <button
        type="button"
        class="rounded-md p-1 text-muted focus-ring hover:bg-hover hover:text-ink"
        aria-label="Trocar personagem"
        @click="model = null"
      >
        <AppIcon name="close" class="size-4" />
      </button>
    </div>
    <div v-else class="relative">
      <AppIcon
        name="search"
        class="pointer-events-none absolute inset-y-0 start-0 my-auto size-4 text-muted"
      />
      <input
        :id="id"
        v-model="text"
        type="search"
        class="field-quiet ps-7"
        placeholder="Buscar pelo nome…"
        autocomplete="off"
      />
      <ul
        v-if="query && (results.data.value?.length || !results.loading.value)"
        class="absolute inset-x-0 top-full z-10 mt-1 max-h-72 overflow-y-auto rounded-xl border border-line bg-canvas p-1 shadow-xl"
      >
        <li v-for="character in results.data.value" :key="character.id">
          <button
            type="button"
            class="flex w-full items-center gap-3 rounded-lg px-2 py-1.5 text-start focus-ring hover:bg-hover"
            @click="pick(character)"
          >
            <CoverImage
              :src="character.image"
              :alt="character.name"
              class="h-10 w-7 shrink-0 rounded text-xs"
            />
            <span class="min-w-0 truncate text-sm">{{ character.name }}</span>
          </button>
        </li>
        <li v-if="!results.data.value?.length" class="px-3 py-2 text-sm text-muted">
          Nenhum personagem encontrado.
        </li>
      </ul>
    </div>
    <p v-if="error" class="text-xs text-red-600 dark:text-red-400">{{ error }}</p>
  </div>
</template>
