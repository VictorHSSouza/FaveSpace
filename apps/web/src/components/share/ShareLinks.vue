<script setup lang="ts">
import { useId } from 'vue';
import { useToast } from '@/composables/useToast';
import { errorMessage } from '@/lib/http';
import BaseButton from '@/components/ui/BaseButton.vue';

const props = withDefaults(
  defineProps<{
    url: string;
    /** Vai junto com o link para o outro aplicativo. */
    text: string;
    label?: string;
  }>(),
  { label: 'Link' },
);
const toast = useToast();
const inputId = useId();

async function copy() {
  try {
    await navigator.clipboard.writeText(props.url);
    toast.success('Link copiado.');
  } catch {
    toast.error('Não deu para copiar. Selecione o link e copie à mão.');
  }
}

// O menu do próprio aparelho, com todos os aplicativos instalados (nem todo navegador tem).
const hasSystemShare = typeof navigator !== 'undefined' && !!navigator.share;
async function systemShare() {
  try {
    await navigator.share({ title: props.text, text: props.text, url: props.url });
  } catch (reason) {
    if ((reason as DOMException).name !== 'AbortError') toast.error(errorMessage(reason));
  }
}
</script>

<!-- Levar um link para fora do site: copiar ou abrir o menu de compartilhar do aparelho. -->
<template>
  <div class="flex flex-col gap-3">
    <div class="flex flex-col gap-2">
      <label :for="inputId" class="text-sm font-semibold">{{ label }}</label>
      <div class="flex gap-2">
        <input
          :id="inputId"
          :value="url"
          readonly
          class="min-w-0 flex-1 rounded-lg border border-line bg-hover px-3 py-2 text-sm focus-ring"
          @focus="($event.target as HTMLInputElement).select()"
        />
        <BaseButton size="sm" variant="outline" @click="copy">Copiar link</BaseButton>
      </div>
    </div>
    <BaseButton v-if="hasSystemShare" icon="share" variant="outline" @click="systemShare">
      Compartilhar em outro app
    </BaseButton>
  </div>
</template>
