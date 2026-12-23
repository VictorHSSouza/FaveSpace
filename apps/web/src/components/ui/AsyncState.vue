<script setup lang="ts">
import { computed } from 'vue';
import { useRouter } from 'vue-router';
import { FORBIDDEN, NOT_FOUND } from '@/lib/http';
import BaseButton from './BaseButton.vue';
import MascotImage, { type Mascot } from './MascotImage.vue';

const props = defineProps<{
  loading?: boolean;
  error?: string;
  empty?: boolean;
  emptyText?: string;
  /** Troca a explicação de quando o conteúdo não existe. */
  notFoundText?: string;
  /** Mascote acima do texto de vazio, nas listas principais. */
  mascot?: Mascot;
  /** A página inteira depende deste conteúdo: sem ele, o aviso é o título principal. */
  page?: boolean;
}>();
defineEmits<{ retry: [] }>();

const router = useRouter();
/** Tentar de novo não resolve conteúdo que não existe ou não é visível: explica e leva de volta. */
const missing = computed(() => {
  if (props.error === NOT_FOUND)
    return {
      title: 'Não encontramos este conteúdo',
      text: props.notFoundText ?? 'Ele pode ter sido apagado, ou o link está incompleto.',
    };
  if (props.error === FORBIDDEN)
    return {
      title: 'Você não tem acesso a este conteúdo',
      text: 'Ele não está visível para a sua conta.',
    };
  return null;
});
const canGoBack = !!window.history.state?.back;
</script>

<!-- Estados padronizados de carregamento, erro, conteúdo que não existe e vazio. -->
<template>
  <div
    v-if="missing"
    class="flex max-w-3xl flex-col items-start gap-3 rounded-xl border border-dashed border-line p-8"
    role="status"
  >
    <component :is="page ? 'h1' : 'h2'" class="text-xl font-bold text-ink-strong">
      {{ missing.title }}
    </component>
    <p class="text-sm text-muted">{{ missing.text }}</p>
    <BaseButton v-if="canGoBack" size="sm" @click="router.back()">← Voltar</BaseButton>
    <BaseButton v-else size="sm" to="/">Ir para o início</BaseButton>
  </div>
  <div
    v-else-if="error"
    class="flex flex-col items-start gap-3 rounded-xl border border-red-500/30 bg-red-500/5 p-5 text-sm"
    role="alert"
  >
    <p class="text-red-700 dark:text-red-300">{{ error }}</p>
    <BaseButton size="sm" variant="outline" @click="$emit('retry')">Tentar novamente</BaseButton>
  </div>
  <div v-else-if="loading" aria-busy="true" aria-live="polite">
    <slot name="loading">
      <div class="flex items-center gap-3 py-8 text-sm text-muted">
        <span
          class="size-4 animate-spin rounded-full border-2 border-current border-t-transparent"
        />
        Carregando…
      </div>
    </slot>
  </div>
  <div
    v-else-if="empty"
    class="rounded-xl border border-dashed border-line p-8 text-center text-sm text-muted"
  >
    <MascotImage v-if="mascot" :name="mascot" class="mx-auto mb-4 size-28" />
    <slot name="empty">{{ emptyText ?? 'Nada por aqui ainda.' }}</slot>
  </div>
  <slot v-else />
</template>
