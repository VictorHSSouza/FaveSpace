<script setup lang="ts">
import { useToast, type ToastTone } from '@/composables/useToast';
import { useMessageDock } from '@/composables/useMessageDock';
import AppIcon from './AppIcon.vue';
import type { IconName } from './icons';

const { toasts, dismiss, pause, resume } = useToast();
// Os avisos não cobrem o atalho de mensagens nem a conversa aberta nele.
const dock = useMessageDock();

const tones: Record<ToastTone, { icon: IconName; class: string }> = {
  success: { icon: 'check', class: 'text-accent' },
  info: { icon: 'sparkles', class: 'text-accent' },
  error: { icon: 'close', class: 'text-red-600 dark:text-red-400' },
};
</script>

<!-- Avisos empilhados: acima dos atalhos no celular, canto inferior direito no desktop. O tempo pausa com mouse/foco. -->
<template>
  <div
    class="pointer-events-none fixed inset-x-0 bottom-0 z-[70] flex flex-col items-center gap-2 p-4 pb-[calc(1rem+var(--bottom-inset))] sm:inset-x-auto sm:end-0 sm:items-end"
    :class="dock.visible.value && (dock.open.value ? 'lg:end-96' : 'lg:bottom-20')"
    aria-live="polite"
    aria-atomic="false"
  >
    <TransitionGroup
      enter-from-class="translate-y-2 opacity-0"
      leave-to-class="opacity-0"
      enter-active-class="transition duration-200 ease-out motion-reduce:transition-none"
      leave-active-class="transition duration-150 ease-in motion-reduce:transition-none"
    >
      <div
        v-for="toast in toasts"
        :key="toast.id"
        :role="toast.tone === 'error' ? 'alert' : 'status'"
        class="pointer-events-auto flex w-full max-w-sm items-center gap-3 rounded-xl border border-line bg-canvas py-3 ps-4 pe-2 text-sm text-ink shadow-xl shadow-black/10 dark:shadow-black/40"
        @mouseenter="pause(toast.id)"
        @mouseleave="resume(toast.id)"
        @focusin="pause(toast.id)"
        @focusout="resume(toast.id)"
      >
        <AppIcon :name="tones[toast.tone].icon" class="size-5" :class="tones[toast.tone].class" />
        <p class="flex-1">{{ toast.message }}</p>
        <button
          v-if="toast.action"
          type="button"
          class="rounded-md px-2 py-1 font-semibold text-accent focus-ring hover:bg-hover"
          @click="(toast.action.run(), dismiss(toast.id))"
        >
          {{ toast.action.label }}
        </button>
        <button
          type="button"
          class="rounded-md p-1 text-muted focus-ring hover:bg-hover hover:text-ink"
          aria-label="Fechar aviso"
          @click="dismiss(toast.id)"
        >
          <AppIcon name="close" class="size-4" />
        </button>
      </div>
    </TransitionGroup>
  </div>
</template>
