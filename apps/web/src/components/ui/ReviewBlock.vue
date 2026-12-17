<script setup lang="ts">
import SpoilerGuard from './SpoilerGuard.vue';

/** `spoiler`/`franchiseId`/`ownerId`: quando o texto fica atrás de um aviso (ver SpoilerGuard). */
defineProps<{
  text: string;
  meta?: string;
  quiet?: boolean;
  spoiler?: boolean;
  ownerId?: number | null;
  franchiseId?: number | null;
}>();
const revealed = defineModel<boolean>('revealed', { default: false });
</script>

<!-- Texto de resenha com o filete verde ao lado; `quiet` para versões antigas e trechos. -->
<template>
  <article class="flex flex-col gap-3">
    <header
      v-if="meta || $slots.actions"
      class="flex flex-wrap items-baseline justify-between gap-3 text-sm text-muted"
    >
      <p>{{ meta }}</p>
      <slot name="actions" />
    </header>
    <SpoilerGuard
      v-model:revealed="revealed"
      :spoiler="spoiler"
      :owner-id="ownerId"
      :franchise-id="franchiseId"
      class="border-s-2 border-line ps-5"
    >
      <p
        class="border-s-2 ps-5 leading-relaxed whitespace-pre-line"
        :class="
          quiet
            ? 'border-line text-slate-600 dark:text-gray-400'
            : 'border-brand-strong font-serif text-lg text-ink-strong'
        "
      >
        <slot>{{ text }}</slot>
      </p>
    </SpoilerGuard>
  </article>
</template>
