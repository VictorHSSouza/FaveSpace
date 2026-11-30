<script setup lang="ts">
import { computed } from 'vue';
import { fields, message } from '../../lib/http';
const props = defineProps<{ error?: unknown; field?: string }>();
const validation = computed(() => fields(props.error));
</script>
<template>
  <span v-if="error && field && validation[field]" class="text-sm text-danger" role="alert">{{
    validation[field]?.[0]
  }}</span>
  <div
    v-else-if="error && !field"
    class="rounded-lg border border-danger/20 bg-danger/5 p-4 text-sm text-danger"
    role="alert"
  >
    {{ message(error) }}
    <p v-for="(errors, key) in validation" :key="key">{{ errors[0] }}</p>
  </div>
</template>
