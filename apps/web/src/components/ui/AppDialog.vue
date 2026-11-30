<script setup lang="ts">
import { onMounted, onBeforeUnmount, ref, useId } from 'vue';
import { X } from 'lucide-vue-next';
import IconButton from './IconButton.vue';
const props = withDefaults(
  defineProps<{
    title: string;
    busy?: boolean;
    placement?: 'center' | 'left';
    returnFocus?: HTMLElement | null;
  }>(),
  { placement: 'center', busy: false },
);
const emit = defineEmits<{ close: [] }>();
const dialog = ref<HTMLDialogElement>();
const titleId = useId();
let previous: HTMLElement | null = null;
function dismiss() {
  if (!props.busy) emit('close');
}
function backdrop(event: MouseEvent) {
  if (event.target !== dialog.value) return;
  const box = dialog.value.getBoundingClientRect();
  if (
    event.clientX < box.left ||
    event.clientX > box.right ||
    event.clientY < box.top ||
    event.clientY > box.bottom
  )
    dismiss();
}
onMounted(() => {
  previous = props.returnFocus ?? (document.activeElement as HTMLElement | null);
  dialog.value?.showModal();
});
onBeforeUnmount(() => {
  dialog.value?.close();
  if (previous?.isConnected) previous.focus({ preventScroll: true });
});
</script>
<template>
  <dialog
    ref="dialog"
    class="app-dialog border border-line bg-paper p-6 text-ink backdrop:bg-black/50"
    :class="{ 'app-dialog-drawer': placement === 'left' }"
    :aria-labelledby="titleId"
    @cancel.prevent="dismiss"
    @click="backdrop"
  >
    <header class="mb-6 flex items-center justify-between gap-4">
      <h2 :id="titleId" class="text-xl font-semibold">{{ title }}</h2>
      <IconButton label="Fechar" :disabled="busy" @click="dismiss"><X class="size-5" /></IconButton>
    </header>
    <slot />
  </dialog>
</template>
<style scoped>
.app-dialog {
  margin: auto;
  width: min(40rem, calc(100% - 2rem));
  max-height: calc(100dvh - 2rem);
  overflow-y: auto;
  border-radius: 1rem;
}
.app-dialog-drawer {
  margin: 0;
  width: min(20rem, calc(100% - 2rem));
  max-height: 100dvh;
  height: 100dvh;
  border-radius: 0;
}
:global(html:has(dialog[open])) {
  overflow: hidden;
}
</style>
