<script setup lang="ts">
import { onMounted, ref, watch } from 'vue';
import IconButton from './IconButton.vue';

const props = defineProps<{
  open: boolean;
  title: string;
  eyebrow?: string;
  /** Largura de página (para grades), com o conteúdo rolando entre cabeçalho e rodapé. */
  wide?: boolean;
  /** Esc e clique fora não fecham: a saída fica nos botões do próprio conteúdo. */
  persistent?: boolean;
}>();
const emit = defineEmits<{ close: [] }>();
const dialog = ref<HTMLDialogElement>();
const body = ref<HTMLElement>();

/** <dialog> nativo: foco preso, Esc para fechar e backdrop acessível. */
function sync(open: boolean) {
  if (open && !dialog.value?.open) dialog.value?.showModal();
  else if (!open) dialog.value?.close();
}
watch(() => props.open, sync, { flush: 'post' });
onMounted(() => sync(props.open));

function cancel(event: Event) {
  if (props.persistent) event.preventDefault();
}
/** O navegador fecha assim mesmo no segundo Esc seguido: a janela obrigatória abre de novo. */
function closed() {
  if (props.persistent && props.open) sync(true);
  else emit('close');
}
function backdrop() {
  if (!props.persistent) emit('close');
}

defineExpose({ scrollToTop: () => body.value?.scrollTo({ top: 0 }) });
</script>

<template>
  <dialog
    ref="dialog"
    class="m-auto rounded-2xl border-2 border-line bg-canvas p-0 text-ink shadow-2xl backdrop:bg-black/60 backdrop:backdrop-blur-sm open:animate-fade-in"
    :class="
      wide
        ? 'h-[calc(100dvh-2rem)] w-[min(100%-2rem,80rem)] open:flex open:flex-col'
        : 'w-[min(100%-2rem,36rem)]'
    "
    :aria-label="title"
    @cancel="cancel"
    @close="closed"
    @click.self="backdrop"
  >
    <div class="flex flex-col gap-6 p-6" :class="wide && 'min-h-0 flex-1 md:p-8'">
      <header class="flex items-center justify-between gap-4">
        <div class="min-w-0">
          <p v-if="eyebrow" class="text-xs text-muted">{{ eyebrow }}</p>
          <h2
            class="text-xl font-bold text-balance break-words text-ink-strong"
            :class="wide && 'md:text-2xl'"
          >
            {{ title }}
          </h2>
        </div>
        <slot name="actions">
          <IconButton icon="close" label="Fechar" class="-me-2" @click="emit('close')" />
        </slot>
      </header>
      <div v-if="wide" ref="body" class="-mx-2 min-h-0 flex-1 overflow-y-auto px-2 py-1">
        <slot />
      </div>
      <slot v-else />
      <footer v-if="$slots.footer" class="border-t border-line pt-4">
        <slot name="footer" />
      </footer>
    </div>
  </dialog>
</template>
