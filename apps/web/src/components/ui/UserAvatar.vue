<script setup lang="ts">
import { computed, ref } from 'vue';
import { initials, safeImage } from '@/lib/format';

const props = withDefaults(
  defineProps<{ name: string; src?: string | null; size?: 'sm' | 'md' | 'card' | 'lg' }>(),
  { size: 'md' },
);
const failed = ref(false);
const url = computed(() => (failed.value ? undefined : safeImage(props.src)));
const sizes = {
  sm: 'size-9 text-sm',
  md: 'size-12 text-base',
  card: 'size-16 text-xl',
  lg: 'size-28 text-4xl md:size-36',
};
</script>

<!-- Avatar do usuário: foto, ou a inicial sobre o verde da marca. -->
<template>
  <img
    v-if="url"
    :src="url"
    :alt="name"
    class="shrink-0 rounded-3xl border-2 border-gray-900 object-cover"
    :class="sizes[size]"
    @error="failed = true"
  />
  <span
    v-else
    role="img"
    :aria-label="name"
    class="grid shrink-0 place-items-center rounded-3xl border-2 border-gray-900 bg-social font-bold text-on-social select-none"
    :class="sizes[size]"
  >
    {{ initials(name).charAt(0) }}
  </span>
</template>
