<script setup lang="ts">
import { RouterLink } from 'vue-router';
import { navigationLinks } from './navigation';
const available = (path: string) => ['/inicio', '/minha-lista'].includes(path);
defineProps<{ compact?: boolean }>();
defineEmits<{ navigate: [] }>();
</script>
<template>
  <nav aria-label="Principal" class="flex w-full flex-col gap-1.5">
    <component
      :is="available(link.to) ? RouterLink : 'button'"
      v-for="link in navigationLinks"
      :key="link.to"
      :to="available(link.to) ? link.to : undefined"
      :type="available(link.to) ? undefined : 'button'"
      :aria-disabled="available(link.to) ? undefined : true"
      :aria-label="available(link.to) ? link.text : link.text + ' (indisponível)'"
      :title="available(link.to) ? link.text : link.text + ' (indisponível)'"
      class="flex min-h-12 items-center rounded-lg px-3 text-base text-ink transition-colors hover:bg-selected focus-visible:outline-accent [&.router-link-active]:bg-selected [&.router-link-active]:font-semibold [&.router-link-active_svg]:text-accent"
      :class="[
        compact ? 'justify-center' : 'gap-4',
        !available(link.to) && 'cursor-default opacity-50',
      ]"
      @click="available(link.to) && $emit('navigate')"
    >
      <component :is="link.icon" class="size-6 shrink-0" :stroke-width="1.5" />
      <span :class="{ 'sr-only': compact || !available(link.to) }">{{ link.text }}</span>
    </component>
  </nav>
</template>
