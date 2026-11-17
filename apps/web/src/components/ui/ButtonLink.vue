<script setup lang="ts">
import { RouterLink, type RouteLocationRaw } from 'vue-router';
import {
  buttonBase,
  buttonSizes,
  buttonVariants,
  type ButtonVariant,
  type ControlSize,
} from './control';
withDefaults(defineProps<{ to: RouteLocationRaw; variant?: ButtonVariant; size?: ControlSize }>(), {
  variant: 'default',
  size: 'md',
});
</script>
<template>
  <RouterLink :to="to" :class="[buttonBase, buttonVariants[variant], buttonSizes[size]]"
    ><slot
  /></RouterLink>
</template>
