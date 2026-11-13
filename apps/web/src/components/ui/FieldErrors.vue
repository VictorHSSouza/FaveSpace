<script setup lang="ts">
import { computed } from 'vue';
import { fields, message } from '../../lib/http';
const props = defineProps<{ error?: unknown; field?: string }>();
const validation = computed(() => fields(props.error));
</script>
<template>
  <span v-if="error && field && validation[field]" class="field-error" role="alert">{{
    validation[field]?.[0]
  }}</span>
  <div v-else-if="error && !field" class="error-banner" role="alert">
    {{ message(error) }}
    <p v-for="(errors, key) in validation" :key="key">{{ errors[0] }}</p>
  </div>
</template>
