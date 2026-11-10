<script setup lang="ts">
import { ref, watch, onMounted, useId } from 'vue';
const props = withDefaults(
  defineProps<{ open: boolean; title: string; busy?: boolean; actions?: boolean }>(),
  { actions: true },
);
const emit = defineEmits<{ close: []; confirm: [] }>();
const titleId = useId();
const dialog = ref<HTMLDialogElement>();
function sync() {
  if (props.open && !dialog.value?.open) dialog.value?.showModal();
  else if (!props.open) dialog.value?.close();
}
watch(() => props.open, sync);
onMounted(sync);
</script>
<template>
  <dialog ref="dialog" :aria-labelledby="titleId" @cancel.prevent="!busy && emit('close')">
    <div>
      <h2 :id="titleId">{{ title }}</h2>
      <slot />
      <div v-if="actions !== false" class="actions">
        <button type="button" class="button secondary" :disabled="busy" @click="emit('close')">
          Cancelar</button
        ><button class="button" :disabled="busy" @click="emit('confirm')">
          {{ busy ? 'Aguarde…' : 'Confirmar' }}
        </button>
      </div>
    </div>
  </dialog>
</template>
