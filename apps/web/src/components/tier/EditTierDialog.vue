<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import type { Tier } from '@/api/types';
import { useConfirm } from '@/composables/useConfirm';
import {
  TIER_PALETTE,
  isCustomColor,
  plural,
  tierColor,
  tierHex,
  type TierColor,
} from '@/lib/format';
import {
  MAX_TIERS,
  MAX_TIER_NAME,
  draftFromTiers,
  insertTier,
  removeTier,
  scaleIssues,
  tierRange,
  type TierDraft,
} from '@/lib/tiers';
import AppDialog from '@/components/ui/AppDialog.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import FormField from '@/components/ui/FormField.vue';

/** Nome, cor e nota de um tier. `target` diz qual é (ou, com `add`, onde entra um novo). */
const props = defineProps<{
  target: { index: number; add?: boolean } | null;
  tiers: Tier[];
  /** Quantos itens foram postos à mão no tier dessa posição. */
  pinned: (index: number) => number;
  saving: boolean;
}>();
const emit = defineEmits<{ save: [draft: TierDraft[]]; close: [] }>();

const { confirm } = useConfirm();
const draft = ref<TierDraft[]>([]);
const index = ref(0);
const adding = ref(false);
function open(at: number, add = false) {
  const saved = draftFromTiers(props.tiers);
  draft.value = add ? insertTier(saved, at) : saved;
  index.value = at;
  adding.value = add;
}
watch(
  () => props.target,
  (target) => target && open(target.index, target.add),
);

const tier = computed(() => draft.value[index.value]);
const last = computed(() => index.value === draft.value.length - 1);
// Mudar a nota pode esbarrar na do tier de baixo: o problema aparece aqui do mesmo jeito.
const issue = computed(() => {
  const found = scaleIssues(draft.value)[0];
  if (!found) return '';
  if (found.index === null || found.index === index.value) return found.message;
  return `Esta nota não cabe acima do tier “${draft.value[found.index].name}”, que começa em ${draft.value[found.index].minimum}.`;
});
const range = computed(() => (tier.value ? tierRange(draft.value, index.value) : ''));
const palette = Object.entries(TIER_PALETTE) as [TierColor, (typeof TIER_PALETTE)[TierColor]][];
/** Valor do seletor de cor própria: a cor atual do tier, para começar dela. */
const customValue = computed(() =>
  tier.value ? tierHex(index.value, tier.value.color, last.value) : '#000000',
);
function pickCustom(event: Event) {
  if (tier.value)
    tier.value.color = (event.target as HTMLInputElement).value.toLowerCase() as `#${string}`;
}
const automatic = computed(() =>
  TIER_PALETTE[tierColor(index.value, null, last.value) ?? 'gray'].label.toLowerCase(),
);

function save() {
  if (!issue.value) emit('save', draft.value);
}
async function remove() {
  const next = removeTier(draftFromTiers(props.tiers), index.value);
  const count = props.pinned(index.value);
  const warning = count
    ? ` ${plural(count, 'item que você pôs nele volta', 'itens que você pôs nele voltam')} ao tier da nota.`
    : '';
  const ok = await confirm({
    title: 'Remover tier?',
    message: `O tier “${props.tiers[index.value]?.name}” será removido.${warning}`,
    action: 'Remover',
    danger: true,
  });
  if (ok) emit('save', next);
}
</script>

<template>
  <AppDialog
    :open="!!target"
    :title="adding ? 'Novo tier' : 'Editar tier'"
    eyebrow="Tier list"
    @close="emit('close')"
  >
    <form v-if="target && tier" class="flex flex-col gap-5" @submit.prevent="save">
      <FormField for="tier-name" label="Nome">
        <input
          id="tier-name"
          v-model="tier.name"
          type="text"
          class="field"
          :maxlength="MAX_TIER_NAME"
          autofocus
        />
      </FormField>

      <FormField
        for="tier-minimum"
        label="Nota a partir de"
        :hint="
          last
            ? `O último tier sempre começa em 0. Entram nele as notas de ${range}.`
            : range && `Entram neste tier as notas de ${range}.`
        "
      >
        <input v-if="last" id="tier-minimum" value="0" disabled class="field max-w-28 opacity-60" />
        <input
          v-else
          id="tier-minimum"
          v-model="tier.minimum"
          type="text"
          inputmode="decimal"
          class="field max-w-28"
        />
      </FormField>

      <div role="group" aria-label="Cor" class="flex flex-col gap-2">
        <span class="text-sm font-medium">Cor</span>
        <div class="flex flex-wrap items-center gap-2">
          <button
            v-for="[value, color] in palette"
            :key="value"
            type="button"
            class="size-9 rounded-full border-3 border-transparent focus-ring transition hover:scale-110 aria-pressed:border-ink"
            :style="{ background: color.hex }"
            :title="color.label"
            :aria-label="color.label"
            :aria-pressed="tier.color === value"
            @click="tier.color = value"
          />
          <!-- Cor própria: o seletor do navegador, num círculo como os da paleta. -->
          <label
            class="relative grid size-9 cursor-pointer place-items-center overflow-hidden rounded-full border-3 border-transparent transition focus-within:ring-2 focus-within:ring-brand hover:scale-110"
            :class="isCustomColor(tier.color) && 'border-ink'"
            :style="{
              background: isCustomColor(tier.color)
                ? tier.color
                : 'conic-gradient(#f87171, #facc15, #4ade80, #60a5fa, #c084fc, #f472b6, #f87171)',
            }"
            title="Cor personalizada"
          >
            <input
              type="color"
              class="absolute inset-0 size-full cursor-pointer opacity-0"
              aria-label="Cor personalizada"
              :value="customValue"
              @input="pickCustom"
            />
          </label>
          <BaseButton variant="ghost" size="sm" :disabled="!tier.color" @click="tier.color = null">
            Automática ({{ automatic }})
          </BaseButton>
        </div>
      </div>

      <div v-if="!adding" class="flex flex-wrap gap-2 border-t border-line pt-4">
        <BaseButton
          variant="outline"
          size="sm"
          :disabled="saving || tiers.length >= MAX_TIERS"
          @click="open(index, true)"
        >
          Novo tier acima
        </BaseButton>
        <BaseButton
          variant="outline"
          size="sm"
          :disabled="saving || tiers.length >= MAX_TIERS"
          @click="open(index + 1, true)"
        >
          Novo tier abaixo
        </BaseButton>
        <BaseButton
          variant="danger"
          size="sm"
          :disabled="saving || tiers.length === 1"
          @click="remove"
        >
          Remover tier
        </BaseButton>
      </div>

      <p v-if="issue" class="text-sm text-red-600 dark:text-red-400" role="alert">{{ issue }}</p>
      <div class="flex justify-end gap-2">
        <BaseButton variant="ghost" @click="emit('close')">Cancelar</BaseButton>
        <BaseButton type="submit" :disabled="!!issue" :loading="saving">Salvar</BaseButton>
      </div>
    </form>
  </AppDialog>
</template>
