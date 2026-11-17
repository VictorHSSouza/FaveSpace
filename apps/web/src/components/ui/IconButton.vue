<script setup lang="ts">
import AppButton from './AppButton.vue';
withDefaults(defineProps<{ label: string; loading?: boolean; disabled?: boolean }>(), {
  loading: false,
  disabled: false,
});
</script>
<template>
  <AppButton
    type="button"
    variant="ghost"
    class="icon-button size-9 shrink-0 rounded-full p-2"
    :aria-label="label"
    :loading="loading"
    :disabled="disabled"
    ><slot
  /></AppButton>
</template>
