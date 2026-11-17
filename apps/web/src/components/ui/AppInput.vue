<script setup lang="ts">
import { fieldControl } from './control';
const model = defineModel<string | number | null>();
</script>
<template><input v-model="model" :class="fieldControl" /></template>
