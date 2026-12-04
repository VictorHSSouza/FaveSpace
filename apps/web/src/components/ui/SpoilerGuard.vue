<script setup lang="ts">
import { computed, ref } from 'vue';
import { useSession } from '@/composables/useSession';
import { hidesSpoiler } from '@/lib/spoiler';

/** `ownerId`: quem escreveu o texto, que sempre vê o próprio texto sem o aviso. */
const props = defineProps<{ spoiler?: boolean; ownerId?: number | null }>();
const { user } = useSession();
const revealed = ref(false);
const hidden = computed(
  () => !revealed.value && hidesSpoiler(props.spoiler, props.ownerId, user.value),
);
</script>

<!-- Aviso no lugar do texto com spoiler; um clique mostra o conteúdo só nesta tela. -->
<template>
  <button
    v-if="hidden"
    type="button"
    class="self-start rounded-md bg-hover px-3 py-1.5 text-sm text-muted transition-colors hover:text-ink"
    @click="revealed = true"
  >
    Contém spoiler · mostrar
  </button>
  <slot v-else />
</template>
