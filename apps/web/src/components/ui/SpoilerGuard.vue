<script setup lang="ts">
import { computed, watch } from 'vue';
import { useSession } from '@/composables/useSession';
import { hidesReview, textNotice } from '@/lib/spoiler';

defineOptions({ inheritAttrs: false });
/**
 * `ownerId`: quem escreveu o texto, que sempre vê o próprio texto sem o aviso.
 * `franchiseId`: anime da resenha, para quem escolheu esconder as resenhas dele.
 */
const props = defineProps<{
  spoiler?: boolean;
  ownerId?: number | null;
  franchiseId?: number | null;
}>();
/** Se a pessoa já pediu para ler; quem usa pode abrir junto o que depende do texto. */
const revealed = defineModel<boolean>('revealed', { default: false });
const { user } = useSession();
const notice = computed(() => textNotice(props, user.value));
const hidden = computed(() => hidesReview(props, user.value));
// Escondeu depois de abrir: o aviso volta.
watch(notice, (value) => {
  if (value) revealed.value = false;
});
</script>

<!-- Frase discreta no lugar do texto; um clique mostra o conteúdo só nesta tela. -->
<template>
  <p v-if="notice && !revealed" class="text-sm leading-relaxed text-muted" v-bind="$attrs">
    {{ hidden ? 'Você escondeu as resenhas deste anime.' : 'Contém spoiler.' }}
    <button
      type="button"
      class="relative tap rounded-sm font-semibold whitespace-nowrap text-accent underline-offset-4 focus-ring hover:underline"
      :aria-label="hidden ? 'Ler esta resenha' : 'Mostrar o texto com spoiler'"
      @click="revealed = true"
    >
      {{ hidden ? 'Ler esta' : 'Mostrar' }}
    </button>
  </p>
  <slot v-else />
</template>
