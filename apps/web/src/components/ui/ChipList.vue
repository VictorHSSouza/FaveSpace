<script setup lang="ts">
defineProps<{ items: string[] }>();
</script>

<template>
  <ul v-if="items.length" class="flex flex-wrap gap-2">
    <li v-for="item in items" :key="item" class="rounded-full border border-line px-3 py-1 text-xs">
      {{ item }}
    </li>
  </ul>
</template>
