<script setup lang="ts">
import type { Character } from '@/api/types';
import { characterSubtitle } from '@/lib/format';
import { characterRoute } from '@/lib/library';
import { vReveal } from '@/lib/reveal';
import CharacterTile from './CharacterTile.vue';

defineProps<{
  characters: (Pick<
    Character,
    | 'id'
    | 'name'
    | 'name_kanji'
    | 'image'
    | 'origin_title'
    | 'origin_title_english'
    | 'viewer_favorited'
  > & {
    score?: number | null;
  })[];
  /** Esmaece a grade enquanto a próxima página carrega. */
  dimmed?: boolean;
  /** Links para a ficha dentro do perfil dessa pessoa (personagens de outra pessoa). */
  userId?: number;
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
        :subtitle="characterSubtitle(character)"
        :image="character.image"
        :score="character.score"
        :favorite="!userId && character.viewer_favorited"
        :to="characterRoute(character.id, userId)"
      />
    </li>
  </ul>
</template>
