<script setup lang="ts">
import AppDialog from './AppDialog.vue';
defineProps<{ title: string; busy?: boolean; returnFocus?: HTMLElement | null }>();
defineEmits<{ close: [] }>();
</script>
<template>
  <AppDialog :title="title" :busy="busy" :return-focus="returnFocus" @close="$emit('close')"
    ><slot
  /></AppDialog>
</template>
