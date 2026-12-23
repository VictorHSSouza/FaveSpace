<script setup lang="ts">
import CoverImage from '@/components/ui/CoverImage.vue';

defineProps<{ covers: { title: string; image?: string | null }[] }>();
</script>

<!-- Mosaico com as 4 primeiras capas de uma coleção; o slot entra quando não há nenhuma. -->
<template>
  <div class="grid aspect-[4/3] grid-cols-2 grid-rows-2 gap-1 overflow-hidden rounded-lg bg-hover">
    <CoverImage
      v-for="(cover, index) in covers.slice(0, 4)"
      :key="index"
      :src="cover.image"
      :alt="cover.title"
      class="size-full text-xs"
    />
    <div
      v-if="!covers.length"
      class="col-span-2 row-span-2 grid place-items-center text-sm text-muted"
    >
      <slot />
    </div>
  </div>
</template>
