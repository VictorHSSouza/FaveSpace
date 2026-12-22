<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { initials, largeCover, safeImage } from '@/lib/format';

const props = defineProps<{
  src?: string | null;
  alt: string;
  /** Capa grande: usa a versão maior da imagem, quando a fonte tem. */
  large?: boolean;
}>();
// Da melhor para a pior; cada falha ao carregar passa para a próxima, e no fim ficam as iniciais.
const options = computed(() => {
  const url = safeImage(props.src);
  if (!url) return [];
  return props.large ? [...new Set([largeCover(url), url])] : [url];
});
const failures = ref(0);
watch(options, () => (failures.value = 0));
const url = computed(() => options.value[failures.value]);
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
    @error="failures++"
  />
  <div
    v-else
    role="img"
    :aria-label="alt"
    class="grid place-items-center bg-linear-to-br from-brand-200 to-brand-400 font-bold text-gray-900 select-none dark:from-brand-300/80 dark:to-brand-600/80"
  >
    {{ initials(alt) }}
  </div>
</template>
