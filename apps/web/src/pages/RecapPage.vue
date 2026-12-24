<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { useRouter } from 'vue-router';
import { recapApi } from '@/api';
import { useAsync } from '@/composables/useAsync';
import { useSession } from '@/composables/useSession';
import { useToast } from '@/composables/useToast';
import { formatScore, plural, safeImage } from '@/lib/format';
import { errorMessage } from '@/lib/http';
import { characterRoute, entryRoute } from '@/lib/library';
import { downloadBlob, shareBlob } from '@/lib/challengeExport';
import { renderRecapImage } from '@/lib/recapExport';
import {
  MONTHS,
  MONTH_NAMES,
  type RecapSlide,
  bannerYear,
  hasRecap,
  peakMonth,
  recapSlides,
  recapYears,
  timeText,
} from '@/lib/recap';
import AppIcon from '@/components/ui/AppIcon.vue';
import AsyncState from '@/components/ui/AsyncState.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import QuietSelect from '@/components/ui/QuietSelect.vue';

const props = defineProps<{ year?: string }>();
const router = useRouter();
const session = useSession();
const toast = useToast();

// Sem ano no endereço: o do banner, ou o anterior fora dele (o corrente ainda está no meio).
const year = computed(() => Number(props.year) || (bannerYear() ?? new Date().getFullYear() - 1));
const recap = useAsync((signal) => recapApi.get(year.value, signal), { watch: [year] });

// Só os anos em que a pessoa teve animes, e sempre o que está aberto.
const available = useAsync((signal) => recapApi.years(signal));
const years = computed(() =>
  [...new Set([year.value, ...recapYears(available.data.value ?? [])])]
    .sort((a, b) => b - a)
    .map((value) => ({ value: String(value), label: String(value) })),
);
const selectedYear = computed({
  get: () => String(year.value),
  set: (value: string) => void router.replace({ name: 'recap', params: { year: value } }),
});

const slides = computed<RecapSlide[]>(() =>
  recap.data.value ? recapSlides(recap.data.value) : [],
);
const empty = computed(() => !!recap.data.value && !hasRecap(recap.data.value));
const index = ref(0);
const slide = computed(() => slides.value[index.value]);
watch(year, () => (index.value = 0));

function go(step: number) {
  index.value = Math.min(slides.value.length - 1, Math.max(0, index.value + step));
}
function onKey(event: KeyboardEvent) {
  if (event.target instanceof HTMLElement && event.target.closest('input, select, textarea'))
    return;
  if (event.key === 'ArrowRight') go(1);
  if (event.key === 'ArrowLeft') go(-1);
}
onMounted(() => window.addEventListener('keydown', onKey));
onBeforeUnmount(() => window.removeEventListener('keydown', onKey));

const peak = computed(() => (recap.data.value ? peakMonth(recap.data.value.months) : null));
const maxMonth = computed(() => Math.max(1, ...(recap.data.value?.months ?? [])));
const decimal = (value: number) => value.toLocaleString('pt-BR', { maximumFractionDigits: 1 });
const title = (item: { title: string; title_english: string | null }) =>
  item.title_english || item.title;

// Imagem de resumo para postar
const author = computed(() =>
  session.user.value?.username
    ? `@${session.user.value.username}`
    : (session.user.value?.name ?? ''),
);
const filename = computed(() => `favespace-retrospectiva-${year.value}.png`);
const exporting = ref(false);
const canShare = typeof navigator !== 'undefined' && !!navigator.canShare;
async function exportImage(share: boolean) {
  if (!recap.data.value) return;
  exporting.value = true;
  try {
    const blob = await renderRecapImage(recap.data.value, author.value);
    if (
      share &&
      (await shareBlob(blob, filename.value, `Minha retrospectiva ${year.value} no FaveSpace`))
    )
      return;
    downloadBlob(blob, filename.value);
    toast.success('Imagem baixada. É só postar!');
  } catch (reason) {
    toast.error(errorMessage(reason));
  } finally {
    exporting.value = false;
  }
}
</script>

<template>
  <section class="flex flex-col items-center gap-6 page-x py-8 md:py-12">
    <div class="flex w-full max-w-[440px] items-center justify-between gap-4">
      <h1 class="text-lg font-bold text-ink-strong">Retrospectiva</h1>
      <QuietSelect v-model="selectedYear" :options="years" label="Ano" />
    </div>

    <AsyncState
      :loading="recap.loading.value"
      :error="recap.error.value"
      :empty="empty"
      class="w-full max-w-[440px]"
      @retry="recap.reload"
    >
      <template #loading>
        <div class="story mx-auto max-w-full animate-pulse rounded-3xl bg-hover" />
      </template>
      <template #empty>
        Nada para contar em {{ year }} ainda. Marque animes como concluídos na
        <RouterLink to="/biblioteca" class="font-semibold text-accent hover:underline">
          sua biblioteca
        </RouterLink>
        e a retrospectiva se monta sozinha.
      </template>

      <div v-if="recap.data.value" class="flex flex-col gap-4">
        <!-- O "story": toque à esquerda volta, à direita avança -->
        <div
          class="recap story relative mx-auto flex max-w-full flex-col overflow-hidden rounded-3xl bg-zinc-950 text-zinc-50 shadow-xl select-none"
          role="region"
          :aria-label="`Retrospectiva ${year}, parte ${index + 1} de ${slides.length}`"
        >
          <div class="absolute inset-x-4 top-4 z-20 flex gap-1" aria-hidden="true">
            <span
              v-for="(_, i) in slides"
              :key="i"
              class="h-1 flex-1 rounded-full transition-colors"
              :class="i <= index ? 'bg-brand-bright' : 'bg-white/20'"
            />
          </div>
          <button
            type="button"
            class="absolute inset-y-0 left-0 z-10 w-1/3 cursor-w-resize"
            aria-label="Anterior"
            :disabled="index === 0"
            @click="go(-1)"
          />
          <button
            type="button"
            class="absolute inset-y-0 right-0 z-10 w-2/3 cursor-e-resize"
            aria-label="Próximo"
            :disabled="index === slides.length - 1"
            @click="go(1)"
          />

          <div
            :key="slide"
            class="slide-in flex flex-1 flex-col justify-center gap-6 px-8 pt-14 pb-10"
          >
            <!-- Abertura -->
            <template v-if="slide === 'intro'">
              <p class="text-sm font-bold tracking-[0.3em] text-brand-bright">RETROSPECTIVA</p>
              <h2 class="text-6xl leading-none font-black">
                Seu {{ recap.data.value.year }}<br />
                <span class="text-zinc-400">em anime</span>
              </h2>
              <p class="text-zinc-400">Toque para avançar →</p>
            </template>

            <!-- Concluídos e mês a mês -->
            <template v-else-if="slide === 'completed'">
              <p class="text-zinc-400">Você concluiu</p>
              <p class="text-8xl leading-none font-black text-brand-bright">
                {{ recap.data.value.completed_count }}
              </p>
              <p class="text-2xl font-bold">
                {{ recap.data.value.completed_count === 1 ? 'anime' : 'animes' }}
              </p>
              <p v-if="recap.data.value.started_count" class="text-zinc-400">
                e começou {{ recap.data.value.started_count }} neste ano.
              </p>
              <div class="flex h-28 items-end gap-1" aria-hidden="true">
                <div
                  v-for="(count, month) in recap.data.value.months"
                  :key="month"
                  class="flex flex-1 flex-col items-center gap-1"
                >
                  <span
                    class="w-full rounded-t"
                    :class="month === peak ? 'bg-brand-bright' : 'bg-white/20'"
                    :style="{ height: `${Math.max(4, (count / maxMonth) * 88)}px` }"
                  />
                  <span class="text-xs text-zinc-400">{{ MONTHS[month]!.charAt(0) }}</span>
                </div>
              </div>
              <p v-if="peak !== null" class="text-zinc-300">
                Seu mês mais animado foi
                <strong class="text-brand-bright">{{ MONTH_NAMES[peak] }}</strong>.
              </p>
            </template>

            <!-- Tempo -->
            <template v-else-if="slide === 'time'">
              <p class="text-zinc-400">Foram</p>
              <p class="text-7xl leading-none font-black text-brand-bright">
                {{ recap.data.value.episodes }}
              </p>
              <p class="text-2xl font-bold">episódios</p>
              <p class="text-xl text-zinc-300">
                Isso dá cerca de
                <strong class="text-zinc-50">{{ timeText(recap.data.value.hours) }}</strong>
                de anime.
              </p>
              <p class="text-xs text-zinc-500">Estimativa com 24 minutos por episódio.</p>
            </template>

            <!-- Gêneros -->
            <template v-else-if="slide === 'genres'">
              <p class="text-zinc-400">Seu gênero do ano</p>
              <p class="text-5xl leading-tight font-black break-words text-brand-bright">
                {{ recap.data.value.top_genres[0]!.name }}
              </p>
              <ol class="flex flex-col gap-3">
                <li
                  v-for="(genre, i) in recap.data.value.top_genres"
                  :key="genre.name"
                  class="flex items-baseline gap-3"
                >
                  <span class="w-6 font-black text-zinc-500">{{ i + 1 }}</span>
                  <span class="flex-1 text-xl font-bold">{{ genre.name }}</span>
                  <span class="text-sm text-zinc-400">{{
                    plural(genre.count, 'anime', 'animes')
                  }}</span>
                </li>
              </ol>
            </template>

            <!-- Notas mais altas -->
            <template v-else-if="slide === 'top'">
              <p class="text-zinc-400">Suas notas mais altas</p>
              <RouterLink
                :to="entryRoute(recap.data.value.top_animes[0]!.id)"
                class="relative z-20 flex items-end gap-4"
              >
                <img
                  :src="safeImage(recap.data.value.top_animes[0]!.image)"
                  alt=""
                  class="aspect-[2/3] w-32 shrink-0 rounded-xl bg-zinc-800 object-cover"
                />
                <span class="flex flex-col gap-1">
                  <span class="text-2xl leading-tight font-black">
                    {{ title(recap.data.value.top_animes[0]!) }}
                  </span>
                  <span class="text-3xl font-black text-brand-bright">
                    ★ {{ formatScore(recap.data.value.top_animes[0]!.score) }}
                  </span>
                </span>
              </RouterLink>
              <ol class="grid grid-cols-4 gap-2">
                <li v-for="anime in recap.data.value.top_animes.slice(1)" :key="anime.id">
                  <RouterLink :to="entryRoute(anime.id)" class="relative z-20 flex flex-col gap-1">
                    <img
                      :src="safeImage(anime.image)"
                      :alt="title(anime)"
                      class="aspect-[2/3] w-full rounded-lg bg-zinc-800 object-cover"
                    />
                    <span class="text-xs font-bold text-zinc-300"
                      >★ {{ formatScore(anime.score) }}</span
                    >
                  </RouterLink>
                </li>
              </ol>
            </template>

            <!-- Personagem -->
            <template v-else-if="slide === 'character' && recap.data.value.top_character">
              <p class="text-zinc-400">Personagem do ano</p>
              <RouterLink
                :to="characterRoute(recap.data.value.top_character.id)"
                class="relative z-20 flex flex-col gap-4"
              >
                <img
                  :src="safeImage(recap.data.value.top_character.image)"
                  alt=""
                  class="aspect-[3/4] w-48 rounded-2xl bg-zinc-800 object-cover"
                />
                <span class="text-4xl leading-tight font-black">
                  {{ recap.data.value.top_character.name }}
                </span>
              </RouterLink>
              <p class="text-zinc-400">
                {{
                  recap.data.value.top_character.origin_title_english ||
                  recap.data.value.top_character.origin_title
                }}
                · nota
                <strong class="text-brand-bright">{{
                  formatScore(recap.data.value.top_character.score)
                }}</strong>
              </p>
            </template>

            <!-- Resenhas e desafios -->
            <template v-else-if="slide === 'activity'">
              <template v-if="recap.data.value.reviews_count">
                <p class="text-zinc-400">Você escreveu</p>
                <p class="text-6xl leading-none font-black text-brand-bright">
                  {{ plural(recap.data.value.reviews_count, 'resenha', 'resenhas') }}
                </p>
              </template>
              <div v-if="recap.data.value.challenges.length" class="flex flex-col gap-3">
                <p class="text-zinc-400">Seus nº 1 nos desafios</p>
                <RouterLink
                  v-for="entry in recap.data.value.challenges"
                  :key="entry.challenge.slug"
                  :to="`/desafios/${entry.challenge.slug}`"
                  class="relative z-20 flex items-center gap-3 rounded-xl bg-white/5 p-2 hover:bg-white/10"
                >
                  <img
                    v-for="character in entry.characters"
                    :key="character.id"
                    :src="safeImage(character.image)"
                    alt=""
                    class="size-10 rounded-lg bg-zinc-800 object-cover"
                  />
                  <span class="flex min-w-0 flex-col">
                    <span class="truncate text-xs text-zinc-400">{{ entry.challenge.title }}</span>
                    <span class="truncate font-bold">
                      {{ entry.characters.map((c) => c.name).join(' & ') }}
                    </span>
                  </span>
                </RouterLink>
              </div>
            </template>

            <!-- Comparação -->
            <template v-else-if="slide === 'following' && recap.data.value.following">
              <template v-if="recap.data.value.following.percent_above >= 50">
                <p class="text-zinc-400">Você concluiu mais animes que</p>
                <p class="text-8xl leading-none font-black text-brand-bright">
                  {{ recap.data.value.following.percent_above }}%
                </p>
                <p class="text-2xl font-bold">
                  {{ recap.data.value.following.count === 1 ? 'da pessoa' : 'das pessoas' }} que
                  você segue.
                </p>
              </template>
              <template v-else>
                <p class="text-zinc-400">Quem você segue concluiu, em média,</p>
                <p class="text-8xl leading-none font-black text-brand-bright">
                  {{ decimal(recap.data.value.following.average) }}
                </p>
                <p class="text-2xl font-bold">
                  {{ recap.data.value.following.average === 1 ? 'anime' : 'animes' }} neste ano.
                </p>
                <p class="text-zinc-400">
                  Você ficou com {{ recap.data.value.completed_count }}. Bora tirar a diferença?
                </p>
              </template>
              <p v-if="recap.data.value.following.percent_above >= 50" class="text-zinc-400">
                A média entre elas foi de {{ decimal(recap.data.value.following.average) }}
                {{ recap.data.value.following.average === 1 ? 'anime' : 'animes' }}.
              </p>
            </template>

            <!-- Resumo -->
            <template v-else-if="slide === 'summary'">
              <p class="text-sm font-bold tracking-[0.3em] text-brand-bright">
                SEU {{ recap.data.value.year }}
              </p>
              <dl class="grid grid-cols-2 gap-3">
                <div class="rounded-2xl bg-white/5 p-4">
                  <dd class="text-4xl font-black text-brand-bright">
                    {{ recap.data.value.completed_count }}
                  </dd>
                  <dt class="text-sm text-zinc-400">concluídos</dt>
                </div>
                <div class="rounded-2xl bg-white/5 p-4">
                  <dd class="text-4xl font-black">{{ recap.data.value.episodes }}</dd>
                  <dt class="text-sm text-zinc-400">episódios</dt>
                </div>
                <div
                  v-if="recap.data.value.top_genres.length"
                  class="col-span-2 rounded-2xl bg-white/5 p-4"
                >
                  <dt class="text-sm text-zinc-400">Gênero do ano</dt>
                  <dd class="text-2xl font-black">{{ recap.data.value.top_genres[0]!.name }}</dd>
                </div>
                <div
                  v-if="recap.data.value.top_animes.length"
                  class="col-span-2 rounded-2xl bg-white/5 p-4"
                >
                  <dt class="text-sm text-zinc-400">Nota mais alta</dt>
                  <dd class="truncate text-2xl font-black">
                    {{ title(recap.data.value.top_animes[0]!) }}
                  </dd>
                </div>
              </dl>
              <p class="text-zinc-400">Leve o resumo para os stories.</p>
            </template>
          </div>
        </div>

        <div class="flex flex-wrap items-center justify-between gap-3">
          <div class="flex gap-2">
            <BaseButton
              variant="outline"
              :disabled="index === 0"
              aria-label="Anterior"
              @click="go(-1)"
            >
              <AppIcon name="chevronLeft" class="size-4" />
            </BaseButton>
            <BaseButton
              variant="outline"
              :disabled="index === slides.length - 1"
              aria-label="Próximo"
              @click="go(1)"
            >
              <AppIcon name="chevronRight" class="size-4" />
            </BaseButton>
          </div>
          <div class="flex gap-2 max-sm:grow max-sm:*:grow">
            <BaseButton variant="outline" :disabled="exporting" @click="exportImage(false)">
              <AppIcon name="download" class="size-4" />
              Baixar
            </BaseButton>
            <BaseButton
              v-if="canShare"
              icon="share"
              :disabled="exporting"
              @click="exportImage(true)"
            >
              Compartilhar
            </BaseButton>
          </div>
        </div>
      </div>
    </AsyncState>
  </section>
</template>

<style scoped>
/* Proporção de stories, cabendo na altura da tela (sem rolar entre um slide e outro). */
.story {
  aspect-ratio: 9 / 16;
  height: clamp(34rem, calc(100dvh - 11rem - var(--bottom-nav)), 49rem);
}
.recap {
  background-image: radial-gradient(circle at 100% 0%, rgb(190 242 100 / 0.18), transparent 60%);
}
.slide-in {
  animation: slide-in 0.25s ease both;
}
@keyframes slide-in {
  from {
    opacity: 0;
    transform: translateX(16px);
  }
}
@media (prefers-reduced-motion: reduce) {
  .slide-in {
    animation: none;
  }
}
</style>
