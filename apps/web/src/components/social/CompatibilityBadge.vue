<script setup lang="ts">
import { ref } from 'vue';
import { profileApi } from '@/api';
import type { SharedScore } from '@/api/types';
import { useAsync } from '@/composables/useAsync';
import { compatibilityLabel, formatScore, plural, workTitle } from '@/lib/format';
import AppDialog from '@/components/ui/AppDialog.vue';
import AppIcon from '@/components/ui/AppIcon.vue';
import CoverImage from '@/components/ui/CoverImage.vue';

const props = defineProps<{ userId: number; name: string }>();

const compatibility = useAsync((signal) => profileApi.compatibility(props.userId, signal), {
  watch: [() => props.userId],
});
const open = ref(false);
const firstName = () => props.name.split(' ')[0];
const rows = (item: SharedScore) => [
  { who: 'Você', score: item.my_score },
  { who: firstName(), score: item.their_score },
];
</script>

<!-- "82% compatíveis · 14 animes em comum"; abre as concordâncias e a maior divergência. -->
<template>
  <template v-if="compatibility.data.value?.common_count">
    <button
      v-if="compatibility.data.value.percent !== null"
      type="button"
      class="inline-flex items-center gap-2 self-start rounded-full border-2 border-brand-strong/60 bg-brand/15 px-3 py-1 text-sm focus-ring transition-colors hover:bg-brand/30"
      @click="open = true"
    >
      <AppIcon name="sparkles" class="size-4 text-accent" />
      <strong class="font-bold text-ink-strong tabular-nums">
        {{ compatibility.data.value.percent }}% compatíveis
      </strong>
      <span class="text-muted">
        · {{ plural(compatibility.data.value.common_count, 'anime', 'animes') }} em comum
      </span>
    </button>
    <p v-else class="text-sm text-muted">
      Vocês têm {{ plural(compatibility.data.value.common_count, 'anime', 'animes') }} com nota em
      comum. Avalie mais alguns para ver a compatibilidade.
    </p>

    <AppDialog
      v-if="compatibility.data.value.percent !== null"
      :open="open"
      :title="`Você e ${firstName()}: ${compatibility.data.value.percent}%`"
      eyebrow="Compatibilidade de gosto"
      @close="open = false"
    >
      <p class="text-sm text-muted">
        {{ compatibilityLabel(compatibility.data.value.percent) }}. A conta compara as notas dos
        {{ plural(compatibility.data.value.common_count, 'anime', 'animes') }} que vocês dois
        avaliaram; com menos de 10 em comum, ela fica mais perto de 50%.
      </p>

      <section class="flex flex-col gap-3">
        <h3 class="font-bold">Onde vocês concordam</h3>
        <ul class="flex flex-col gap-2">
          <li
            v-for="item in compatibility.data.value.agreements"
            :key="item.franchise.id"
            class="flex items-center gap-3"
          >
            <CoverImage
              :src="item.franchise.image"
              :alt="workTitle(item.franchise)"
              class="aspect-2/3 w-10 shrink-0 rounded-md border border-line text-[10px]"
            />
            <p class="min-w-0 flex-1 truncate text-sm font-semibold">
              {{ workTitle(item.franchise) }}
            </p>
            <p class="shrink-0 text-xs text-muted tabular-nums">
              <span v-for="row in rows(item)" :key="row.who" class="ms-3">
                {{ row.who }} <strong class="text-ink">★ {{ formatScore(row.score) }}</strong>
              </span>
            </p>
          </li>
        </ul>
      </section>

      <section v-if="compatibility.data.value.disagreement" class="flex flex-col gap-3">
        <h3 class="font-bold">Onde vocês discordam</h3>
        <div class="flex items-center gap-3 rounded-xl bg-hover p-3">
          <CoverImage
            :src="compatibility.data.value.disagreement.franchise.image"
            :alt="workTitle(compatibility.data.value.disagreement.franchise)"
            class="aspect-2/3 w-10 shrink-0 rounded-md border border-line text-[10px]"
          />
          <p class="min-w-0 flex-1 text-sm">
            <strong class="font-semibold">
              {{ workTitle(compatibility.data.value.disagreement.franchise) }}
            </strong>
            <span class="block text-muted">
              Você deu ★ {{ formatScore(compatibility.data.value.disagreement.my_score) }} e
              {{ firstName() }} deu ★
              {{ formatScore(compatibility.data.value.disagreement.their_score) }}. Rende uma
              conversa.
            </span>
          </p>
        </div>
      </section>
    </AppDialog>
  </template>
</template>
