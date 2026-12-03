<script setup lang="ts">
import { computed, ref } from 'vue';
import { initials, safeImage } from '@/lib/format';

const props = defineProps<{ src?: string | null; alt: string }>();
const failed = ref(false);
const url = computed(() => (failed.value ? undefined : safeImage(props.src)));
</script>

<!-- Imagem com fallback de iniciais quando não há capa ou o carregamento falha. -->
<template>
  <img
    v-if="url"
    :src="url"
    :alt="alt"
    loading="lazy"
    decoding="async"
    class="object-cover"
    @error="failed = true"
  />
  <div
    v-else
    role="img"
    :aria-label="alt"
    class="grid place-items-center bg-linear-to-br from-lime-200 to-lime-400 font-bold text-gray-900 select-none dark:from-lime-300/80 dark:to-lime-600/80"
  >
    {{ initials(alt) }}
  </div>
</template>
