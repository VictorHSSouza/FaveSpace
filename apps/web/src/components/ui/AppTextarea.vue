<script setup lang="ts">
import { fieldControl } from './control';
const model = defineModel<string>();
</script>
<template><textarea v-model="model" :class="[fieldControl, 'resize-y']" /></template>
