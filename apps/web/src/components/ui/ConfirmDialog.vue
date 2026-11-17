<script setup lang="ts">
import IconButton from './IconButton.vue';

import { onMounted, onBeforeUnmount, ref, useId } from 'vue';
defineProps<{ title: string; busy?: boolean }>();
const emit = defineEmits<{ close: [] }>();
const dialog = ref<HTMLDialogElement>();
const titleId = useId();
let previous: HTMLElement | null = null;
onMounted(() => {
  previous = document.activeElement as HTMLElement | null;
  dialog.value?.showModal();
});
onBeforeUnmount(() => {
  dialog.value?.close();
  if (previous?.isConnected) previous.focus();
});
</script>
<template>
  <dialog ref="dialog" :aria-labelledby="titleId" @cancel.prevent="!busy && emit('close')">
    <header class="dialog-heading">
      <h2 :id="titleId">{{ title }}</h2>
      <IconButton :disabled="busy" label="Fechar" @click="emit('close')"> × </IconButton>
    </header>
    <slot />
  </dialog>
</template>
