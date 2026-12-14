<script setup lang="ts">
import { computed } from 'vue';
import type { SavedTierTemplate, TierScaleRow } from '@/api/types';
import { formatScore, readableInk, tierHex } from '@/lib/format';
import { draftFromTiers } from '@/lib/tiers';
import AppDialog from '@/components/ui/AppDialog.vue';
import SaveTemplateForm from './SaveTemplateForm.vue';

/** Copia os tiers de outra pessoa para os meus modelos. Aberto quando há `tiers`. */
const props = defineProps<{
  tiers: TierScaleRow[] | null;
  owner: string;
  saved: SavedTierTemplate[];
  disabled: boolean;
}>();
const emit = defineEmits<{ saved: [template: SavedTierTemplate]; close: [] }>();

const draft = computed(() => draftFromTiers(props.tiers ?? []));
</script>

<template>
  <AppDialog
    :open="!!tiers"
    title="Copiar modelo"
    :eyebrow="`Tier list de ${owner}`"
    @close="emit('close')"
  >
    <template v-if="tiers">
      <ul class="flex max-h-[45dvh] flex-col gap-1 overflow-y-auto" aria-label="Tiers do modelo">
        <li v-for="(tier, index) in tiers" :key="tier.rank" class="flex items-center gap-3">
          <span
            class="w-40 max-w-[60%] shrink-0 truncate rounded-md px-3 py-1.5 text-center text-sm font-bold"
            :style="{
              background: tierHex(index, tier.color, index === tiers.length - 1),
              color: readableInk(tierHex(index, tier.color, index === tiers.length - 1)),
            }"
            :title="tier.name"
          >
            {{ tier.name }}
          </span>
          <span class="text-sm text-muted">nota ≥ {{ formatScore(tier.minimum_score) }}</span>
        </li>
      </ul>
      <SaveTemplateForm
        :draft="draft"
        :saved="saved"
        :suggestion="`Tiers de ${owner}`"
        :disabled="disabled"
        label="Salvar nos meus modelos como"
        @saved="emit('saved', $event)"
      />
    </template>
  </AppDialog>
</template>
