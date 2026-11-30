<script setup lang="ts">
import { ref } from 'vue';
import { fieldControl } from './control';
const model = defineModel<string>();
const input = ref<HTMLTextAreaElement>();
defineExpose({ focus: () => input.value?.focus() });
</script>
<template><textarea ref="input" v-model="model" :class="[fieldControl, 'resize-y']" /></template>
