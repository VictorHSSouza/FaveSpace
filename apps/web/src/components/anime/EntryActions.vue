<script setup lang="ts">
import { onBeforeUnmount, ref, watch } from 'vue';
import type { RouteLocationRaw } from 'vue-router';
import AppIcon from '@/components/ui/AppIcon.vue';

defineProps<{ to: RouteLocationRaw; title: string; disabled?: boolean }>();
const emit = defineEmits<{ remove: [] }>();

const open = ref(false);
const root = ref<HTMLElement>();
const close = (event: Event) => {
  if (!root.value?.contains(event.target as Node)) open.value = false;
};
const onKey = (event: Event) => {
  if ((event as KeyboardEvent).key === 'Escape') open.value = false;
};
watch(open, (value) => {
  const method = value ? 'addEventListener' : 'removeEventListener';
  document[method]('click', close);
  document[method]('keydown', onKey);
});
onBeforeUnmount(() => {
  document.removeEventListener('click', close);
  document.removeEventListener('keydown', onKey);
});
</script>

<!-- Botão "…" do protótipo. z-20 o mantém acima do link que cobre o item. -->
<template>
  <div ref="root" class="relative z-20 shrink-0">
    <button
      type="button"
      :aria-label="`Opções de ${title}`"
      title="Opções"
      aria-haspopup="menu"
      :aria-expanded="open"
      class="rounded-md p-2 text-muted focus-ring transition-colors hover:bg-gray-200 dark:hover:bg-slate-800"
      @click="open = !open"
    >
      <AppIcon name="dots" class="size-5" />
    </button>
    <div
      v-if="open"
      role="menu"
      class="absolute end-0 top-full z-30 mt-1 flex w-52 animate-fade-in flex-col overflow-hidden rounded-lg border border-line bg-canvas py-1 text-sm shadow-xl"
    >
      <RouterLink :to="to" role="menuitem" class="px-4 py-2 hover:bg-hover"
        >Ver detalhes</RouterLink
      >
      <button
        type="button"
        role="menuitem"
        class="px-4 py-2 text-start text-red-600 hover:bg-red-500/10 disabled:opacity-50 dark:text-red-400"
        :disabled="disabled"
        @click="((open = false), emit('remove'))"
      >
        Remover da biblioteca
      </button>
    </div>
  </div>
</template>
