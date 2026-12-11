<script setup lang="ts">
import { computed } from 'vue';
import type { SavedTierTemplate } from '@/api/types';
import { TIER_PALETTE, plural, tierColor } from '@/lib/format';
import { savedTemplate, tierTemplates, type TierDraft, type TierTemplate } from '@/lib/tiers';
import AppDialog from '@/components/ui/AppDialog.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import IconButton from '@/components/ui/IconButton.vue';
import SaveTemplateForm from './SaveTemplateForm.vue';

/** Modelos de tiers: usar um (salvo ou pronto), apagar e salvar os tiers atuais como modelo. */
const props = defineProps<{
  open: boolean;
  draft: TierDraft[];
  saved: SavedTierTemplate[];
  loading: boolean;
  error: string;
  /** A escala está sendo salva. */
  busy: boolean;
}>();
const emit = defineEmits<{
  use: [template: TierTemplate];
  remove: [template: SavedTierTemplate];
  saved: [template: SavedTierTemplate];
  retry: [];
  close: [];
}>();

const groups = computed(() =>
  [
    {
      title: 'Meus modelos',
      rows: props.saved.map((saved) => ({ key: saved.id, saved, template: savedTemplate(saved) })),
    },
    {
      title: 'Modelos prontos',
      rows: tierTemplates.map((template) => ({ key: template.label, saved: null, template })),
    },
  ].filter((group) => group.rows.length),
);
const colors = (template: TierTemplate) =>
  template.tiers.map((tier, rank) => TIER_PALETTE[tierColor(rank, tier.color) ?? 'gray'].hex);
</script>

<template>
  <AppDialog :open="open" title="Modelos" eyebrow="Tier list" @close="emit('close')">
    <div class="-mx-2 flex max-h-[45dvh] flex-col gap-5 overflow-y-auto px-2">
      <p v-if="loading" class="text-sm text-muted" role="status">Carregando os seus modelos…</p>
      <p v-else-if="error" class="flex flex-wrap items-center gap-2 text-sm text-muted">
        Não foi possível carregar os seus modelos.
        <BaseButton variant="outline" size="sm" @click="emit('retry')">Tentar de novo</BaseButton>
      </p>
      <section v-for="group in groups" :key="group.title" class="flex flex-col gap-1">
        <h3 class="text-sm font-semibold text-ink-strong">{{ group.title }}</h3>
        <ul class="flex flex-col divide-y divide-line">
          <li v-for="row in group.rows" :key="row.key" class="flex items-center gap-1 py-1">
            <button
              type="button"
              class="flex min-w-0 grow items-center gap-3 rounded-lg p-2 text-start focus-ring -outline-offset-2 transition-colors hover:bg-hover disabled:opacity-60"
              :disabled="busy"
              :aria-label="`Usar o modelo ${row.template.label}`"
              @click="emit('use', row.template)"
            >
              <span class="flex h-8 w-14 shrink-0 overflow-hidden rounded" aria-hidden="true">
                <span
                  v-for="(color, index) in colors(row.template)"
                  :key="index"
                  class="grow"
                  :style="{ background: color }"
                />
              </span>
              <span class="flex min-w-0 flex-col">
                <span class="truncate font-medium" :title="row.template.label">
                  {{ row.template.label }}
                </span>
                <span class="truncate text-xs text-muted">
                  {{ plural(row.template.tiers.length, 'tier', 'tiers') }}:
                  {{ row.template.tiers.map((tier) => tier.name).join(', ') }}
                </span>
              </span>
            </button>
            <IconButton
              v-if="row.saved"
              icon="trash"
              class="shrink-0 text-muted hover:text-red-600 dark:hover:text-red-400"
              :label="`Apagar o modelo ${row.template.label}`"
              @click="emit('remove', row.saved)"
            />
          </li>
        </ul>
      </section>
    </div>

    <SaveTemplateForm
      v-if="open"
      :draft="draft"
      :saved="saved"
      :disabled="loading || !!error || busy"
      label="Salvar os tiers atuais como modelo"
      @saved="emit('saved', $event)"
    />
  </AppDialog>
</template>
