<script setup lang="ts">
import lime from '@/assets/mascots/lime.webp';
import violet from '@/assets/mascots/violet.webp';

export type Mascot = 'lime' | 'violet';
defineProps<{ name: Mascot }>();
const art: Record<Mascot, string> = { lime, violet };
</script>

<!--
  Lime (ação: desafios, conquistas) ou Violet (companhia: boas-vindas, listas vazias).
  Decorativo. Quem usa define o tamanho.
-->
<template>
  <img
    :src="art[name]"
    alt=""
    width="384"
    height="384"
    draggable="false"
    class="pointer-events-none shrink-0 select-none"
  />
</template>
