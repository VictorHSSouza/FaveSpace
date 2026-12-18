<script setup lang="ts" generic="T">
import { onBeforeUnmount, onMounted, ref } from 'vue';
import AppIcon from './AppIcon.vue';

const props = withDefaults(
  defineProps<{
    items: T[];
    itemKey: (item: T) => string | number;
    /** Nome do carrossel para leitores de tela ("Animes favoritos"). */
    label: string;
    /** Avança sozinho a cada N ms (0 desliga). Pausa com o mouse ou o foco dentro. */
    interval?: number;
  }>(),
  { interval: 6000 },
);
defineSlots<{ default: (props: { item: T; index: number }) => unknown }>();

// Rolagem nativa com scroll-snap: arrasta no touch, roda no trackpad e os botões só
// empurram uma "página" (a largura visível).
const track = ref<HTMLElement>();
const atStart = ref(true);
const atEnd = ref(false);
function update() {
  const el = track.value;
  if (!el) return;
  atStart.value = el.scrollLeft <= 4;
  atEnd.value = el.scrollLeft + el.clientWidth >= el.scrollWidth - 4;
}
function page(direction: 1 | -1) {
  const el = track.value;
  if (!el) return;
  el.scrollBy({ left: direction * el.clientWidth * 0.9, behavior: 'smooth' });
}

let timer: number | undefined;
const paused = ref(false);
function tick() {
  if (paused.value || !track.value) return;
  if (atEnd.value) track.value.scrollTo({ left: 0, behavior: 'smooth' });
  else page(1);
}
let resize: ResizeObserver | undefined;
onMounted(() => {
  update();
  resize = new ResizeObserver(update);
  if (track.value) resize.observe(track.value);
  const reduced = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;
  if (props.interval > 0 && !reduced) timer = window.setInterval(tick, props.interval);
});
onBeforeUnmount(() => {
  window.clearInterval(timer);
  resize?.disconnect();
});
</script>

<!-- Fileira de capas que desliza: setas nas laterais, avanço automático e scroll-snap. -->
<template>
  <section
    class="group/carousel relative"
    role="region"
    aria-roledescription="carrossel"
    :aria-label="label"
    @pointerenter="paused = true"
    @pointerleave="paused = false"
    @focusin="paused = true"
    @focusout="paused = false"
  >
    <ul
      ref="track"
      class="flex snap-x snap-mandatory [scrollbar-width:none] gap-4 overflow-x-auto scroll-smooth pb-1 [&::-webkit-scrollbar]:hidden"
      @scroll.passive="update"
    >
      <li
        v-for="(item, index) in items"
        :key="itemKey(item)"
        class="w-[calc((100%-1rem)/2)] shrink-0 snap-start sm:w-[calc((100%-2rem)/3)] lg:w-[calc((100%-3rem)/4)] 2xl:w-[calc((100%-4rem)/5)]"
      >
        <slot :item="item" :index="index" />
      </li>
    </ul>

    <button
      v-for="side in [-1, 1] as const"
      :key="side"
      type="button"
      class="absolute top-1/2 z-10 grid size-10 -translate-y-1/2 place-items-center rounded-full border-2 border-gray-900 bg-canvas text-ink-strong shadow-lg focus-ring transition hover:bg-brand hover:text-on-brand disabled:pointer-events-none disabled:opacity-0 pointer-fine:opacity-0 pointer-fine:group-hover/carousel:opacity-100 pointer-fine:focus-visible:opacity-100"
      :class="side < 0 ? '-start-3' : '-end-3'"
      :aria-label="side < 0 ? 'Anteriores' : 'Próximos'"
      :disabled="side < 0 ? atStart : atEnd"
      @click="page(side)"
    >
      <AppIcon :name="side < 0 ? 'chevronLeft' : 'chevronRight'" class="size-5" />
    </button>
  </section>
</template>
