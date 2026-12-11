<script setup lang="ts">
import type { useTierDrag } from '@/composables/useTierDrag';
import { formatScore } from '@/lib/format';
import type { TierItem } from '@/lib/tiers';
import AppIcon from '@/components/ui/AppIcon.vue';
import CoverImage from '@/components/ui/CoverImage.vue';

/** Itens de uma faixa. Com `drag`, dá para arrastá-los; o botão "…" faz o mesmo sem arrastar. */
defineProps<{
  items: TierItem[];
  label: string;
  drag?: ReturnType<typeof useTierDrag>;
}>();
defineEmits<{ options: [item: TierItem] }>();
</script>

<template>
  <ul
    :aria-label="`Itens em ${label}`"
    class="flex min-h-28 flex-wrap content-start p-1 sm:min-h-32"
  >
    <li
      v-for="item in items"
      :key="item.id"
      :data-item="item.id"
      class="group relative w-18 p-1 sm:w-22"
      :class="{
        'cursor-grab select-none [-webkit-touch-callout:none]': drag,
        'opacity-40': drag?.dragging.value === item.id,
      }"
      :draggable="!!drag"
      v-on="drag ? drag.item(item.id) : {}"
    >
      <span
        v-if="drag && drag.dragging.value !== null && drag.target.value?.before === item.id"
        class="absolute inset-y-1 -start-0.5 w-1 rounded-full bg-brand-strong"
      />
      <RouterLink
        :to="item.to"
        :title="`${item.title} — ★ ${formatScore(item.score)}`"
        class="block overflow-hidden rounded-md border border-line focus-ring transition-colors hover:border-brand-strong"
        draggable="false"
      >
        <CoverImage
          :src="item.image"
          :alt="item.title"
          class="pointer-events-none aspect-2/3 w-full text-xs"
        />
      </RouterLink>
      <button
        v-if="drag"
        type="button"
        class="absolute end-1.5 top-1.5 rounded-full bg-black/70 p-0.5 text-white focus-ring transition-opacity focus-visible:opacity-100 pointer-fine:opacity-0 pointer-fine:group-hover:opacity-100"
        :aria-label="`Mudar o tier de ${item.title}`"
        title="Mudar o tier"
        @click="$emit('options', item)"
      >
        <AppIcon name="dots" class="size-4" />
      </button>
    </li>
  </ul>
</template>
