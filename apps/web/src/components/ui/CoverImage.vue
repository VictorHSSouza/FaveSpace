<script setup lang="ts">
import { ref, watch } from 'vue';
import { Image } from 'lucide-vue-next';
import { safeUrl } from '../../lib/format';
const props = defineProps<{ src?: string | null; title: string }>();
const failed = ref(false);
watch(
  () => props.src,
  () => {
    failed.value = false;
  },
);
</script>
<template>
  <span class="cover"
    ><img
      v-if="safeUrl(src) && !failed"
      :src="safeUrl(src)"
      :alt="`Capa de ${title}`"
      loading="lazy"
      @error="failed = true" /><Image v-else :aria-label="`Capa indisponível: ${title}`"
  /></span>
</template>
