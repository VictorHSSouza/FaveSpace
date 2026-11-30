<script setup lang="ts">
import { navigationLinks } from './navigation';
defineProps<{ compact?: boolean }>();
defineEmits<{ navigate: [] }>();
</script>
<template>
  <nav aria-label="Principal" class="flex w-full flex-col gap-1.5">
    <RouterLink
      v-for="link in navigationLinks"
      :key="link.to"
      :to="link.to"
      :aria-label="link.text"
      :title="compact ? link.text : undefined"
      class="flex min-h-12 items-center rounded-lg px-3 text-base text-ink transition-colors hover:bg-selected focus-visible:outline-accent [&.router-link-active]:bg-selected [&.router-link-active]:font-semibold [&.router-link-active_svg]:text-accent"
      :class="compact ? 'justify-center' : 'gap-4'"
      @click="$emit('navigate')"
    >
      <component :is="link.icon" class="size-6 shrink-0" :stroke-width="1.5" />
      <span :class="{ 'sr-only': compact }">{{ link.text }}</span>
    </RouterLink>
  </nav>
</template>
