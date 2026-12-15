<script setup lang="ts">
import { computed, ref } from 'vue';
import { discoverApi } from '@/api';
import type { DiscoverSection, Franchise } from '@/api/types';
import { useAsync } from '@/composables/useAsync';
import { useOnboarding } from '@/composables/useOnboarding';
import { useToast } from '@/composables/useToast';
import { errorMessage } from '@/lib/http';
import { workTitle } from '@/lib/format';
import { discoverReason } from '@/lib/suggestions';
import AsyncState from '@/components/ui/AsyncState.vue';
import SectionHeader from '@/components/ui/SectionHeader.vue';
import SkeletonGrid from '@/components/ui/SkeletonGrid.vue';
import FranchiseGrid from './FranchiseGrid.vue';

const toast = useToast();
const onboarding = useOnboarding();
// Recarrega depois do primeiro acesso ou de um ajuste de gostos.
const discover = useAsync((signal) => discoverApi.sections(signal), {
  watch: [onboarding.version],
});

// Dispensados somem na hora; "Desfazer" os traz de volta.
const dismissed = ref(new Set<number>());
const sections = computed(() =>
  (discover.data.value?.sections ?? [])
    .map((section) => ({
      ...section,
      items: section.items.filter((item) => !dismissed.value.has(item.franchise.id)),
    }))
    .filter((section) => section.items.length),
);

function title(section: DiscoverSection) {
  if (section.key === 'because' && section.source)
    return `Porque você gostou de ${workTitle(section.source)}`;
  return {
    for_you: 'Para você',
    because: 'Parecidos',
    season: 'Da temporada',
    trending: 'Em alta',
  }[section.key];
}
const notes = (section: DiscoverSection) =>
  Object.fromEntries(section.items.map((item) => [item.franchise.id, discoverReason(item.reason)]));

function setDismissed(id: number, value: boolean) {
  const next = new Set(dismissed.value);
  if (value) next.add(id);
  else next.delete(id);
  dismissed.value = next;
}
async function dismiss(franchise: Franchise) {
  setDismissed(franchise.id, true);
  try {
    await discoverApi.dismiss(franchise.id);
    toast.info(`Você não verá mais "${workTitle(franchise)}" nas sugestões.`, {
      label: 'Desfazer',
      run: () =>
        void discoverApi.restore(franchise.id).then(() => setDismissed(franchise.id, false)),
    });
  } catch (error) {
    setDismissed(franchise.id, false);
    toast.error(errorMessage(error));
  }
}
</script>

<!-- Seções personalizadas do Explorar; cada capa diz por que foi sugerida. -->
<template>
  <div
    v-if="discover.loading.value && !discover.data.value"
    class="flex flex-col gap-6"
    aria-busy="true"
  >
    <div class="h-8 w-48 animate-pulse rounded-lg bg-hover" />
    <SkeletonGrid :count="6" />
  </div>
  <AsyncState
    v-else-if="discover.error.value && !sections.length"
    :error="discover.error.value"
    @retry="discover.reload"
  />
  <div v-else-if="sections.length" class="flex flex-col gap-14">
    <section v-for="section in sections" :key="section.key" class="flex flex-col gap-6">
      <SectionHeader :title="title(section)">
        <template v-if="section.key === 'for_you'" #action>
          <button
            type="button"
            class="tap shrink-0 text-xs text-muted focus-ring transition-colors hover:text-accent md:text-sm"
            @click="onboarding.start()"
          >
            Ajustar meus gostos →
          </button>
        </template>
      </SectionHeader>
      <FranchiseGrid
        :franchises="section.items.map((item) => item.franchise)"
        :notes="notes(section)"
        dismissible
        not-owned
        @dismiss="dismiss"
      />
    </section>
  </div>
</template>
