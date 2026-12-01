<script setup lang="ts">
defineProps<{ label: string; for: string; errors?: string[]; hint?: string }>();
</script>

<template>
  <div class="flex flex-col gap-1.5">
    <label :for="$props.for" class="text-sm font-medium">{{ label }}</label>
    <slot />
    <slot name="after" />
    <p v-if="hint && !errors?.length" class="text-xs text-muted">{{ hint }}</p>
    <p v-for="error in errors" :key="error" class="text-xs text-red-600 dark:text-red-400">
      {{ error }}
    </p>
  </div>
</template>
