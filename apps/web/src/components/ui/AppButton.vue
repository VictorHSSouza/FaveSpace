<script setup lang="ts">
import {
  buttonBase,
  buttonSizes,
  buttonVariants,
  type ButtonVariant,
  type ControlSize,
} from './control';
withDefaults(
  defineProps<{
    variant?: ButtonVariant;
    size?: ControlSize;
    loading?: boolean;
    disabled?: boolean;
    type?: 'button' | 'submit' | 'reset';
  }>(),
  { variant: 'default', size: 'md', loading: false, disabled: false },
);
</script>
<template>
  <button
    :type="type"
    :class="[buttonBase, buttonVariants[variant], buttonSizes[size]]"
    :disabled="disabled || loading"
    :aria-busy="loading || undefined"
  >
    <slot />
  </button>
</template>
