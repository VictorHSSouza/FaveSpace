<script setup lang="ts">
import { ref, watch } from 'vue';
import { safeUrl } from '../../lib/format';
const props = defineProps<{ name: string; src?: string | null }>();
const failed = ref(false);
watch(
  () => props.src,
  () => {
    failed.value = false;
  },
);
</script>
<template>
  <span class="avatar"
    ><img v-if="safeUrl(src) && !failed" :src="safeUrl(src)" alt="" @error="failed = true" /><span
      v-else
      >{{ name.slice(0, 1).toUpperCase() }}</span
    ></span
  >
</template>
