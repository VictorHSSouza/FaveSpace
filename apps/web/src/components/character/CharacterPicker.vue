<script setup lang="ts">
import { ref, watch } from 'vue';
import { characterApi } from '@/api';
import type { Character } from '@/api/types';
import { useAsync } from '@/composables/useAsync';
import { originTitle } from '@/lib/format';
import AppIcon from '@/components/ui/AppIcon.vue';
import CoverImage from '@/components/ui/CoverImage.vue';

const props = withDefaults(
  defineProps<{
    id: string;
    error?: string;
    label?: string;
    /** Só para leitores de tela (quando o contexto já diz o que é). */
    hideLabel?: boolean;
    /** `boxed`: campo com borda e escolhido em cartão, para formulários de destaque (votar). */
    variant?: 'quiet' | 'boxed';
  }>(),
  { label: 'Personagem', variant: 'quiet' },
);
/** Personagem escolhido (nome e imagem para mostrar; o formulário usa o `id`). */
const model = defineModel<
  | (Pick<Character, 'id' | 'name' | 'name_kanji' | 'image'> &
      Partial<Pick<Character, 'origin_title' | 'origin_title_english'>>)
  | null
>({
  required: true,
});
const boxed = props.variant === 'boxed';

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
    <label :for="id" class="text-sm text-muted" :class="hideLabel && 'sr-only'">{{ label }}</label>
    <div
      v-if="model"
      class="flex items-center gap-3"
      :class="boxed ? 'rounded-lg border-2 border-line bg-canvas p-2' : 'border-b border-line py-2'"
    >
      <CoverImage
        :src="model.image"
        :alt="model.name"
        class="shrink-0 rounded text-xs"
        :class="boxed ? 'h-14 w-10' : 'h-12 w-8'"
      />
      <div class="min-w-0 flex-1">
        <p class="line-clamp-2 font-semibold text-ink-strong">{{ model.name }}</p>
        <p v-if="boxed && originTitle(model)" class="truncate text-xs text-muted">
          {{ originTitle(model) }}
        </p>
        <p v-else-if="model.name_kanji" class="truncate text-xs text-muted">
          {{ model.name_kanji }}
        </p>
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
        class="pointer-events-none absolute inset-y-0 my-auto size-4 text-muted"
        :class="boxed ? 'start-3' : 'start-0'"
      />
      <input
        :id="id"
        v-model="text"
        type="search"
        :class="
          boxed
            ? 'h-11 w-full rounded-lg border-2 border-line bg-canvas ps-9 pe-3 text-sm focus-ring placeholder:text-muted'
            : 'field-quiet ps-7'
        "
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
            <span class="flex min-w-0 flex-col">
              <span class="truncate text-sm">{{ character.name }}</span>
              <span
                v-if="character.matched_nickname || originTitle(character)"
                class="truncate text-xs text-muted"
              >
                <span v-if="character.matched_nickname" class="font-semibold text-accent">
                  conhecido como {{ character.matched_nickname }}
                </span>
                <template v-if="character.matched_nickname && originTitle(character)"> · </template>
                {{ originTitle(character) }}
              </span>
            </span>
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
