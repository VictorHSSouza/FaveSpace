<script setup lang="ts">
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import AppIcon from '@/components/ui/AppIcon.vue';
import { useKeyboardOpen } from '@/composables/useKeyboardOpen';
import { useMessages } from '@/composables/useMessages';
import { countBadge, isActivePath, shortcutNavigation } from './navigation';

const route = useRoute();
const keyboardOpen = useKeyboardOpen();
// O menu lateral, sempre montado, é quem mantém o número atualizado.
const { total } = useMessages();
const items = computed(() =>
  shortcutNavigation.map((item) => {
    const active = isActivePath(item.to, route.path);
    // Em Mensagens a lista já mostra o que falta ler, e violeta não fica sobre o verde.
    const badge = item.to === '/mensagens' && !active ? countBadge(total.value) : '';
    return { ...item, active, badge };
  }),
);
</script>

<!--
  Atalhos no pé da tela, abaixo de 1024 px. O menu do topo continua com todas as telas.
  `data-bottom-nav` reserva o espaço da barra em app.css (--bottom-nav e --bottom-inset).
-->
<template>
  <nav
    v-if="!keyboardOpen"
    data-bottom-nav
    class="fixed inset-x-0 bottom-0 z-30 grid h-(--bottom-nav) grid-cols-5 border-t border-line bg-canvas/95 ps-[max(0.25rem,env(safe-area-inset-left))] pe-[max(0.25rem,env(safe-area-inset-right))] pb-[env(safe-area-inset-bottom)] backdrop-blur lg:hidden"
    aria-label="Atalhos"
  >
    <RouterLink
      v-for="item in items"
      :key="item.to"
      :to="item.to"
      :aria-current="item.active ? 'page' : undefined"
      class="group/tab flex min-w-0 flex-col items-center justify-center gap-0.5 rounded-md text-[11px] leading-3.5 text-muted focus-ring transition-colors aria-[current=page]:font-bold aria-[current=page]:text-ink [@media(max-height:30rem)]:flex-row [@media(max-height:30rem)]:gap-1"
    >
      <span
        class="relative grid h-7 w-13 place-items-center rounded-full transition-colors group-aria-[current=page]/tab:bg-brand group-aria-[current=page]/tab:text-on-brand"
      >
        <AppIcon :name="item.icon" class="stroke-2" />
        <span
          v-if="item.badge"
          class="absolute start-7 -top-0.5 grid h-4.5 min-w-4.5 place-items-center rounded-full bg-social px-1 text-[11px] font-bold text-on-social tabular-nums ring-2 ring-canvas"
        >
          {{ item.badge }}<span class="sr-only"> não lidas</span>
        </span>
      </span>
      <span class="max-w-full truncate">{{ item.label }}</span>
    </RouterLink>
  </nav>
</template>
