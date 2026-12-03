<script setup lang="ts">
import { computed } from 'vue';
import { RouterLink, type RouteLocationRaw } from 'vue-router';
import AppIcon from './AppIcon.vue';
import type { IconName } from './icons';

const props = withDefaults(
  defineProps<{
    variant?: 'primary' | 'outline' | 'ghost' | 'danger';
    size?: 'sm' | 'md';
    to?: RouteLocationRaw;
    icon?: IconName;
    type?: 'button' | 'submit';
    loading?: boolean;
    disabled?: boolean;
  }>(),
  { variant: 'primary', size: 'md', type: 'button' },
);

const variants = {
  primary: 'border-gray-800 bg-brand text-black hover:bg-lime-200',
  outline: 'border-gray-800 dark:border-slate-700 hover:bg-hover',
  ghost: 'border-transparent text-muted hover:bg-hover hover:text-ink',
  danger: 'border-red-500/40 text-red-600 dark:text-red-400 hover:bg-red-500/10',
};
const sizes = { sm: 'gap-2 px-3 py-1.5 text-xs', md: 'gap-2.5 px-3.5 py-2 text-sm lg:text-base' };

const classes = computed(() => [
  'inline-flex items-center justify-center rounded-lg border font-medium transition duration-150 focus-ring disabled:opacity-60',
  variants[props.variant],
  sizes[props.size],
]);
</script>

<template>
  <RouterLink v-if="to" :to="to" :class="classes">
    <AppIcon v-if="icon" :name="icon" class="size-4 lg:size-5" />
    <slot />
  </RouterLink>
  <button v-else :type="type" :class="classes" :disabled="disabled || loading" :aria-busy="loading">
    <span
      v-if="loading"
      class="size-4 animate-spin rounded-full border-2 border-current border-t-transparent"
      aria-hidden="true"
    />
    <AppIcon v-else-if="icon" :name="icon" class="size-4 lg:size-5" />
    <slot />
  </button>
</template>
