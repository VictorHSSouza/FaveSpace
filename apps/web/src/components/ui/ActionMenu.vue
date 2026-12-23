<script lang="ts">
import type { RouteLocationRaw } from 'vue-router';
import type { IconName } from './icons';

export interface ActionItem {
  label: string;
  icon?: IconName;
  /** Link; sem ele, o item chama `run`. */
  to?: RouteLocationRaw;
  run?: () => unknown;
  danger?: boolean;
  disabled?: boolean;
}
</script>

<script setup lang="ts">
import { nextTick, onBeforeUnmount, ref, watch } from 'vue';
import { RouterLink } from 'vue-router';
import AppIcon from './AppIcon.vue';

withDefaults(
  defineProps<{
    items: ActionItem[];
    label?: string;
    /** Com borda, ao lado de outros botões; sem borda, dentro de listas. */
    bordered?: boolean;
    loading?: boolean;
  }>(),
  { label: 'Mais opções' },
);

const open = ref(false);
/** Largura do menu (w-60) e a folga mínima até a borda da tela. */
const WIDTH = 240;
const GAP = 8;
const left = ref(0);
const root = ref<HTMLElement>();
const trigger = ref<HTMLButtonElement>();

const options = () => [
  ...(root.value?.querySelectorAll<HTMLElement>('[role=menuitem]:not(:disabled)') ?? []),
];

async function toggle() {
  open.value = !open.value;
  if (!open.value) return;
  // Alinha à direita do botão e desliza o que faltar para caber: no celular ele cai em qualquer
  // ponto da linha.
  const box = trigger.value!.getBoundingClientRect();
  const screen = document.documentElement.clientWidth;
  const wanted = box.right - WIDTH;
  left.value = Math.max(GAP, Math.min(wanted, screen - GAP - WIDTH)) - box.left;
  await nextTick();
  options()[0]?.focus();
}

function pick(item: ActionItem) {
  open.value = false;
  // O foco volta ao botão antes da ação, para a janela que ela abrir saber aonde devolver.
  trigger.value?.focus();
  item.run?.();
}

function onKey(event: KeyboardEvent) {
  if (event.key === 'Escape') {
    open.value = false;
    trigger.value?.focus();
    return;
  }
  if (event.key === 'Tab') {
    open.value = false;
    return;
  }
  const list = options();
  const current = list.indexOf(document.activeElement as HTMLElement);
  const next = {
    ArrowDown: (current + 1) % list.length,
    ArrowUp: (current - 1 + list.length) % list.length,
    Home: 0,
    End: list.length - 1,
  }[event.key];
  if (next === undefined) return;
  event.preventDefault();
  list[next]?.focus();
}

const onOutside = (event: Event) => {
  if (!root.value?.contains(event.target as Node)) open.value = false;
};
watch(open, (value) =>
  document[value ? 'addEventListener' : 'removeEventListener']('click', onOutside),
);
onBeforeUnmount(() => document.removeEventListener('click', onOutside));
</script>

<!-- Botão de três pontos com as ações secundárias. z-20 o mantém acima de links que cobrem o item. -->
<template>
  <div ref="root" class="relative z-20 shrink-0">
    <button
      ref="trigger"
      type="button"
      :aria-label="label"
      title="Mais opções"
      aria-haspopup="menu"
      :aria-expanded="open"
      :aria-busy="loading"
      :disabled="loading"
      class="flex rounded-lg p-2 focus-ring transition-colors hover:bg-hover disabled:opacity-60"
      :class="
        bordered ? 'border border-gray-800 dark:border-slate-700' : 'text-muted hover:text-ink'
      "
      @click="toggle"
    >
      <AppIcon name="dots" class="size-5" />
    </button>
    <div
      v-if="open"
      role="menu"
      :aria-label="label"
      class="absolute top-full z-30 mt-1 flex w-60 animate-fade-in flex-col overflow-hidden rounded-lg border border-line bg-canvas py-1 text-sm shadow-xl"
      :style="{ left: `${left}px` }"
      @keydown="onKey"
    >
      <component
        :is="item.to ? RouterLink : 'button'"
        v-for="item in items"
        :key="item.label"
        :to="item.to"
        :type="item.to ? undefined : 'button'"
        role="menuitem"
        tabindex="-1"
        class="flex items-center gap-3 px-4 py-2.5 text-start outline-none disabled:opacity-50"
        :class="
          item.danger
            ? 'text-red-600 hover:bg-red-500/10 focus-visible:bg-red-500/10 dark:text-red-400'
            : 'hover:bg-hover focus-visible:bg-hover'
        "
        :disabled="item.to ? undefined : item.disabled"
        @click="pick(item)"
      >
        <AppIcon v-if="item.icon" :name="item.icon" class="size-4 shrink-0" />
        {{ item.label }}
      </component>
    </div>
  </div>
</template>
