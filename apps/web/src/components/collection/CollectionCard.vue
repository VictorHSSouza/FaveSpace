<script setup lang="ts">
import type { CollectionCard } from '@/api/types';
import { plural } from '@/lib/format';
import CoverImage from '@/components/ui/CoverImage.vue';

defineProps<{ collection: CollectionCard; showOwner?: boolean }>();
</script>

<!-- Cartão de coleção: mosaico com as 4 primeiras capas, título, dono e números. -->
<template>
  <article class="group relative flex h-full lift flex-col gap-3 card p-3">
    <div
      class="grid aspect-[4/3] grid-cols-2 grid-rows-2 gap-1 overflow-hidden rounded-lg bg-hover"
    >
      <CoverImage
        v-for="(cover, index) in (collection.covers ?? []).slice(0, 4)"
        :key="index"
        :src="cover.image"
        :alt="cover.title"
        class="size-full text-xs"
      />
      <div
        v-if="!collection.covers?.length"
        class="col-span-2 row-span-2 grid place-items-center text-sm text-muted"
      >
        Coleção vazia
      </div>
    </div>
    <div class="flex min-w-0 flex-col gap-1 px-1">
      <p class="text-xs font-bold tracking-widest text-accent uppercase">
        {{ collection.kind === 'character' ? 'Personagens' : 'Animes' }}
      </p>
      <h3 class="line-clamp-2 leading-snug font-bold text-ink-strong">
        <RouterLink
          :to="{ name: 'collection', params: { id: collection.id } }"
          class="transition-colors group-hover:text-accent after:absolute after:inset-0 after:rounded-[inherit] focus:outline-none"
        >
          {{ collection.title }}
        </RouterLink>
      </h3>
      <p v-if="showOwner" class="truncate text-xs text-muted">por {{ collection.owner.name }}</p>
      <p class="text-xs text-muted">
        {{ plural(collection.items_count, 'item', 'itens') }} ·
        {{ plural(collection.followers_count, 'seguidor', 'seguidores') }}
      </p>
    </div>
    <span
      class="pointer-events-none absolute inset-0 rounded-[inherit] ring-brand-strong ring-inset group-focus-within:ring-2"
      aria-hidden="true"
    />
  </article>
</template>
