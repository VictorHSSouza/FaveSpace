<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, shallowRef, watch } from 'vue';
import type { RouteLocationRaw } from 'vue-router';
import { catalogApi } from '@/api';
import { safeImage, tenScale, workTitle } from '@/lib/format';
import { animeRoute } from '@/lib/library';
import { vTilt } from '@/lib/tilt';
import CoverImage from '@/components/ui/CoverImage.vue';
import AppIcon from '@/components/ui/AppIcon.vue';
import MascotImage from '@/components/ui/MascotImage.vue';
import ScoreBadge from '@/components/ui/ScoreBadge.vue';

/** O que o card mostra: o destaque do usuário ou um anime sorteado. */
export interface Slide {
  key: string;
  title: string;
  image?: string | null;
  score?: number | null;
  to: RouteLocationRaw;
  label: string;
}

const props = defineProps<{ featured?: Slide; loading?: boolean }>();

const INTERVAL = 7000;

const reduced = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches ?? false;
const random = shallowRef<Slide>();
const slide = computed(() => random.value ?? props.featured);
const fetching = ref(false);
const hovered = ref(false);
const hidden = ref(document.hidden);

function preload(src: string) {
  return new Promise<void>((resolve, reject) => {
    const image = new Image();
    image.onload = () => resolve();
    image.onerror = () => reject(new Error('Capa indisponível.'));
    image.src = src;
  });
}

let controller: AbortController | undefined;
let lastId: number | undefined;

async function next() {
  if (fetching.value) return;
  controller?.abort();
  const current = (controller = new AbortController());
  fetching.value = true;
  try {
    // Alguns animes trazem a capa genérica do provedor: tenta de novo para mostrar uma de verdade.
    for (let attempt = 0; attempt < 3; attempt++) {
      const anime = await catalogApi.randomAnime(current.signal);
      const image = safeImage(anime.image);
      if (!image || anime.id === lastId) continue;
      await preload(image);
      if (current.signal.aborted) return;
      lastId = anime.id;
      random.value = {
        key: `anime-${anime.id}`,
        title: workTitle(anime),
        image,
        score: tenScale(anime.score),
        to: anime.franchise_id
          ? animeRoute(anime.franchise_id)
          : { name: 'explore', query: { q: workTitle(anime) } },
        label: 'Sorteado para você',
      };
      return;
    }
  } catch {
    // Sem sorteio (rede, permissão ou capa quebrada): mantém o card atual e tenta no próximo ciclo.
  } finally {
    if (current === controller) fetching.value = false;
  }
}

// Ciclo automático: pausa com mouse/foco no card e com a aba escondida. Com "reduzir movimento"
// as capas continuam trocando, só que com um fade simples (sem giro, inclinação ou brilho).
const paused = computed(() => hovered.value || hidden.value || props.loading);
const motion = reduced
  ? {
      enterFrom: 'opacity-0',
      leaveTo: 'opacity-0',
      enter: 'transition-opacity duration-500',
      leave: 'absolute inset-0 transition-opacity duration-500',
    }
  : {
      enterFrom: '-rotate-6 scale-95 opacity-0',
      leaveTo: 'translate-x-10 rotate-12 opacity-0',
      enter: 'transition duration-500 ease-out',
      leave: 'absolute inset-0 transition duration-300 ease-in',
    };
let timer: ReturnType<typeof setTimeout> | undefined;
function schedule() {
  clearTimeout(timer);
  if (!paused.value) timer = setTimeout(() => void next().then(schedule), INTERVAL);
}
watch(paused, schedule);
// Sem destaque (biblioteca nova), sorteia na hora em vez de esperar o primeiro ciclo.
watch(
  () => !props.loading && !props.featured && !random.value,
  (empty) => {
    if (empty) void next();
  },
  { immediate: true },
);

const onVisibility = () => (hidden.value = document.hidden);
onMounted(() => {
  document.addEventListener('visibilitychange', onVisibility);
  schedule();
});
onBeforeUnmount(() => {
  document.removeEventListener('visibilitychange', onVisibility);
  clearTimeout(timer);
  controller?.abort();
});
</script>

<template>
  <div
    class="flex w-[220px] shrink-0 flex-col gap-4 sm:w-[250px] lg:w-[300px]"
    @mouseenter="hovered = true"
    @mouseleave="hovered = false"
    @focusin="hovered = true"
    @focusout="hovered = false"
  >
    <div class="relative mt-16 lg:mt-20">
      <!-- A Violet e o Lime espiam por trás das cartas. -->
      <MascotImage
        name="violet"
        class="absolute start-0 bottom-full -mb-2 size-24 -rotate-6 lg:-mb-2 lg:size-28"
      />
      <MascotImage
        name="lime"
        class="absolute end-0 bottom-full -mb-2 size-24 rotate-6 lg:-mb-2.5 lg:size-28"
      />
      <!-- Cartas de trás do "baralho" -->
      <div
        class="absolute inset-0 -rotate-3 rounded-2xl border-2 border-line bg-surface-2"
        aria-hidden="true"
      />
      <div
        class="absolute inset-0 rotate-1 rounded-2xl border-2 border-line bg-surface"
        aria-hidden="true"
      />

      <div v-tilt class="relative aspect-2/3 rotate-4 transition-transform duration-300 ease-out">
        <Transition
          :enter-from-class="motion.enterFrom"
          :leave-to-class="motion.leaveTo"
          :enter-active-class="motion.enter"
          :leave-active-class="motion.leave"
        >
          <RouterLink
            v-if="slide"
            :key="slide.key"
            :to="slide.to"
            class="absolute inset-0 rounded-2xl focus-ring"
            :aria-label="`${slide.label}: ${slide.title}`"
          >
            <!-- A capa vai crescendo devagar dentro da moldura; a próxima começa do tamanho base. -->
            <div class="size-full overflow-hidden rounded-2xl shadow-xl">
              <CoverImage
                :src="slide.image"
                :alt="slide.title"
                class="size-full animate-slow-zoom text-5xl"
                :class="hovered && '[animation-play-state:paused]'"
              />
            </div>
            <ScoreBadge
              v-if="slide.score != null"
              :score="slide.score"
              class="absolute -right-4 bottom-[5%] rounded-xl bg-gray-800 px-4 py-2 text-brand-bright! sm:-right-8 xl:text-lg 2xl:text-xl"
            />
          </RouterLink>
          <div
            v-else-if="loading || fetching"
            class="absolute inset-0 animate-pulse rounded-2xl bg-hover"
            aria-hidden="true"
          />
          <!-- Sem destaque e sem sorteio (API fora do ar): convite no lugar da capa. -->
          <RouterLink
            v-else
            to="/explorar"
            class="absolute inset-0 flex flex-col items-center justify-center gap-3 rounded-2xl border-2 border-line bg-surface p-6 text-center font-semibold text-ink-strong focus-ring"
          >
            <AppIcon name="sparkles" class="size-8 text-accent" />
            Encontre um novo favorito
          </RouterLink>
        </Transition>
        <!-- Brilho de carregamento enquanto a API sorteia e a capa baixa -->
        <div
          v-if="fetching && !reduced"
          class="pointer-events-none absolute inset-0 overflow-hidden rounded-2xl"
          aria-hidden="true"
        >
          <div
            class="absolute inset-y-0 -left-1/2 w-1/2 animate-shimmer bg-linear-to-r from-transparent via-white/25 to-transparent"
          />
        </div>
      </div>
    </div>

    <p v-if="slide" class="min-w-0 pt-2 text-xs" aria-live="polite">
      <span class="block text-muted">{{ slide.label }}</span>
      <span class="block truncate font-semibold text-ink-strong">{{ slide.title }}</span>
    </p>
  </div>
</template>
