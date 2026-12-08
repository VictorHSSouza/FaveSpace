<script setup lang="ts" generic="T extends { id: number }">
import type { SeasonGroup } from '@/lib/seasons';

/**
 * Blocos da aba "Temporadas e extras": um título por tipo (Temporadas, Filmes...) e os itens
 * pelo slot `item`. "Outros" fica recolhido. Usado na biblioteca e na página do catálogo.
 */
defineProps<{ groups: SeasonGroup<T>[] }>();
defineSlots<{ item(props: { item: T }): unknown }>();
</script>

<template>
  <div class="flex flex-col gap-10">
    <p v-if="!groups.length" class="text-muted">Nenhuma temporada cadastrada para este anime.</p>
    <template v-for="group in groups" :key="group.key">
      <details v-if="group.collapsed" class="group flex flex-col gap-4">
        <summary class="cursor-pointer text-xl font-bold marker:text-muted">
          {{ group.label }}
          <span class="text-base font-normal text-muted tabular-nums">
            ({{ group.items.length }})
          </span>
        </summary>
        <ul class="mt-4 flex flex-col gap-3">
          <template v-for="item in group.items" :key="item.id">
            <slot name="item" :item="item" />
          </template>
        </ul>
      </details>
      <section v-else class="flex flex-col gap-4" :aria-labelledby="`seasons-${group.key}`">
        <h2 :id="`seasons-${group.key}`" class="text-xl font-bold">
          {{ group.label }}
          <span class="text-base font-normal text-muted tabular-nums">
            ({{ group.items.length }})
          </span>
        </h2>
        <ul class="flex flex-col gap-3">
          <template v-for="item in group.items" :key="item.id">
            <slot name="item" :item="item" />
          </template>
        </ul>
      </section>
    </template>
  </div>
</template>
