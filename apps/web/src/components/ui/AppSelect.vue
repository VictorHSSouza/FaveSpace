<script setup lang="ts">
import { fieldControl } from './control';
const model = defineModel<string | number | null>();
</script>
<template>
  <select v-model="model" :class="fieldControl">
    <slot />
  </select>
</template>
