<script setup lang="ts">
import type { RouteLocationRaw } from 'vue-router';

defineProps<{ title: string; to?: RouteLocationRaw; linkLabel?: string }>();
</script>

<template>
  <div class="flex items-end justify-between gap-4">
    <h2 class="text-xl font-bold text-ink-strong md:text-2xl xl:text-3xl 2xl:text-5xl">
      {{ title }}
    </h2>
    <slot name="action">
      <RouterLink
        v-if="to"
        :to="to"
        class="tap shrink-0 text-xs text-muted transition-colors hover:text-accent md:text-sm"
      >
        {{ linkLabel ?? 'Ver mais' }} →
      </RouterLink>
    </slot>
  </div>
</template>
