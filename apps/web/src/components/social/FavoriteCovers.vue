<script setup lang="ts">
import type { PersonTaste } from '@/api/types';
import { workTitle } from '@/lib/format';
import CoverImage from '@/components/ui/CoverImage.vue';

defineProps<{ favorites: PersonTaste['favorites'] }>();
</script>

<!-- Capas das entradas mais bem avaliadas que eu posso ver (perfil fechado: nenhuma). -->
<template>
  <ul v-if="favorites.length" class="hidden shrink-0 gap-1.5 sm:flex" aria-label="Favoritos">
    <li
      v-for="favorite in favorites"
      :key="favorite.id"
      class="aspect-[2/3] w-11 overflow-hidden rounded-md"
      :title="workTitle(favorite)"
    >
      <RouterLink
        :to="{ name: 'anime', params: { id: favorite.id } }"
        class="block size-full focus-ring"
      >
        <CoverImage :src="favorite.image" :alt="workTitle(favorite)" />
      </RouterLink>
    </li>
  </ul>
</template>
