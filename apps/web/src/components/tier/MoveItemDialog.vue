<script setup lang="ts">
import { formatScore } from '@/lib/format';
import type { TierItem } from '@/lib/tiers';
import AppDialog from '@/components/ui/AppDialog.vue';
import BaseButton from '@/components/ui/BaseButton.vue';

/** Muda um item de tier sem arrastar (teclado, leitor de tela ou celular). */
defineProps<{
  item: TierItem | null;
  rows: { key: string; name: string; color: string }[];
}>();
const emit = defineEmits<{
  move: [id: number, tier: string];
  unpin: [item: TierItem];
  close: [];
}>();

function move(item: TierItem, tier: string) {
  emit('move', item.id, tier);
  emit('close');
}
function unpin(item: TierItem) {
  emit('unpin', item);
  emit('close');
}
</script>

<template>
  <AppDialog
    :open="!!item"
    :title="item?.title ?? ''"
    eyebrow="Mudar o tier"
    @close="emit('close')"
  >
    <template v-if="item">
      <div class="flex flex-wrap gap-2">
        <button
          v-for="row in rows"
          :key="row.key"
          type="button"
          class="max-w-full min-w-14 rounded-md border-2 border-transparent px-3 py-2 font-bold break-words text-black focus-ring hover:brightness-110 disabled:border-ink disabled:opacity-60"
          :style="{ background: row.color }"
          :disabled="row.key === String(item.tierId)"
          @click="move(item, row.key)"
        >
          {{ row.name }}
        </button>
      </div>
      <div class="flex flex-wrap items-center justify-between gap-3 text-sm text-muted">
        <span>
          {{
            item.pinned
              ? 'Você escolheu o tier deste item.'
              : item.score === null
                ? 'Este item ainda não tem nota.'
                : `Está no tier da nota dele (${formatScore(item.score)}).`
          }}
        </span>
        <BaseButton v-if="item.pinned" variant="outline" size="sm" @click="unpin(item)">
          {{ item.score === null ? 'Tirar do tier' : 'Voltar ao tier da nota' }}
        </BaseButton>
      </div>
    </template>
  </AppDialog>
</template>
