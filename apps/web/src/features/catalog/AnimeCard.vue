<script setup lang="ts">
import { Star, ArrowUpRight } from 'lucide-vue-next';
import { ref } from 'vue';
import type { Anime } from '../../types/api';
import { safeUrl, score } from '../../lib/format';
defineProps<{ anime: Anime }>();
const failed = ref(false);
</script>
<template>
  <RouterLink :to="`/animes/${anime.id}`" class="anime-card"
    ><div class="cover">
      <img
        v-if="safeUrl(anime.image) && !failed"
        :src="safeUrl(anime.image)"
        :alt="`Capa de ${anime.title}`"
        loading="lazy"
        @error="failed = true"
      /><span v-else class="cover-placeholder">✦</span
      ><span v-if="anime.score != null" class="score-pill"
        ><Star :size="12" />{{ score(anime.score) }}</span
      ><span class="cover-action"><ArrowUpRight :size="22" /></span>
    </div>
    <h3>{{ anime.title }}</h3>
    <p>
      {{ anime.type || 'Anime' }}<span>·</span>{{ anime.season_year || 'Ano não informado'
      }}<template v-if="anime.episodes"> · {{ anime.episodes }} eps</template>
    </p></RouterLink
  >
</template>
