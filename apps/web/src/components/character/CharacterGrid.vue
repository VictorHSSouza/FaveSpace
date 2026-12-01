<script setup lang="ts">
import type { Character } from '@/api/types';
import { vReveal } from '@/lib/reveal';
import CharacterTile from './CharacterTile.vue';

defineProps<{
  characters: (Pick<Character, 'id' | 'name' | 'name_kanji' | 'image'> & {
    score?: number | null;
  })[];
  /** Esmaece a grade enquanto a próxima página carrega. */
  dimmed?: boolean;
}>();
</script>

<!-- Grade de retratos de personagens, cada um levando à página do personagem. -->
<template>
  <ul
    class="grid grid-cols-2 gap-4 transition-opacity sm:grid-cols-[repeat(auto-fill,minmax(160px,1fr))]"
    :class="dimmed && 'pointer-events-none opacity-60'"
  >
    <li v-for="(character, index) in characters" :key="character.id" v-reveal="index">
      <CharacterTile
        :name="character.name"
        :subtitle="character.name_kanji"
        :image="character.image"
        :score="character.score"
        :to="{ name: 'character', params: { id: character.id } }"
      />
    </li>
  </ul>
</template>
