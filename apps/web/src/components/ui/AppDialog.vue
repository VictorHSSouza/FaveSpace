<script setup lang="ts">
import { ref, watch } from 'vue';
import IconButton from './IconButton.vue';

const props = defineProps<{ open: boolean; title: string; eyebrow?: string }>();
const emit = defineEmits<{ close: [] }>();
const dialog = ref<HTMLDialogElement>();

/** <dialog> nativo: foco preso, Esc para fechar e backdrop acessível. */
watch(
  () => props.open,
  (open) => {
    if (open) dialog.value?.showModal();
    else dialog.value?.close();
  },
  { flush: 'post' },
);
</script>

<template>
  <dialog
    ref="dialog"
    class="m-auto w-[min(100%-2rem,36rem)] rounded-2xl border-2 border-line bg-canvas p-0 text-ink shadow-2xl backdrop:bg-black/60 backdrop:backdrop-blur-sm open:animate-fade-in"
    :aria-label="title"
    @close="emit('close')"
    @click.self="emit('close')"
  >
    <div class="flex flex-col gap-6 p-6">
      <header class="flex items-center justify-between gap-4">
        <div class="min-w-0">
          <p v-if="eyebrow" class="text-xs text-muted">{{ eyebrow }}</p>
          <h2 class="truncate text-xl font-bold text-ink-strong">{{ title }}</h2>
        </div>
        <IconButton icon="close" label="Fechar" class="-me-2" @click="emit('close')" />
      </header>
      <slot />
    </div>
  </dialog>
</template>
