<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { safeUrl } from '../../lib/format';
const props = defineProps<{ name: string; src?: string | null; small?: boolean }>();
const failed = ref(false);
watch(
  () => props.src,
  () => {
    failed.value = false;
  },
);
const initials = computed(() =>
  props.name
    .trim()
    .split(/\s+/)
    .slice(0, 2)
    .map((word) => word[0])
    .join('')
    .toUpperCase(),
);
</script>
<template>
  <span
    :class="[
      'avatar grid shrink-0 place-items-center overflow-hidden rounded-full bg-selected font-semibold text-accent',
      small ? 'size-8 text-xs' : 'size-10 text-sm',
    ]"
    :aria-label="name"
    ><img
      v-if="safeUrl(src) && !failed"
      :src="safeUrl(src)"
      class="size-full object-cover"
      alt=""
      loading="lazy"
      @error="failed = true"
    /><span v-else aria-hidden="true">{{ initials }}</span></span
  >
</template>
